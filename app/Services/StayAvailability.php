<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Unit;
use App\Models\UnitType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Unidades livres no modelo Quarto (docs/PLANO-NEGOCIOS.md, Fases C e D).
 *
 * Um aluguer é por horas, por dias (ou noites) ou por meses. Os de dias e meses
 * ocupam os dias [stay_from, stay_to): por noite, stay_to é o dia da saída; por dia
 * (rent-a-car, salões), o último dia também conta, por isso stay_to é o dia a seguir;
 * por mês, stay_to é o mesmo dia N meses depois. Os de horas ocupam
 * [starts_at, occupied_until), com o tempo de preparação no fim.
 *
 * Entre um aluguer à hora e um por dias/meses comparam-se as horas: um quarto
 * pode ser usado de manhã e receber o hóspede da noite às 14:00.
 */
class StayAvailability
{
    /** Estadia mais longa por dias/noites que se reserva online. */
    public const MAX_NIGHTS = 60;

    /** Aluguer mais longo por meses que se reserva online. */
    public const MAX_MONTHS = 6;

    /** Aluguer mais longo por horas. */
    public const MAX_HOURS = 24;

    /** Até quantos dias à frente se reserva. */
    public const MAX_DAYS_AHEAD = 365;

    /** De quanto em quanto tempo começa um aluguer à hora. */
    public const HOUR_STEP = 30;

    public function __construct(private Business $business) {}

    // ── Pedido ──────────────────────────────────────────────────────

    /**
     * O que o cliente (ou o dono) pede, já em datas e horas. Não valida: ver check().
     *
     * - day: $in e $out são as datas escolhidas;
     * - month: $in é o primeiro dia, $qty os meses;
     * - hour: $in é o dia, $time a hora de início, $qty as horas.
     *
     * @return array{period: string, from: CarbonImmutable, to: CarbonImmutable, qty: int, startsAt: CarbonImmutable, endsAt: CarbonImmutable, occupiedUntil: CarbonImmutable}
     */
    public function quote(string $period, CarbonInterface $in, ?CarbonInterface $out = null, int $qty = 0, ?string $time = null): array
    {
        $from = CarbonImmutable::parse($in->toDateString());

        if ($period === 'hour') {
            $startsAt = CarbonImmutable::parse($from->toDateString().' '.($time ?: '00:00'));
            $endsAt = $startsAt->addHours(max(0, $qty));

            return ['period' => 'hour', 'from' => $from, 'to' => $from->addDay(), 'qty' => $qty, 'startsAt' => $startsAt,
                'endsAt' => $endsAt, 'occupiedUntil' => $endsAt->addMinutes((int) $this->business->prep_minutes)];
        }

        if ($period === 'month') {
            $to = $from->addMonthsNoOverflow(max(0, $qty));
        } else {
            [$from, $to, $qty] = $this->range($in, $out ?? $in);
            $period = 'day';
        }

        [$startsAt, $endsAt] = $this->moments($from, $to, $period);

        return ['period' => $period, 'from' => $from, 'to' => $to, 'qty' => $qty, 'startsAt' => $startsAt, 'endsAt' => $endsAt, 'occupiedUntil' => $endsAt];
    }

    /** O pedido de uma reserva que já existe (para mudar de unidade). */
    public function quoteOf(Booking $booking): array
    {
        return [
            'period' => $booking->rentPeriod(),
            'from' => CarbonImmutable::instance($booking->stay_from),
            'to' => CarbonImmutable::instance($booking->stay_to),
            'qty' => (int) $booking->nights,
            'startsAt' => CarbonImmutable::instance($booking->starts_at),
            'endsAt' => CarbonImmutable::instance($booking->ends_at),
            'occupiedUntil' => CarbonImmutable::instance($booking->occupied_until ?? $booking->ends_at),
        ];
    }

    /**
     * A reserva já prolongada: o mesmo início e mais $qty horas, noites/dias ou meses no fim.
     * Para ver se a unidade está livre, compara-se este pedido todo (ignorando a própria reserva),
     * assim também conta o tempo entre a saída antiga e a hora de entrada.
     */
    public function extension(Booking $booking, int $qty): array
    {
        $period = $booking->rentPeriod();
        $from = CarbonImmutable::instance($booking->stay_from);

        if ($period === 'hour') {
            $end = CarbonImmutable::instance($booking->ends_at)->addHours($qty);

            return ['period' => 'hour', 'from' => $from, 'to' => $end->startOfDay()->addDay(), 'qty' => (int) $booking->nights + $qty,
                'startsAt' => CarbonImmutable::instance($booking->starts_at), 'endsAt' => $end,
                'occupiedUntil' => $end->addMinutes((int) $this->business->prep_minutes)];
        }

        $oldTo = CarbonImmutable::instance($booking->stay_to);
        $to = $period === 'month' ? $from->addMonthsNoOverflow((int) $booking->nights + $qty) : $oldTo->addDays($qty);
        [, $endsAt] = $this->moments($from, $to, $period);

        return ['period' => $period, 'from' => $from, 'to' => $to, 'qty' => (int) $booking->nights + $qty,
            'startsAt' => CarbonImmutable::instance($booking->starts_at), 'endsAt' => $endsAt, 'occupiedUntil' => $endsAt];
    }

    /** O pedido cumpre as regras online? Erros na chave 'dates'. */
    public function check(array $quote): void
    {
        if (! in_array($quote['period'], $this->business->rentPeriods(), true)) {
            throw ValidationException::withMessages(['dates' => 'Este negócio não aluga '.$this->periodPhrase($quote['period']).'.']);
        }

        match ($quote['period']) {
            'hour' => $this->checkHours($quote),
            'month' => $this->checkMonths($quote),
            default => $this->validate($quote['from'], $quote['to'], $quote['qty']),
        };
    }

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

    /** As datas (por dias ou noites) servem? Erros na chave 'dates', com as palavras do negócio. */
    public function validate(CarbonImmutable $from, CarbonImmutable $to, int $nights): void
    {
        $w = $this->business->stayWords();

        if ($nights < 1) {
            throw ValidationException::withMessages(['dates' => $this->business->chargesPerDay()
                ? 'O último dia não pode ser antes do primeiro.'
                : 'A saída tem de ser depois da entrada.']);
        }

        $this->checkStart($from);

        $min = max(1, (int) $this->business->min_nights);

        if ($nights < $min) {
            throw ValidationException::withMessages(['dates' => "O mínimo é {$min} {$w['pers']}."]);
        }

        if ($nights > self::MAX_NIGHTS) {
            throw ValidationException::withMessages(['dates' => 'Para mais de '.self::MAX_NIGHTS." {$w['pers']}, fale diretamente com o negócio."]);
        }
    }

    // ── Horas do dia ────────────────────────────────────────────────

    /**
     * Horas a que se pode começar um aluguer de $hours horas nesse dia: de meia em meia hora,
     * dentro do horário do negócio, sem passar da hora de fecho nem dos períodos bloqueados.
     *
     * @return list<string> ex.: ['08:00', '08:30', …]
     */
    public function hourStarts(CarbonInterface $day, int $hours): array
    {
        $day = CarbonImmutable::parse($day->toDateString());
        $hours = max(1, $hours);
        $blocked = $this->blockedIntervals($day);
        $now = CarbonImmutable::now();
        $starts = [];

        foreach ($this->periods($day) as [$opens, $closes]) {
            for ($start = $opens; $start->addHours($hours)->lte($closes); $start = $start->addMinutes(self::HOUR_STEP)) {
                if ($start->gt($now) && ! $this->overlapsAny($start, $start->addHours($hours), $blocked)) {
                    $starts[] = $start->format('H:i');
                }
            }
        }

        return $starts;
    }

    // ── Unidades livres ─────────────────────────────────────────────

    /**
     * Unidades ligadas deste tipo, livres durante todo o pedido.
     *
     * @return Collection<int, Unit>
     */
    public function freeFor(UnitType $type, array $quote, ?int $ignoreBookingId = null): Collection
    {
        $units = $type->units()->active()->get();

        if ($units->isEmpty()) {
            return $units;
        }

        $busy = $this->busyUnitIds($units->pluck('id')->all(), $quote, $ignoreBookingId);

        return $units->reject(fn (Unit $unit) => in_array($unit->id, $busy, true))->values();
    }

    /**
     * Unidades ligadas deste tipo, livres em todos os dias [from, to) (por dias/noites).
     *
     * @return Collection<int, Unit>
     */
    public function freeUnits(UnitType $type, CarbonImmutable $from, CarbonImmutable $to, ?int $ignoreBookingId = null): Collection
    {
        [$startsAt, $endsAt] = $this->moments($from, $to);

        return $this->freeFor($type, ['period' => 'day', 'from' => $from, 'to' => $to, 'qty' => (int) $from->diffInDays($to),
            'startsAt' => $startsAt, 'endsAt' => $endsAt, 'occupiedUntil' => $endsAt], $ignoreBookingId);
    }

    /**
     * Os tipos à mostra onde cabem os hóspedes e com preço para o período,
     * com quantas unidades livres e o preço total.
     *
     * @return Collection<int, array{type: UnitType, free: int, total: float}>
     */
    public function options(array $quote, int $guests): Collection
    {
        $column = UnitType::PRICE_COLUMNS[$quote['period']];

        return $this->business->unitTypes()->active()->whereNotNull($column)->where('max_guests', '>=', $guests)->get()
            ->map(fn (UnitType $type) => [
                'type' => $type,
                'free' => $this->freeFor($type, $quote)->count(),
                'total' => (float) $type->priceFor($quote['period']) * $quote['qty'],
            ])
            ->values();
    }

    /**
     * Para o dono (balcão, mudar de unidade): todas as unidades ligadas livres durante o pedido,
     * de qualquer tipo. Primeiro as onde cabem os hóspedes, pela ordem dos tipos.
     *
     * @return Collection<int, Unit>
     */
    public function freeUnitsAny(array $quote, ?int $guests = null, ?int $ignoreBookingId = null): Collection
    {
        return $this->business->unitTypes()->get()
            ->flatMap(fn (UnitType $type) => $this->freeFor($type, $quote, $ignoreBookingId)->each->setRelation('type', $type))
            ->sortBy(fn (Unit $unit) => [$guests !== null && $unit->type->max_guests < $guests ? 1 : 0, $unit->type->position, $unit->position])
            ->values();
    }

    /**
     * Hora de entrada e de saída como momentos (para a agenda e os lembretes).
     * Por dia, a saída é no último dia; por noite e por mês, no dia de stay_to.
     */
    public function moments(CarbonImmutable $from, CarbonImmutable $to, string $period = 'day'): array
    {
        $in = substr((string) $this->business->checkin_time, 0, 5) ?: '14:00';
        $out = substr((string) $this->business->checkout_time, 0, 5) ?: '12:00';
        $lastDay = $period === 'day' && $this->business->chargesPerDay() ? $to->subDay() : $to;

        $start = CarbonImmutable::parse($from->toDateString().' '.$in);
        $end = CarbonImmutable::parse($lastDay->toDateString().' '.$out);

        // Por dia, com a devolução antes da hora de levantamento: entrega no dia seguinte.
        return [$start, $end->gt($start) ? $end : $end->addDay()];
    }

    /** "por hora", "por noite"/"por dia" ou "por mês". */
    public function periodPhrase(string $period): string
    {
        return 'por '.$this->business->periodWord($period);
    }

    // ── Auxiliares ──────────────────────────────────────────────────

    /**
     * Das unidades dadas, as que estão ocupadas ou bloqueadas durante o pedido.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function busyUnitIds(array $ids, array $quote, ?int $ignoreBookingId): array
    {
        $window = $this->window($quote);

        // Candidatas pelos dias; para os alugueres à hora compara-se depois a hora.
        $bookings = $this->business->bookings()
            ->whereIn('unit_id', $ids)
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->where('stay_from', '<=', $quote['to'])
            ->where('stay_to', '>=', $quote['from'])
            ->get(['id', 'unit_id', 'rent_period', 'stay_from', 'stay_to', 'starts_at', 'ends_at', 'occupied_until']);

        $busy = $bookings->filter(function (Booking $b) use ($quote, $window) {
            $theirs = $b->rentPeriod();

            // Dois alugueres por dias/meses: pelos dias, como sempre.
            if ($theirs !== 'hour' && $quote['period'] !== 'hour') {
                return $b->stay_from->lt($quote['to']) && $b->stay_to->gt($quote['from']);
            }

            [$start, $end] = $theirs === 'hour'
                ? [CarbonImmutable::instance($b->starts_at), CarbonImmutable::instance($b->occupied_until ?? $b->ends_at)]
                : $this->window(['period' => $theirs, 'from' => CarbonImmutable::instance($b->stay_from), 'to' => CarbonImmutable::instance($b->stay_to)]);

            return $start->lt($window[1]) && $end->gt($window[0]);
        })->pluck('unit_id');

        $lastDay = $quote['period'] === 'hour' ? $quote['from'] : $quote['to']->subDay();
        $blocked = $this->business->unitBlocks()
            ->whereIn('unit_id', $ids)
            ->where('starts_on', '<=', $lastDay)
            ->where('ends_on', '>=', $quote['from'])
            ->pluck('unit_id');

        return $busy->merge($blocked)->unique()->values()->all();
    }

    /**
     * O tempo que um pedido ocupa: à hora, [início, fim + preparação);
     * por dia (rent-a-car, salões), os dias inteiros; por noite e por mês, da entrada à saída
     * (mais a preparação).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function window(array $quote): array
    {
        if ($quote['period'] === 'hour') {
            return [$quote['startsAt'], $quote['occupiedUntil']];
        }

        if ($quote['period'] === 'day' && $this->business->chargesPerDay()) {
            return [$quote['from']->startOfDay(), $quote['to']->startOfDay()];
        }

        [$start, $end] = $this->moments($quote['from'], $quote['to'], $quote['period']);

        return [$start, $end->addMinutes((int) $this->business->prep_minutes)];
    }

    private function checkStart(CarbonImmutable $from): void
    {
        if ($from->lt(today())) {
            throw ValidationException::withMessages(['dates' => 'Escolha hoje ou um dia a seguir.']);
        }

        if ($from->gt(today()->addDays(self::MAX_DAYS_AHEAD))) {
            throw ValidationException::withMessages(['dates' => 'Só se reserva até um ano à frente.']);
        }
    }

    private function checkMonths(array $quote): void
    {
        $this->checkStart($quote['from']);

        if ($quote['qty'] < 1) {
            throw ValidationException::withMessages(['dates' => 'Escolha quantos meses.']);
        }

        if ($quote['qty'] > self::MAX_MONTHS) {
            throw ValidationException::withMessages(['dates' => 'Para mais de '.self::MAX_MONTHS.' meses, fale diretamente com o negócio.']);
        }
    }

    private function checkHours(array $quote): void
    {
        $this->checkStart($quote['from']);
        $min = max(1, (int) $this->business->min_hours);

        if ($quote['qty'] < $min) {
            throw ValidationException::withMessages(['dates' => 'O mínimo é '.$min.' '.($min === 1 ? 'hora' : 'horas').'.']);
        }

        if ($quote['qty'] > self::MAX_HOURS) {
            throw ValidationException::withMessages(['dates' => 'Para mais de '.self::MAX_HOURS.' horas, escolha por dia.']);
        }

        if (! in_array($quote['startsAt']->format('H:i'), $this->hourStarts($quote['from'], $quote['qty']), true)) {
            throw ValidationException::withMessages(['dates' => 'Escolha uma hora dentro do horário, que acabe antes de fechar.']);
        }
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

    /** Dias ou horas bloqueados pelo negócio todo (Horários). */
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
