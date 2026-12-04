<?php

namespace App\Services;

use App\Models\Business;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Calcula os horários livres de um negócio (REGRAS.md §4).
 *
 * - A agenda é única: todas as marcações partilham o mesmo tempo.
 * - Uma marcação ocupa [início, fim + intervalo entre marcações).
 * - O atendimento tem de terminar dentro de um período de funcionamento;
 *   o intervalo de limpeza pode passar da hora de fecho.
 * - Inícios de 15 em 15 minutos, respeitando a antecedência mínima e máxima.
 */
class Availability
{
    public const STEP_MINUTES = 15;

    public function __construct(private readonly Business $business) {}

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
     * Horários de início livres num dia, para uma marcação de $durationMinutes.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function slotsFor(CarbonInterface $date, int $durationMinutes, ?int $ignoreBookingId = null): Collection
    {
        $day = CarbonImmutable::parse($date->toDateString());
        [$firstDay, $lastMoment] = $this->bookingWindow();

        if ($durationMinutes <= 0 || $day->lt($firstDay) || $day->gt($lastMoment)) {
            return collect();
        }

        $earliest = CarbonImmutable::now()->addMinutes($this->business->min_notice_minutes);
        $buffer = $this->business->buffer_minutes;

        $periods = $this->business->workingHours()
            ->where('weekday', $day->dayOfWeek)
            ->orderBy('opens_at')
            ->get();

        if ($periods->isEmpty()) {
            return collect();
        }

        $busy = $this->busyIntervals($day, $ignoreBookingId);
        $slots = collect();

        foreach ($periods as $period) {
            $opens = $day->setTimeFromTimeString($period->opens_at);
            $closes = $day->setTimeFromTimeString($period->closes_at);

            for ($start = $opens; $start->addMinutes($durationMinutes)->lte($closes); $start = $start->addMinutes(self::STEP_MINUTES)) {
                if ($start->lt($earliest)) {
                    continue;
                }

                $occupiedUntil = $start->addMinutes($durationMinutes + $buffer);

                if (! $this->overlapsAny($start, $occupiedUntil, $busy)) {
                    $slots->push($start);
                }
            }
        }

        return $slots;
    }

    public function isAvailable(CarbonInterface $start, int $durationMinutes, ?int $ignoreBookingId = null): bool
    {
        $start = CarbonImmutable::instance($start)->second(0);

        return $this->slotsFor($start, $durationMinutes, $ignoreBookingId)
            ->contains(fn (CarbonImmutable $slot) => $slot->equalTo($start));
    }

    /**
     * Para marcações feitas pelo dono: só verifica choques com outras marcações.
     * O dono pode atender fora do horário ou numa folga, se assim decidir.
     */
    public function conflictsWithBookings(CarbonInterface $start, CarbonInterface $occupiedUntil, ?int $ignoreBookingId = null): bool
    {
        return $this->business->bookings()
            ->occupying()
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->where('starts_at', '<', $occupiedUntil)
            ->where('occupied_until', '>', $start)
            ->exists();
    }

    /** Marcações e folgas que tocam no dia, como pares [início, fim). */
    private function busyIntervals(CarbonImmutable $day, ?int $ignoreBookingId): array
    {
        $dayStart = $day->startOfDay();
        $dayEnd = $day->addDay()->startOfDay();

        $bookings = $this->business->bookings()
            ->occupying()
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->where('starts_at', '<', $dayEnd)
            ->where('occupied_until', '>', $dayStart)
            ->get(['starts_at', 'occupied_until'])
            ->map(fn ($b) => [CarbonImmutable::instance($b->starts_at), CarbonImmutable::instance($b->occupied_until)]);

        $blocks = $this->business->blockedPeriods()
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
