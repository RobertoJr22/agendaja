<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Spot;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Horas livres do modelo Mesa/lugar (docs/PLANO-NEGOCIOS.md, Fase B).
 *
 * - Uma reserva ocupa um lugar durante a duração da reserva do negócio (ex.: 2 horas).
 * - Uma hora está livre se houver pelo menos um lugar onde o grupo cabe e que
 *   está livre durante toda a reserva.
 * - A reserva tem de caber dentro do horário do negócio; os dias bloqueados fecham tudo.
 * - Só entram lugares ligados, de zonas que aceitam reservas online e cujo
 *   mínimo de pessoas o grupo cumpre.
 * - O sistema dá ao grupo o lugar mais pequeno onde cabe.
 */
class TableAvailability
{
    public function __construct(private readonly Business $business) {}

    /** Duração de cada reserva, em minutos. */
    public function duration(): int
    {
        return max(15, (int) $this->business->reservation_minutes);
    }

    /**
     * Lugares onde o grupo pode ficar (sem olhar às horas), do mais pequeno para o maior.
     *
     * @return Collection<int, Spot>
     */
    public function candidateSpots(int $people, ?int $zoneId = null): Collection
    {
        if ($people < 1 || $people > $this->business->max_party_online) {
            return collect();
        }

        return $this->business->spots()
            ->active()
            ->with('zone')
            ->when($zoneId, fn ($q) => $q->where('zone_id', $zoneId))
            ->get()
            ->filter(fn (Spot $spot) => $spot->zone && $spot->zone->takesParty($people) && $spot->fits($people))
            ->sortBy(fn (Spot $spot) => [$spot->max_seats, $spot->zone->position, $spot->position, $spot->id])
            ->values();
    }

    /**
     * Horas de início livres num dia.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function slotsFor(CarbonInterface $date, int $people, ?int $zoneId = null, ?int $ignoreBookingId = null): Collection
    {
        $day = CarbonImmutable::parse($date->toDateString());
        [$firstDay, $lastMoment] = (new Availability($this->business))->bookingWindow();
        $spots = $this->candidateSpots($people, $zoneId);

        if ($spots->isEmpty() || $day->lt($firstDay) || $day->gt($lastMoment)) {
            return collect();
        }

        $earliest = CarbonImmutable::now()->addMinutes($this->business->min_notice_minutes);
        $step = max(5, (int) $this->business->reservation_step_minutes);
        $duration = $this->duration();
        $busy = $this->busyBySpot($spots, $day, $ignoreBookingId);
        $closed = $this->blockedIntervals($day);
        $slots = collect();

        foreach ($this->periods($day) as [$opens, $closes]) {
            for ($start = $opens; $start->addMinutes($duration)->lte($closes); $start = $start->addMinutes($step)) {
                $end = $start->addMinutes($duration);

                if ($start->lt($earliest) || $this->overlapsAny($start, $end, $closed)) {
                    continue;
                }

                if ($spots->contains(fn (Spot $spot) => ! $this->overlapsAny($start, $end, $busy[$spot->id] ?? []))) {
                    $slots->push($start);
                }
            }
        }

        return $slots->unique(fn (CarbonImmutable $s) => $s->timestamp)->values();
    }

    /** O lugar mais pequeno onde o grupo cabe e que está livre a esta hora (ou null). */
    public function pickSpot(CarbonInterface $start, int $people, ?int $zoneId = null, ?int $ignoreBookingId = null): ?Spot
    {
        $start = CarbonImmutable::instance($start)->second(0);

        if (! $this->slotsFor($start, $people, $zoneId, $ignoreBookingId)->contains(fn ($s) => $s->equalTo($start))) {
            return null;
        }

        $spots = $this->candidateSpots($people, $zoneId);
        $busy = $this->busyBySpot($spots, CarbonImmutable::parse($start->toDateString()), $ignoreBookingId);
        $end = $start->addMinutes($this->duration());

        return $spots->first(fn (Spot $spot) => ! $this->overlapsAny($start, $end, $busy[$spot->id] ?? []));
    }

    /**
     * Para o dono (reservas ao balcão, mudar de mesa): lugares ligados livres
     * durante [início, início + duração), de qualquer zona, sem olhar ao horário
     * nem às regras online. Primeiro os que servem ao grupo, do mais pequeno ao maior.
     *
     * @return Collection<int, Spot>
     */
    public function freeSpotsAt(CarbonInterface $start, ?int $people = null, ?int $ignoreBookingId = null, ?CarbonInterface $end = null): Collection
    {
        $start = CarbonImmutable::instance($start)->second(0);
        $end = $end ? CarbonImmutable::instance($end) : $start->addMinutes($this->duration());

        $spots = $this->business->spots()->active()->with('zone')->get();

        $busy = $this->business->bookings()
            ->occupying()
            ->whereIn('spot_id', $spots->pluck('id'))
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->where('starts_at', '<', $end)
            ->where('occupied_until', '>', $start)
            ->pluck('spot_id')
            ->all();

        return $spots
            ->reject(fn (Spot $spot) => in_array($spot->id, $busy, true))
            ->sortBy(fn (Spot $spot) => [
                $people !== null && ! $spot->fits($people) ? 1 : 0,
                $spot->max_seats,
                $spot->zone?->position,
                $spot->position,
            ])
            ->values();
    }

    /** Dias da semana (0–6) em que o negócio abre. */
    public function openWeekdays(): array
    {
        return (new Availability($this->business))->openWeekdays();
    }

    /** Períodos do horário do negócio nesse dia, como pares [abre, fecha). */
    private function periods(CarbonImmutable $day): array
    {
        return $this->business->workingHours()
            ->where('weekday', $day->dayOfWeek)
            ->orderBy('opens_at')
            ->get()
            ->map(fn ($p) => [$day->setTimeFromTimeString($p->opens_at), $day->setTimeFromTimeString($p->closes_at)])
            ->all();
    }

    /** Reservas que ocupam cada lugar nesse dia: [spot_id => [[início, fim), …]]. */
    private function busyBySpot(Collection $spots, CarbonImmutable $day, ?int $ignoreBookingId): array
    {
        return $this->business->bookings()
            ->occupying()
            ->whereIn('spot_id', $spots->pluck('id'))
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->where('starts_at', '<', $day->addDay())
            ->where('occupied_until', '>', $day)
            ->get(['spot_id', 'starts_at', 'occupied_until'])
            ->groupBy('spot_id')
            ->map(fn ($group) => $group->map(fn ($b) => [CarbonImmutable::instance($b->starts_at), CarbonImmutable::instance($b->occupied_until)])->all())
            ->all();
    }

    /** Dias ou horas bloqueados pelo negócio todo. */
    private function blockedIntervals(CarbonImmutable $day): array
    {
        return $this->business->blockedPeriods()
            ->whereNull('staff_member_id')
            ->where('starts_at', '<', $day->addDay())
            ->where('ends_at', '>', $day)
            ->get(['starts_at', 'ends_at'])
            ->map(function ($p) {
                $end = CarbonImmutable::instance($p->ends_at);

                return [CarbonImmutable::instance($p->starts_at), $end->second === 59 ? $end->addSecond() : $end];
            })
            ->all();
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
