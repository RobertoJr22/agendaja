<?php

namespace App\Services;

use App\Models\Business;
use App\Models\StaffMember;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Calcula os horários livres de um negócio (REGRAS.md §4 e §5).
 *
 * - Cada funcionário tem a sua agenda: as marcações de um não ocupam o outro.
 * - O funcionário trabalha dentro do horário do negócio; se tiver horário próprio,
 *   conta a interseção dos dois.
 * - Uma marcação ocupa [início, fim + intervalo entre marcações).
 * - Folgas do negócio fecham todos; folgas de um funcionário só fecham esse.
 * - O atendimento tem de terminar dentro de um período de trabalho;
 *   o intervalo de limpeza pode passar da hora de fecho.
 * - Inícios de 15 em 15 minutos, respeitando a antecedência mínima e máxima.
 * - Ao domicílio (withTravel): o profissional fica ocupado desde a saída
 *   [início − deslocação, fim + deslocação), e a saída tem de ser dentro do
 *   período de trabalho. A deslocação de volta substitui o intervalo entre marcações.
 */
class Availability
{
    public const STEP_MINUTES = 15;

    /** Minutos de deslocação antes e depois (marcações ao domicílio). */
    private int $travel = 0;

    public function __construct(private readonly Business $business) {}

    /** A mesma agenda, para uma marcação com esta deslocação. */
    public function withTravel(int $minutes): static
    {
        $copy = clone $this;
        $copy->travel = max(0, $minutes);

        return $copy;
    }

    /**
     * Período em que o profissional fica ocupado por um atendimento: [desde, até).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function occupancy(CarbonInterface $start, int $durationMinutes): array
    {
        $start = CarbonImmutable::instance($start);
        $after = $this->travel > 0 ? $this->travel : $this->business->buffer_minutes;

        return [$start->subMinutes($this->travel), $start->addMinutes($durationMinutes + $after)];
    }

    /** Primeiro e último dia em que se pode marcar. */
    public function bookingWindow(): array
    {
        $now = CarbonImmutable::now();

        return [
            $now->addMinutes($this->business->min_notice_minutes)->startOfDay(),
            $now->addDays($this->business->max_days_ahead)->endOfDay(),
        ];
    }

    /** Dias da semana (0–6) em que o negócio abre. */
    public function openWeekdays(): array
    {
        return $this->business->workingHours()->distinct()->pluck('weekday')->map(fn ($d) => (int) $d)->all();
    }

    /**
     * Horários de início livres num dia: aqueles em que pelo menos um dos
     * funcionários indicados está livre (por defeito, todos os ativos).
     *
     * @param  iterable<StaffMember>|null  $staff
     * @return Collection<int, CarbonImmutable>
     */
    public function slotsFor(CarbonInterface $date, int $durationMinutes, ?int $ignoreBookingId = null, ?iterable $staff = null): Collection
    {
        return collect($staff ?? $this->business->eligibleStaff())
            ->flatMap(fn (StaffMember $member) => $this->staffSlots($member, $date, $durationMinutes, $ignoreBookingId))
            ->unique(fn (CarbonImmutable $slot) => $slot->timestamp)
            ->sortBy(fn (CarbonImmutable $slot) => $slot->timestamp)
            ->values();
    }

    /**
     * Horários de início livres de um funcionário num dia.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function staffSlots(StaffMember $member, CarbonInterface $date, int $durationMinutes, ?int $ignoreBookingId = null): Collection
    {
        $day = CarbonImmutable::parse($date->toDateString());
        [$firstDay, $lastMoment] = $this->bookingWindow();

        if (! $member->is_active || $durationMinutes <= 0 || $day->lt($firstDay) || $day->gt($lastMoment)) {
            return collect();
        }

        $periods = $this->workPeriods($member, $day);

        if ($periods === []) {
            return collect();
        }

        $earliest = CarbonImmutable::now()->addMinutes($this->business->min_notice_minutes);
        $busy = $this->busyIntervals($member, $day, $ignoreBookingId);
        $slots = collect();

        foreach ($periods as [$opens, $closes]) {
            // Ao domicílio, a saída (início − deslocação) tem de ser dentro do período.
            for ($start = $opens->addMinutes($this->travel); $start->addMinutes($durationMinutes)->lte($closes); $start = $start->addMinutes(self::STEP_MINUTES)) {
                if ($start->lt($earliest)) {
                    continue;
                }

                [$from, $until] = $this->occupancy($start, $durationMinutes);

                if (! $this->overlapsAny($from, $until, $busy)) {
                    $slots->push($start);
                }
            }
        }

        return $slots;
    }

    /**
     * Funcionários (de entre os indicados) livres para começar a esta hora.
     *
     * @param  iterable<StaffMember>  $staff
     * @return Collection<int, StaffMember>
     */
    public function freeStaffAt(CarbonInterface $start, int $durationMinutes, iterable $staff, ?int $ignoreBookingId = null): Collection
    {
        $start = CarbonImmutable::instance($start)->second(0);

        return collect($staff)->filter(fn (StaffMember $member) => $this->staffSlots($member, $start, $durationMinutes, $ignoreBookingId)
            ->contains(fn (CarbonImmutable $slot) => $slot->equalTo($start)))->values();
    }

    public function isAvailable(CarbonInterface $start, int $durationMinutes, ?int $ignoreBookingId = null, ?iterable $staff = null): bool
    {
        return $this->freeStaffAt($start, $durationMinutes, $staff ?? $this->business->eligibleStaff(), $ignoreBookingId)->isNotEmpty();
    }

    /**
     * "Qualquer disponível": fica com quem tem menos minutos marcados nesse dia;
     * em caso de empate, com o primeiro da ordem da equipa.
     *
     * @param  Collection<int, StaffMember>  $free
     */
    public function pickLeastBusy(Collection $free, CarbonInterface $date, ?int $ignoreBookingId = null): ?StaffMember
    {
        return $free
            ->sortBy(fn (StaffMember $m) => [$this->bookedMinutes($m, $date, $ignoreBookingId), $m->sort_order, $m->id])
            ->first();
    }

    /** Minutos de atendimento já marcados para o funcionário nesse dia. */
    public function bookedMinutes(StaffMember $member, CarbonInterface $date, ?int $ignoreBookingId = null): int
    {
        $day = CarbonImmutable::parse($date->toDateString());

        return (int) $member->bookings()
            ->occupying()
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->where('starts_at', '>=', $day)
            ->where('starts_at', '<', $day->addDay())
            ->get(['starts_at', 'ends_at'])
            ->sum(fn ($b) => $b->starts_at->diffInMinutes($b->ends_at));
    }

    /**
     * Para marcações feitas pelo dono: só verifica choques com outras marcações
     * do mesmo funcionário. O dono pode atender fora do horário, se assim decidir.
     */
    public function conflictsWithBookings(CarbonInterface $occupiedFrom, CarbonInterface $occupiedUntil, ?int $ignoreBookingId = null, ?StaffMember $member = null): bool
    {
        return $this->business->bookings()
            ->occupying()
            ->when($member, fn ($q) => $q->where('staff_member_id', $member->id))
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->where('occupied_from', '<', $occupiedUntil)
            ->where('occupied_until', '>', $occupiedFrom)
            ->exists();
    }

    /**
     * Troca de funcionário feita pelo dono: o novo funcionário tem de estar a
     * trabalhar a essa hora, sem folga e sem outra marcação. Não aplica a
     * antecedência mínima (a marcação já existe).
     */
    public function staffCanTake(StaffMember $member, CarbonInterface $start, CarbonInterface $end, CarbonInterface $occupiedUntil, ?int $ignoreBookingId = null, ?CarbonInterface $occupiedFrom = null): bool
    {
        $start = CarbonImmutable::instance($start);
        $from = CarbonImmutable::instance($occupiedFrom ?? $start);
        $day = CarbonImmutable::parse($start->toDateString());

        $fitsShift = collect($this->workPeriods($member, $day))
            ->contains(fn ($p) => $from->gte($p[0]) && CarbonImmutable::instance($end)->lte($p[1]));

        return $member->is_active
            && $fitsShift
            && ! $this->overlapsAny($from, CarbonImmutable::instance($occupiedUntil), $this->busyIntervals($member, $day, $ignoreBookingId));
    }

    /**
     * Períodos de trabalho do funcionário num dia, como pares [início, fim).
     * Horário do negócio, cortado pelo horário próprio do funcionário (se tiver).
     */
    public function workPeriods(StaffMember $member, CarbonImmutable $day): array
    {
        $business = $this->business->workingHours()
            ->where('weekday', $day->dayOfWeek)
            ->orderBy('opens_at')
            ->get()
            ->map(fn ($p) => [$day->setTimeFromTimeString($p->opens_at), $day->setTimeFromTimeString($p->closes_at)])
            ->all();

        if ($member->uses_business_hours) {
            return $business;
        }

        $own = $member->workingHours()
            ->where('weekday', $day->dayOfWeek)
            ->orderBy('starts_at')
            ->get()
            ->map(fn ($p) => [$day->setTimeFromTimeString($p->starts_at), $day->setTimeFromTimeString($p->ends_at)]);

        $periods = [];

        foreach ($business as [$opens, $closes]) {
            foreach ($own as [$from, $to]) {
                $start = $opens->max($from);
                $end = $closes->min($to);

                if ($start->lt($end)) {
                    $periods[] = [$start, $end];
                }
            }
        }

        return $periods;
    }

    /** Marcações do funcionário e folgas que tocam no dia, como pares [início, fim). */
    private function busyIntervals(StaffMember $member, CarbonImmutable $day, ?int $ignoreBookingId): array
    {
        $dayStart = $day->startOfDay();
        $dayEnd = $day->addDay()->startOfDay();

        $bookings = $this->business->bookings()
            ->occupying()
            ->where('staff_member_id', $member->id)
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->where('occupied_from', '<', $dayEnd)
            ->where('occupied_until', '>', $dayStart)
            ->get(['occupied_from', 'occupied_until'])
            ->map(fn ($b) => [CarbonImmutable::instance($b->occupied_from), CarbonImmutable::instance($b->occupied_until)]);

        $blocks = $this->business->blockedPeriods()
            ->where(fn ($q) => $q->whereNull('staff_member_id')->orWhere('staff_member_id', $member->id))
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $dayStart)
            ->get(['starts_at', 'ends_at'])
            ->map(function ($p) {
                $end = CarbonImmutable::instance($p->ends_at);

                // Um dia inteiro termina às 23:59:59: arredonda para a meia-noite seguinte.
                return [CarbonImmutable::instance($p->starts_at), $end->second === 59 ? $end->addSecond() : $end];
            });

        return $bookings->concat($blocks)->all();
    }

    private function overlapsAny(CarbonImmutable $start, CarbonImmutable $end, array $busy): bool
    {
        foreach ($busy as [$busyStart, $busyEnd]) {
            if ($start->lt($busyEnd) && $end->gt($busyStart)) {
                return true;
            }
        }

        return false;
    }
}
