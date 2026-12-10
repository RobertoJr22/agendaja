<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Business;
use App\Models\Unit;
use App\Models\UnitType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Unidades livres no modelo Quarto (docs/PLANO-NEGOCIOS.md, Fase C).
 *
 * Uma estadia ocupa os dias [stay_from, stay_to): por noite, stay_to é o dia
 * da saída; por dia (rent-a-car, salões), o último dia também conta, por isso
 * stay_to é o dia a seguir. Uma unidade só se reserva se estiver livre em todos.
 */
class StayAvailability
{
    /** Estadia mais longa que se reserva online. */
    public const MAX_NIGHTS = 60;

    /** Até quantos dias à frente se reserva. */
    public const MAX_DAYS_AHEAD = 365;

    public function __construct(private Business $business) {}

    /**
     * Converte as datas escolhidas em [primeiro dia, dia a seguir ao último) e nº de noites (ou dias).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: int}
     */
    public function range(CarbonInterface $in, CarbonInterface $out): array
    {
        $from = CarbonImmutable::parse($in->toDateString());
        $last = CarbonImmutable::parse($out->toDateString());
        $to = $this->business->chargesPerDay() ? $last->addDay() : $last;

        return [$from, $to, (int) $from->diffInDays($to)];
    }

    /** As datas servem? Erros na chave 'dates', com as palavras do negócio. */
    public function validate(CarbonImmutable $from, CarbonImmutable $to, int $nights): void
    {
        $w = $this->business->stayWords();

        if ($nights < 1) {
            throw ValidationException::withMessages(['dates' => $this->business->chargesPerDay()
                ? 'O último dia não pode ser antes do primeiro.'
                : 'A saída tem de ser depois da entrada.']);
        }

        if ($from->lt(today())) {
            throw ValidationException::withMessages(['dates' => 'Escolha hoje ou um dia a seguir.']);
        }

        if ($from->gt(today()->addDays(self::MAX_DAYS_AHEAD))) {
            throw ValidationException::withMessages(['dates' => 'Só se reserva até um ano à frente.']);
        }

        $min = max(1, (int) $this->business->min_nights);

        if ($nights < $min) {
            throw ValidationException::withMessages(['dates' => "O mínimo é {$min} {$w['pers']}."]);
        }

        if ($nights > self::MAX_NIGHTS) {
            throw ValidationException::withMessages(['dates' => 'Para mais de '.self::MAX_NIGHTS." {$w['pers']}, fale diretamente com o negócio."]);
        }
    }

    /**
     * Unidades ligadas deste tipo, livres em todos os dias [from, to): sem estadias nem datas bloqueadas.
     *
     * @return Collection<int, Unit>
     */
    public function freeUnits(UnitType $type, CarbonImmutable $from, CarbonImmutable $to, ?int $ignoreBookingId = null): Collection
    {
        $units = $type->units()->active()->get();

        if ($units->isEmpty()) {
            return $units;
        }

        $ids = $units->pluck('id');

        $booked = $this->business->bookings()
            ->whereIn('unit_id', $ids)
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->where('stay_from', '<', $to)
            ->where('stay_to', '>', $from)
            ->pluck('unit_id');

        $blocked = $this->business->unitBlocks()
            ->whereIn('unit_id', $ids)
            ->where('starts_on', '<', $to)
            ->where('ends_on', '>=', $from)
            ->pluck('unit_id');

        $busy = $booked->merge($blocked)->unique()->all();

        return $units->reject(fn (Unit $unit) => in_array($unit->id, $busy, true))->values();
    }

    /**
     * Os tipos à mostra onde cabem os hóspedes, com quantas unidades livres e o preço total.
     *
     * @return Collection<int, array{type: UnitType, free: int, total: float}>
     */
    public function options(CarbonImmutable $from, CarbonImmutable $to, int $nights, int $guests): Collection
    {
        return $this->business->unitTypes()->active()->whereNotNull('price')->where('max_guests', '>=', $guests)->get()
            ->map(fn (UnitType $type) => [
                'type' => $type,
                'free' => $this->freeUnits($type, $from, $to)->count(),
                'total' => (float) $type->price * $nights,
            ])
            ->values();
    }

    /**
     * Para o dono (balcão, mudar de quarto): todas as unidades ligadas livres em [from, to),
     * de qualquer tipo. Primeiro as onde cabem os hóspedes, pela ordem dos tipos.
     *
     * @return Collection<int, Unit>
     */
    public function freeUnitsAny(CarbonImmutable $from, CarbonImmutable $to, ?int $guests = null, ?int $ignoreBookingId = null): Collection
    {
        return $this->business->unitTypes()->get()
            ->flatMap(fn (UnitType $type) => $this->freeUnits($type, $from, $to, $ignoreBookingId)->each->setRelation('type', $type))
            ->sortBy(fn (Unit $unit) => [$guests !== null && $unit->type->max_guests < $guests ? 1 : 0, $unit->type->position, $unit->position])
            ->values();
    }

    /** Hora de entrada e de saída como momentos (para a agenda e os lembretes). */
    public function moments(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $in = substr((string) $this->business->checkin_time, 0, 5) ?: '14:00';
        $out = substr((string) $this->business->checkout_time, 0, 5) ?: '12:00';
        $lastDay = $this->business->chargesPerDay() ? $to->subDay() : $to;

        $start = CarbonImmutable::parse($from->toDateString().' '.$in);
        $end = CarbonImmutable::parse($lastDay->toDateString().' '.$out);

        // Por dia, com a devolução antes da hora de levantamento: entrega no dia seguinte.
        return [$start, $end->gt($start) ? $end : $end->addDay()];
    }
}
