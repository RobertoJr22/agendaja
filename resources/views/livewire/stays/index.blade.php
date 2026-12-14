<?php

use App\Actions\CreateWalkInStay;
use App\Actions\ManageBooking;
use App\Actions\SendBookingMessage;
use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Services\StayAvailability;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Agenda do modelo Quarto (docs/PLANO-NEGOCIOS.md, Fases C e D): quem entra, quem sai
 * e quem está hospedado em cada dia, o calendário de ocupação e as ações do dono.
 * Paga-se à chegada (o período todo); na saída aponta-se o que faltar e um extra.
 */
new #[Title('Reservas')] class extends Component {
    #[Url(as: 'dia')]
    public string $date = '';

    // Chegada / receber pagamento
    public ?int $arrivingId = null;
    public bool $onlyPayment = false;
    public string $method = 'cash';
    public int|string $amount = '';

    // Saída: o que faltar do aluguer e um extra
    public ?int $payingId = null;
    public int|string $extra = '';
    public string $extraNote = '';

    // Prolongar
    public ?int $extendingId = null;
    public int|string $extQty = 1;
    public int|string $extAmount = '';

    // Mudar de unidade
    public ?int $movingId = null;

    // Cancelar
    public ?int $cancellingId = null;

    // Mensagens
    public ?int $chatId = null;
    public string $reply = '';

    // Reserva ao balcão
    public string $wiPeriod = 'day';
    public string $wiIn = '';
    public string $wiOut = '';
    public int|string $wiQty = 1;
    public string $wiTime = '';
    public int|string $wiGuests = 2;
    public string $wiUnit = '';
    public string $wiName = '';
    public string $wiPhone = '';
    public string $wiEmail = '';
    public string $wiNotes = '';

    public function mount(): void
    {
        if (! $this->date || ! strtotime($this->date)) {
            $this->date = today()->toDateString();
        }
    }

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date);
    }

    /** Estadias do dia: entram, saem ou estão hospedados. */
    #[Computed]
    public function bookings()
    {
        $day = $this->day;

        return $this->business->bookings()
            ->whereNotNull('stay_from')
            ->with(['customer', 'messages', 'business', 'unit', 'unitType', 'payments', 'promotion'])
            ->withCount(['messages as unread_count' => fn ($q) => $q->where('sender', Party::Customer)->whereNull('read_at')])
            ->where('stay_from', '<=', $day)
            ->where(fn ($q) => $q->where('stay_to', '>', $day)->orWhereDate('ends_at', $day))
            ->orderBy('starts_at')
            ->get();
    }

    /** Segunda a domingo da semana escolhida, com quantas entradas há em cada dia. */
    #[Computed]
    public function week(): array
    {
        $start = $this->day->startOfWeek();
        $counts = $this->business->bookings()->occupying()->whereNotNull('stay_from')
            ->whereBetween('stay_from', [$start, $start->endOfWeek()])
            ->get(['stay_from'])
            ->countBy(fn ($b) => $b->stay_from->toDateString());

        return collect(range(0, 6))->map(fn ($i) => [
            'day' => $d = $start->addDays($i),
            'count' => $counts[$d->toDateString()] ?? 0,
        ])->all();
    }

    #[Computed]
    public function stats(): array
    {
        $day = $this->day;
        $active = $this->bookings->filter(fn ($b) => $b->status->occupiesSlot());
        $units = $this->business->units()->active()->count();

        return [
            'in' => $active->filter(fn ($b) => $b->stay_from->equalTo($day))->count(),
            'out' => $active->filter(fn ($b) => $b->ends_at->isSameDay($day))->count(),
            'night' => $active->filter(fn ($b) => $b->stay_to->gt($day))->pluck('unit_id')->unique()->count(),
            'units' => $units,
        ];
    }

    /** 14 dias a partir do dia escolhido: para cada unidade, o que ocupa cada noite. */
    #[Computed]
    public function occupancy(): array
    {
        $days = collect(range(0, 13))->map(fn ($i) => $this->day->addDays($i));
        $end = $days->last()->addDay();
        $units = $this->business->units()->with('type')->get();

        $stays = $this->business->bookings()
            ->whereNotNull('stay_from')
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])
            ->where('stay_from', '<', $end)
            ->where('stay_to', '>', $this->day)
            ->with('customer')
            ->get()
            ->groupBy('unit_id');

        $blocks = $this->business->unitBlocks()
            ->where('starts_on', '<', $end)
            ->where('ends_on', '>=', $this->day)
            ->get()
            ->groupBy('unit_id');

        $rows = $units->map(fn ($unit) => [
            'unit' => $unit,
            'cells' => $days->map(function ($d) use ($unit, $stays, $blocks) {
                $stay = ($stays[$unit->id] ?? collect())->first(fn ($b) => $b->stay_from->lte($d) && $b->stay_to->gt($d));

                if ($stay) {
                    return ['kind' => 'stay', 'name' => $stay->customer->name, 'first' => $stay->stay_from->equalTo($d)];
                }

                $block = ($blocks[$unit->id] ?? collect())->first(fn ($b) => $b->starts_on->lte($d) && $b->ends_on->gte($d));

                return $block ? ['kind' => 'block', 'name' => $block->reason ?? 'Bloqueado'] : ['kind' => 'free'];
            })->all(),
        ])->all();

        return ['days' => $days->all(), 'rows' => $rows];
    }

    public function goTo(string $date): void
    {
        $this->date = CarbonImmutable::parse($date)->toDateString();
        $this->refreshLists();
    }

    public function shift(int $days): void
    {
        $this->goTo($this->day->addDays($days)->toDateString());
    }

    // ── Ações ───────────────────────────────────────────────────────

    public function arrive(int $id, ManageBooking $manage): void
    {
        $manage->arrive($this->find($id));
        $this->refreshLists();
    }

    /** Chegou: regista a chegada e o pagamento do período (paga-se no início). */
    public function openArrival(int $id): void
    {
        $this->openPaymentModal($id, onlyPayment: false);
    }

    /** Receber o que falta do aluguer, a qualquer altura. */
    public function openPayment(int $id): void
    {
        $this->openPaymentModal($id, onlyPayment: true);
    }

    public function confirmArrival(ManageBooking $manage): void
    {
        $this->validate(['method' => ['required', 'in:cash,tpa,transfer'], 'amount' => ['required', 'numeric', 'min:0']], [], ['amount' => 'valor', 'method' => 'método']);
        $booking = $this->find($this->arrivingId);

        if ($this->onlyPayment && (float) $this->amount <= 0) {
            $this->addError('amount', 'Indique o valor recebido.');

            return;
        }

        if (! $this->onlyPayment && ! $booking->arrived_at) {
            $manage->arrive($booking);
        }

        if ((float) $this->amount > 0) {
            $manage->receive($booking, PaymentMethod::from($this->method), (float) $this->amount, 'rent');
        }

        Flux::modal('arrival')->close();
        $this->arrivingId = null;
        $this->refreshLists();
    }

    public function openCheckout(int $id): void
    {
        $booking = $this->find($id);
        $this->payingId = $booking->id;
        $this->method = 'cash';
        $this->extra = '';
        $this->extraNote = '';
        $this->resetValidation();
        Flux::modal('checkout')->show();
    }

    public function checkOut(ManageBooking $manage): void
    {
        $this->validate([
            'method' => ['required', 'in:cash,tpa,transfer'],
            'extra' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'extraNote' => ['nullable', 'string', 'max:100', new \App\Rules\CleanContent],
        ], [], ['extra' => 'extra', 'method' => 'método', 'extraNote' => 'motivo']);

        $manage->checkOut($this->find($this->payingId), PaymentMethod::from($this->method), (float) ($this->extra ?: 0), $this->extraNote ?: null);
        Flux::modal('checkout')->close();
        $this->payingId = null;
        $this->refreshLists();
    }

    // ── Prolongar ───────────────────────────────────────────────────

    #[Computed]
    public function extending(): ?Booking
    {
        return $this->extendingId ? $this->find($this->extendingId) : null;
    }

    /** O prolongamento pedido: novo fim, preço e se a unidade está livre a seguir. */
    #[Computed]
    public function extension(): ?array
    {
        $booking = $this->extending;
        $qty = (int) $this->extQty;

        if (! $booking || $qty < 1) {
            return null;
        }

        $availability = new StayAvailability($this->business);
        $quote = $availability->extension($booking, $qty);

        return [
            'endsAt' => $quote['endsAt'],
            'price' => (float) ($booking->unitType?->priceFor($booking->rentPeriod()) ?? 0) * $qty,
            'free' => $availability->freeUnitsAny($quote, ignoreBookingId: $booking->id)->contains('id', $booking->unit_id),
        ];
    }

    public function openExtend(int $id): void
    {
        $this->extendingId = $this->find($id)->id;
        $this->extQty = 1;
        $this->method = 'cash';
        unset($this->extending, $this->extension);
        $this->extAmount = (int) round($this->extension['price'] ?? 0);
        $this->resetValidation();
        Flux::modal('extend')->show();
    }

    public function updatedExtQty(): void
    {
        $this->extQty = max(1, min(99, (int) $this->extQty));
        unset($this->extension);
        $this->extAmount = (int) round($this->extension['price'] ?? 0);
    }

    public function extend(ManageBooking $manage): void
    {
        $this->validate([
            'extQty' => ['required', 'integer', 'min:1', 'max:99'],
            'method' => ['required', 'in:cash,tpa,transfer'],
            'extAmount' => ['required', 'numeric', 'min:0'],
        ], [], ['extQty' => 'quanto', 'method' => 'método', 'extAmount' => 'valor recebido']);

        $manage->extend($this->find($this->extendingId), (int) $this->extQty, PaymentMethod::from($this->method), (float) $this->extAmount);
        Flux::modal('extend')->close();
        $this->extendingId = null;
        $this->refreshLists();
    }

    public function noShow(int $id, ManageBooking $manage): void
    {
        $manage->markNoShow($this->find($id));
        $this->refreshLists();
    }

    public function confirmCancel(int $id): void
    {
        $this->cancellingId = $this->find($id)->id;
        Flux::modal('cancel-stay')->show();
    }

    public function cancel(ManageBooking $manage): void
    {
        $manage->cancelByOwner($this->find($this->cancellingId));
        $this->cancellingId = null;
        Flux::modal('cancel-stay')->close();
        $this->refreshLists();
    }

    // ── Mudar de unidade ────────────────────────────────────────────

    #[Computed]
    public function moving(): ?Booking
    {
        return $this->movingId ? $this->find($this->movingId) : null;
    }

    #[Computed]
    public function moveOptions()
    {
        $booking = $this->moving;

        return $booking
            ? (new StayAvailability($this->business))->freeUnitsAny((new StayAvailability($this->business))->quoteOf($booking), $booking->guests, $booking->id)
                ->reject(fn ($unit) => $unit->id === $booking->unit_id)->values()
            : collect();
    }

    public function openMove(int $id): void
    {
        $this->movingId = $this->find($id)->id;
        unset($this->moving, $this->moveOptions);
        $this->resetValidation();
        Flux::modal('move-unit')->show();
    }

    public function moveTo(int $unitId, ManageBooking $manage): void
    {
        $unit = $this->business->units()->findOrFail($unitId);
        $manage->changeUnit($this->find($this->movingId), $unit);

        $this->movingId = null;
        Flux::modal('move-unit')->close();
        $this->refreshLists();
    }

    // ── Mensagens ───────────────────────────────────────────────────

    public function openChat(int $id): void
    {
        $booking = $this->find($id);
        $booking->messages()->where('sender', Party::Customer)->whereNull('read_at')->update(['read_at' => now()]);

        $this->chatId = $booking->id;
        $this->reply = '';
        $this->resetValidation();
        unset($this->bookings);
        Flux::modal('chat')->show();
    }

    public function sendReply(SendBookingMessage $send): void
    {
        $send->handle($this->find($this->chatId), Party::Owner, $this->reply);
        $this->reply = '';
        unset($this->bookings);
    }

    // ── Reserva ao balcão ───────────────────────────────────────────

    /** O pedido do balcão (por horas, dias ou meses), ou null se ainda faltar alguma coisa. */
    private function wiQuote(): ?array
    {
        if (! strtotime($this->wiIn) || ($this->wiPeriod === 'day' && ! strtotime($this->wiOut))
            || ($this->wiPeriod === 'hour' && ! preg_match('/^\d{2}:\d{2}$/', $this->wiTime))) {
            return null;
        }

        $quote = (new StayAvailability($this->business))->quote(
            $this->wiPeriod, CarbonImmutable::parse($this->wiIn), strtotime($this->wiOut) ? CarbonImmutable::parse($this->wiOut) : null,
            (int) $this->wiQty, $this->wiTime ?: null,
        );

        return $quote['qty'] >= 1 ? $quote : null;
    }

    #[Computed]
    public function wiUnits()
    {
        $quote = $this->wiQuote();

        return $quote
            ? (new StayAvailability($this->business))->freeUnitsAny($quote, max(1, (int) $this->wiGuests))
                ->filter(fn ($unit) => $unit->type->priceFor($quote['period']) !== null)->values()
            : collect();
    }

    public function setWiPeriod(string $period): void
    {
        if (! in_array($period, ['hour', 'day', 'month'], true)) {
            return;
        }

        $this->wiPeriod = $period;
        $this->wiQty = $period === 'hour' ? max(1, (int) $this->business->min_hours) : 1;
        $this->wiUnit = '';
        unset($this->wiUnits);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['wiIn', 'wiOut', 'wiGuests', 'wiQty', 'wiTime'], true)) {
            unset($this->wiUnits);

            if ($this->wiUnit !== '' && ! $this->wiUnits->contains('id', (int) $this->wiUnit)) {
                $this->wiUnit = '';
            }
        }
    }

    public function openWalkIn(): void
    {
        $this->reset(['wiGuests', 'wiUnit', 'wiName', 'wiPhone', 'wiEmail', 'wiNotes', 'wiTime']);
        $this->resetValidation();
        $periods = $this->business->rentPeriods();
        $this->setWiPeriod(in_array('day', $periods, true) ? 'day' : $periods[0]);

        $first = $this->day->lt(today()) ? today() : $this->day;
        $this->wiIn = $first->toDateString();
        $this->wiOut = ($this->business->chargesPerDay() ? $first : $first->addDay())->toDateString();
        unset($this->wiUnits);

        Flux::modal('walk-in')->show();
    }

    public function createWalkIn(CreateWalkInStay $action): void
    {
        $data = $this->validate([
            'wiIn' => ['required', 'date'],
            'wiOut' => [$this->wiPeriod === 'day' ? 'required' : 'nullable', 'date'],
            'wiQty' => ['required', 'integer', 'min:1', 'max:'.($this->wiPeriod === 'hour' ? 24 : 60)],
            'wiTime' => [$this->wiPeriod === 'hour' ? 'required' : 'nullable', 'date_format:H:i'],
            'wiGuests' => ['required', 'integer', 'min:1', 'max:500'],
            'wiName' => ['required', 'string', 'max:80', new \App\Rules\CleanContent],
            'wiPhone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'],
            'wiEmail' => ['nullable', 'email', 'max:120'],
            'wiNotes' => ['nullable', 'string', 'max:500', new \App\Rules\CleanContent],
            'wiUnit' => ['nullable'],
        ], [], [
            'wiIn' => 'entrada', 'wiOut' => 'saída', 'wiQty' => 'quanto', 'wiTime' => 'hora', 'wiGuests' => 'pessoas', 'wiName' => 'nome',
            'wiPhone' => 'telefone', 'wiEmail' => 'email', 'wiNotes' => 'observações',
        ]);

        $action->handle(
            $this->business,
            CarbonImmutable::parse($data['wiIn']),
            CarbonImmutable::parse($data['wiOut'] ?: $data['wiIn']),
            (int) $data['wiGuests'],
            ['name' => $data['wiName'], 'phone' => $data['wiPhone'], 'email' => $data['wiEmail'] ?: null, 'notes' => $data['wiNotes']],
            $data['wiUnit'] !== '' && $data['wiUnit'] !== null ? (int) $data['wiUnit'] : null,
            $this->wiPeriod,
            (int) $data['wiQty'],
            $data['wiTime'] ?: null,
        );

        Flux::modal('walk-in')->close();
        $this->goTo($this->wiIn);
    }

    // ── Auxiliares ──────────────────────────────────────────────────

    /** Só encontra estadias do próprio negócio. */
    private function find(?int $id): Booking
    {
        return $this->business->bookings()->whereNotNull('stay_from')->with(['business', 'customer', 'unit', 'unitType', 'payments'])->findOrFail($id);
    }

    /** O painel «Sinais» mudou uma marcação (recebido, cancelada…). */
    #[On('deposit-changed')]
    public function depositChanged(): void
    {
        $this->refreshLists();
    }

    private function refreshLists(): void
    {
        unset($this->bookings, $this->week, $this->stats, $this->day, $this->occupancy, $this->moving, $this->moveOptions, $this->extending, $this->extension);
    }

    private function openPaymentModal(int $id, bool $onlyPayment): void
    {
        $booking = $this->find($id);
        $this->arrivingId = $booking->id;
        $this->onlyPayment = $onlyPayment;
        $this->method = 'cash';
        $this->amount = (int) round($booking->rentDue());
        $this->resetValidation();
        Flux::modal('arrival')->show();
    }
}; ?>

@php
    $manage = app(\App\Actions\ManageBooking::class);
    $w = $this->business->stayWords();
    $statusStyles = [
        'confirmed' => 'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300',
        'completed' => 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300',
        'cancelled' => 'bg-zinc-100 text-zinc-400 line-through dark:bg-zinc-800',
        'no_show' => 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300',
    ];
@endphp

<div class="mx-auto w-full max-w-5xl">
    <x-page-header title="Reservas" :subtitle="ucfirst($this->day->translatedFormat('l, j \d\e F'))">
        <flux:button icon="arrow-down-tray" :href="route('export.bookings')" aria-label="Exportar para Excel" title="Exportar para Excel (últimos 12 meses)" />
        <flux:button variant="primary" icon="plus" wire:click="openWalkIn">
            <span class="hidden sm:inline">Reserva ao balcão</span>
            <span class="sm:hidden">Nova</span>
        </flux:button>
    </x-page-header>

    <livewire:deposits.pending />

    @unless ($this->business->accepts_reservations)
        <flux:callout icon="information-circle" color="amber" class="mb-6">
            <flux:callout.text>As reservas online estão desligadas. Pode continuar a registar reservas ao balcão. <a href="{{ route('units.index') }}" wire:navigate class="font-semibold underline">Ligar em {{ ucfirst($w['units']) }}</a></flux:callout.text>
        </flux:callout>
    @endunless

    {{-- Semana --}}
    <div class="card mb-6 p-2 animate-fade-up">
        <div class="flex items-center gap-1">
            <flux:button variant="ghost" size="sm" icon="chevron-left" wire:click="shift(-7)" aria-label="Semana anterior" />
            <div class="grid flex-1 grid-cols-7 gap-1">
                @foreach ($this->week as $item)
                    @php $isOn = $item['day']->toDateString() === $date; @endphp
                    <button type="button" wire:key="wk-{{ $item['day']->toDateString() }}" wire:click="goTo('{{ $item['day']->toDateString() }}')"
                        @class([
                            'relative flex flex-col items-center rounded-xl py-2 transition duration-200',
                            'bg-brand-600 text-white shadow-sm' => $isOn,
                            'hover:bg-zinc-100 dark:hover:bg-zinc-800' => ! $isOn,
                        ])>
                        <span @class(['text-[11px] font-medium uppercase', 'text-white/80' => $isOn, 'text-zinc-500' => ! $isOn])>{{ $item['day']->translatedFormat('D') }}</span>
                        <span @class(['text-lg font-extrabold leading-tight', 'text-brand-600 dark:text-brand-400' => ! $isOn && $item['day']->isToday()])>{{ $item['day']->format('j') }}</span>
                        <span @class([
                            'mt-0.5 h-1.5 w-1.5 rounded-full',
                            'bg-white' => $isOn && $item['count'],
                            'bg-brand-500' => ! $isOn && $item['count'],
                            'bg-transparent' => ! $item['count'],
                        ])></span>
                    </button>
                @endforeach
            </div>
            <flux:button variant="ghost" size="sm" icon="chevron-right" wire:click="shift(7)" aria-label="Semana seguinte" />
        </div>
        @unless ($this->day->isToday())
            <div class="mt-1 text-center">
                <flux:button variant="subtle" size="xs" wire:click="goTo('{{ today()->toDateString() }}')">Ir para hoje</flux:button>
            </div>
        @endunless
    </div>

    {{-- Números do dia --}}
    <div class="mb-6 grid grid-cols-3 gap-3 text-center sm:text-left">
        @foreach ([
            [$w['unit'] === 'viatura' ? 'Levantamentos' : 'Entradas', $this->stats['in']],
            [$w['unit'] === 'viatura' ? 'Devoluções' : 'Saídas', $this->stats['out']],
            [$this->business->chargesPerDay() ? 'Ocupados' : 'Ocupados esta noite', $this->stats['night'].'/'.$this->stats['units']],
        ] as [$label, $value])
            <div class="card px-3 py-3 sm:px-5 sm:py-4">
                <div class="truncate text-xs font-medium text-zinc-500 sm:text-sm">{{ $label }}</div>
                <div class="mt-1 truncate text-lg font-extrabold tracking-tight sm:text-2xl">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    <flux:error name="booking" class="mb-4" />
    <flux:error name="unit" class="mb-4" />

    {{-- Lista do dia --}}
    <div wire:loading.class="opacity-60" wire:target="goTo,shift" class="space-y-3 transition-opacity">
        @forelse ($this->bookings as $booking)
            @php
                $status = $booking->status;
                $suggestNoShow = $manage->canMarkNoShow($booking);
                $phone = $booking->customer->phone;
                $hourly = $booking->rentPeriod() === 'hour';
                $entering = ! $hourly && $booking->stay_from->equalTo($this->day);
                $leaving = ! $hourly && $booking->ends_at->isSameDay($this->day);
            @endphp

            <article wire:key="st-{{ $booking->id }}" @class([
                'card flex flex-col gap-4 p-4 animate-fade-up sm:flex-row sm:p-5',
                'opacity-60' => in_array($status, [BookingStatus::Cancelled, BookingStatus::NoShow]),
                '!border-highlight-400/60' => $suggestNoShow,
            ])>
                <div class="flex shrink-0 items-center gap-3 sm:w-28 sm:flex-col sm:items-start sm:gap-1">
                    <span @class([
                        'rounded-full px-2 py-0.5 text-xs font-bold',
                        'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' => $entering,
                        'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' => $leaving && ! $entering,
                        'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300' => $hourly,
                        'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' => ! $hourly && ! $entering && ! $leaving,
                    ])>{{ $hourly ? 'Por horas' : ($entering ? ($w['unit'] === 'viatura' ? 'Levanta' : 'Entra') : ($leaving ? ($w['unit'] === 'viatura' ? 'Devolve' : 'Sai') : ($w['unit'] === 'viatura' ? 'Alugada' : 'Hospedado'))) }}</span>
                    <span class="text-sm tabular-nums text-zinc-500">{{ $booking->timeLine() }}</span>
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold">{{ $booking->customer->name }}</span>
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $statusStyles[$status->value] }}">{{ $status->label() }}</span>
                        @if ($booking->is_walk_in)
                            <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-500 dark:bg-zinc-800">Balcão</span>
                        @endif
                        @if ($booking->customer->is_blocked)
                            <span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-600 dark:bg-red-950/50">Bloqueado online</span>
                        @endif
                    </div>

                    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-2.5 py-0.5 font-semibold text-brand-800 dark:bg-brand-950/60 dark:text-brand-200">
                            <flux:icon.key variant="micro" /> {{ $booking->unit?->name ?? ucfirst($w['unit']).' apagado' }}
                        </span>
                        <span class="text-zinc-500">{{ $booking->summary() }}</span>
                        <span class="font-semibold">· {{ format_kz($booking->total_price) }}</span>
                    </div>

                    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm text-zinc-500">
                        <a href="tel:{{ $phone }}" class="inline-flex items-center gap-1 hover:text-brand-600"><flux:icon.phone variant="micro" /> {{ $phone }}</a>
                        <a href="https://wa.me/{{ whatsapp_number($phone) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 hover:text-brand-600"><flux:icon.chat-bubble-left-right variant="micro" /> WhatsApp</a>
                        <span>{{ $booking->code }}</span>
                    </div>

                    <x-promo-note :booking="$booking" class="mt-2" />
                    @if ($booking->notes)
                        <div class="mt-2 rounded-lg bg-zinc-50 px-3 py-2 text-sm text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">“{{ $booking->notes }}”</div>
                    @endif

                    @if ($booking->arrived_at && $status === BookingStatus::Confirmed)
                        <div class="mt-3 inline-flex items-center gap-1 text-sm font-medium text-brand-700 dark:text-brand-300">
                            <flux:icon.check-circle variant="mini" /> Chegou {{ $booking->arrived_at->isSameDay($this->day) ? 'às '.$booking->arrived_at->format('H:i') : 'a '.$booking->arrived_at->translatedFormat('j M') }}
                        </div>
                    @endif

                    @if ($booking->payments->isNotEmpty())
                        <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-sm text-zinc-500">
                            @foreach ($booking->payments as $payment)
                                <span wire:key="pay-{{ $payment->id }}">{{ $payment->label() }}: {{ format_kz($payment->amount) }} · {{ $payment->method->label() }}</span>
                            @endforeach
                        </div>
                    @elseif ($status === BookingStatus::Completed && $booking->paid_at)
                        <div class="mt-2 text-sm text-zinc-500">Pago {{ format_kz($booking->amount_paid) }} · {{ $booking->payment_method?->label() }}</div>
                    @endif
                    @if ($status === BookingStatus::Confirmed && $booking->arrived_at && ($due = $booking->rentDue()) > 0)
                        <div class="mt-1 text-sm font-semibold text-highlight-600">Por receber: {{ format_kz($due) }}</div>
                    @endif

                    @if ($suggestNoShow)
                        <div class="mt-3 flex items-center gap-2 text-sm font-medium text-highlight-600">
                            <flux:icon.exclamation-triangle variant="mini" /> Ainda não chegou. Pode marcar a falta e as noites ficam livres.
                        </div>
                    @endif

                    @include('livewire.deposits.badge')

                    @if ($booking->messages->isNotEmpty() || $status === BookingStatus::Confirmed)
                        <button type="button" wire:click="openChat({{ $booking->id }})" class="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-zinc-500 hover:text-brand-600">
                            <flux:icon.chat-bubble-left-ellipsis variant="mini" />
                            Mensagens{{ $booking->messages->count() ? ' ('.$booking->messages->count().')' : '' }}
                            @if ($booking->unread_count)
                                <span class="rounded-full bg-highlight-500 px-1.5 text-[11px] font-bold text-white animate-pop">{{ $booking->unread_count }} nova{{ $booking->unread_count > 1 ? 's' : '' }}</span>
                            @endif
                        </button>
                    @endif
                </div>

                @if ($status === BookingStatus::Confirmed)
                    <div class="flex shrink-0 items-start gap-2 sm:flex-col sm:items-end">
                        @if (! $booking->arrived_at && $booking->stay_from->lte(today()))
                            <flux:button size="sm" variant="primary" icon="check" wire:click="openArrival({{ $booking->id }})">{{ $w['unit'] === 'viatura' ? 'Levantou' : 'Chegou' }}</flux:button>
                        @elseif ($booking->arrived_at)
                            <flux:button size="sm" variant="primary" icon="banknotes" wire:click="openCheckout({{ $booking->id }})">{{ $w['unit'] === 'viatura' ? 'Devolveu' : 'Saiu' }}</flux:button>
                        @endif

                        <flux:dropdown align="end">
                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Mais ações" />
                            <flux:menu>
                                <flux:menu.item icon="plus-circle" wire:click="openExtend({{ $booking->id }})">Prolongar</flux:menu.item>
                                @if ($booking->arrived_at && $booking->rentDue() > 0)
                                    <flux:menu.item icon="banknotes" wire:click="openPayment({{ $booking->id }})">Receber pagamento</flux:menu.item>
                                @endif
                                <flux:menu.item icon="arrows-right-left" wire:click="openMove({{ $booking->id }})">Mudar de {{ $w['unit'] }}</flux:menu.item>
                                <flux:menu.item icon="user-minus" wire:click="noShow({{ $booking->id }})" :disabled="! $suggestNoShow">Não compareceu</flux:menu.item>
                                <flux:menu.separator />
                                <flux:menu.item icon="x-mark" variant="danger" wire:click="confirmCancel({{ $booking->id }})">Cancelar reserva</flux:menu.item>
                            </flux:menu>
                        </flux:dropdown>
                    </div>
                @endif
            </article>
        @empty
            <div class="card flex flex-col items-center px-6 py-14 text-center animate-fade-up">
                <div class="mb-3 flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                    <flux:icon.key />
                </div>
                <p class="font-semibold">Ninguém entra, sai ou está hospedado neste dia</p>
                <p class="mt-1 text-sm text-zinc-500">Partilhe o seu link ou registe uma reserva ao balcão.</p>
            </div>
        @endforelse
    </div>

    {{-- Calendário de ocupação --}}
    <section class="card mt-8 p-4 sm:p-5 animate-fade-up">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <flux:heading>Ocupação nos próximos 14 dias</flux:heading>
            <div class="flex items-center gap-3 text-xs text-zinc-500">
                <span class="inline-flex items-center gap-1"><span class="size-3 rounded bg-brand-500"></span> Reservado</span>
                <span class="inline-flex items-center gap-1"><span class="size-3 rounded bg-zinc-400"></span> Bloqueado</span>
                <span class="inline-flex items-center gap-1"><span class="size-3 rounded border border-zinc-300 dark:border-zinc-600"></span> Livre</span>
            </div>
        </div>
        @if (empty($this->occupancy['rows']))
            <p class="text-sm text-zinc-500">Ainda não tem {{ $w['units'] }}. Crie-os em <a href="{{ route('units.index') }}" wire:navigate class="font-semibold underline">{{ ucfirst($w['units']) }}</a>.</p>
        @else
            <div class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                <table class="w-full min-w-[640px] border-separate border-spacing-0.5 text-xs">
                    <thead>
                        <tr>
                            <th class="sticky left-0 bg-white pr-2 text-left font-medium text-zinc-500 dark:bg-zinc-900"></th>
                            @foreach ($this->occupancy['days'] as $d)
                                <th @class(['w-9 font-medium', 'text-brand-600' => $d->isToday(), 'text-zinc-500' => ! $d->isToday()])>
                                    <div class="uppercase">{{ mb_substr($d->translatedFormat('D'), 0, 3) }}</div>
                                    <div class="text-sm font-bold">{{ $d->format('j') }}</div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->occupancy['rows'] as $row)
                            <tr wire:key="oc-{{ $row['unit']->id }}">
                                <th class="sticky left-0 max-w-32 truncate bg-white pr-2 text-left font-semibold dark:bg-zinc-900" title="{{ $row['unit']->type?->name }}">{{ $row['unit']->name }}</th>
                                @foreach ($row['cells'] as $cell)
                                    <td @class([
                                        'h-7 rounded text-center font-bold',
                                        'bg-brand-500 text-white' => $cell['kind'] === 'stay',
                                        'bg-zinc-400 text-white dark:bg-zinc-600' => $cell['kind'] === 'block',
                                        'border border-zinc-200 dark:border-zinc-700' => $cell['kind'] === 'free',
                                    ]) @if ($cell['kind'] !== 'free') title="{{ $cell['name'] }}" @endif>
                                        @if ($cell['kind'] === 'stay' && $cell['first']) {{ mb_strtoupper(mb_substr($cell['name'], 0, 1)) }} @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{-- Modal: reserva ao balcão --}}
    <flux:modal name="walk-in" class="w-full max-w-lg">
        <form wire:submit="createWalkIn" class="space-y-5">
            <div>
                <flux:heading size="lg">Reserva ao balcão</flux:heading>
                <flux:text class="mt-1">Para quem ligou, escreveu ou chegou sem reserva. Pode reservar fora das regras online.</flux:text>
            </div>

            @if (count($this->business->rentPeriods()) > 1)
                <div class="flex gap-1 rounded-xl bg-zinc-100 p-1 dark:bg-zinc-800">
                    @foreach ($this->business->rentPeriods() as $period)
                        <button type="button" wire:key="wip-{{ $period }}" wire:click="setWiPeriod('{{ $period }}')" @class([
                            'flex-1 rounded-lg py-1.5 text-sm font-semibold transition',
                            'bg-white text-brand-700 shadow-sm dark:bg-zinc-900 dark:text-brand-300' => $wiPeriod === $period,
                            'text-zinc-600 dark:text-zinc-400' => $wiPeriod !== $period,
                        ])>{{ ['hour' => 'Por horas', 'day' => $this->business->chargesPerDay() ? 'Por dias' : 'Por noites', 'month' => 'Por meses'][$period] }}</button>
                    @endforeach
                </div>
            @endif

            <div class="grid grid-cols-3 gap-3">
                @if ($wiPeriod === 'day')
                    <flux:input wire:model.live="wiIn" type="date" :label="$w['in']" required />
                    <flux:input wire:model.live="wiOut" type="date" :label="$w['out']" required />
                @elseif ($wiPeriod === 'hour')
                    <flux:input wire:model.live="wiIn" type="date" label="Dia" required />
                    <div class="grid grid-cols-2 gap-2">
                        <flux:input wire:model.live.debounce.400ms="wiTime" type="time" label="Início" required />
                        <flux:input wire:model.live.debounce.400ms="wiQty" type="number" min="1" max="24" label="Horas" required />
                    </div>
                @else
                    <flux:input wire:model.live="wiIn" type="date" label="Começa a" required />
                    <flux:input wire:model.live.debounce.400ms="wiQty" type="number" min="1" max="60" label="Meses" required />
                @endif
                <flux:input wire:model.live.debounce.400ms="wiGuests" type="number" min="1" label="Pessoas" required />
            </div>
            <flux:error name="wiOut" />
            <flux:error name="wiTime" />
            <flux:error name="wiQty" />

            <flux:select wire:model="wiUnit" :label="ucfirst($w['unit'])">
                <flux:select.option value="">O primeiro livre onde cabem</flux:select.option>
                @foreach ($this->wiUnits as $unit)
                    <flux:select.option :value="$unit->id">{{ $unit->name }} · {{ $unit->type->name }} · {{ format_kz($unit->type->priceFor($wiPeriod)) }}/{{ $this->business->periodWord($wiPeriod) }}{{ $unit->type->max_guests < (int) $wiGuests ? ' (pequeno demais)' : '' }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="wiUnit" />
            @if ($wiIn && ($wiPeriod !== 'day' || $wiOut) && ($wiPeriod !== 'hour' || $wiTime) && $this->wiUnits->isEmpty())
                <flux:text class="-mt-3 text-sm text-highlight-600">Não há {{ $w['units'] }} livres {{ $wiPeriod === 'hour' ? 'a essa hora' : 'nessas datas' }}.</flux:text>
            @endif

            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input wire:model="wiName" label="Nome" required />
                <flux:input wire:model="wiPhone" label="Telefone" type="tel" placeholder="923 000 000" required />
            </div>
            <flux:input wire:model="wiEmail" label="Email (opcional)" type="email" description:trailing="Se indicar, o cliente recebe a confirmação." />
            <flux:textarea wire:model="wiNotes" label="Observações" rows="2" placeholder="Ex.: Chega tarde" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Reservar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal: chegada e pagamento (ou só receber) --}}
    <flux:modal name="arrival" class="w-full max-w-md">
        @php $arriving = $arrivingId ? $this->bookings->firstWhere('id', $arrivingId) : null; @endphp
        <form wire:submit="confirmArrival" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $onlyPayment ? 'Receber pagamento' : ($w['unit'] === 'viatura' ? 'Levantamento e pagamento' : 'Chegada e pagamento') }}</flux:heading>
                @if ($arriving)
                    <flux:text class="mt-1">{{ $arriving->customer->name }} · {{ $arriving->summary() }}</flux:text>
                @endif
            </div>
            @if ($arriving)
                <div class="space-y-1.5 rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/60">
                    <div class="flex justify-between"><span>Total da reserva</span><span>{{ format_kz($arriving->total_price) }}</span></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-1.5 font-bold dark:border-zinc-700"><span>A receber</span><span>{{ format_kz($arriving->rentDue()) }}</span></div>
                </div>
            @endif
            <flux:text class="text-sm">Paga-se o período todo no início. O dinheiro é recebido por si; aqui só fica apontado.</flux:text>

            <flux:radio.group wire:model="method" label="Método de pagamento" variant="segmented">
                @foreach (PaymentMethod::cases() as $m)
                    <flux:radio :value="$m->value" :label="$m->label()" />
                @endforeach
            </flux:radio.group>

            <flux:input wire:model="amount" type="number" min="0" step="50" label="Valor recebido (Kz)" :description:trailing="$onlyPayment ? null : '0 se ainda não pagou.'" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check">Registar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal: prolongar --}}
    <flux:modal name="extend" class="w-full max-w-md">
        <form wire:submit="extend" class="space-y-5">
            <div>
                <flux:heading size="lg">Prolongar</flux:heading>
                @if ($this->extending)
                    <flux:text class="mt-1">{{ $this->extending->customer->name }} · {{ $this->extending->summary() }} · {{ $this->extending->timeLine() }}</flux:text>
                @endif
            </div>

            @if ($this->extending)
                @php
                    $per = $this->extending->rentPeriod();
                    $unitWord = ['hour' => 'Mais horas', 'month' => 'Mais meses', 'day' => 'Mais '.$w['pers']][$per];
                @endphp
                <flux:input wire:model.live.debounce.400ms="extQty" type="number" min="1" max="99" :label="$unitWord" />
                <flux:error name="extQty" />

                @if ($this->extension)
                    <div class="space-y-1.5 rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/60">
                        <div class="flex justify-between"><span>Novo fim</span><span class="first-letter:uppercase">{{ $this->extension['endsAt']->translatedFormat('D, j M') }}, {{ $this->extension['endsAt']->format('H:i') }}</span></div>
                        <div class="flex justify-between border-t border-zinc-200 pt-1.5 font-bold dark:border-zinc-700"><span>Preço a mais</span><span>{{ format_kz($this->extension['price']) }}</span></div>
                    </div>
                    @unless ($this->extension['free'])
                        <flux:callout icon="exclamation-triangle" color="amber">
                            <flux:callout.text>{{ $this->extending->unit?->name }} não está livre a seguir. Mude primeiro de {{ $w['unit'] }} ou prolongue menos.</flux:callout.text>
                        </flux:callout>
                    @endunless
                @endif

                <flux:radio.group wire:model="method" label="Método de pagamento" variant="segmented">
                    @foreach (PaymentMethod::cases() as $m)
                        <flux:radio :value="$m->value" :label="$m->label()" />
                    @endforeach
                </flux:radio.group>
                <flux:input wire:model="extAmount" type="number" min="0" step="50" label="Valor recebido agora (Kz)" description:trailing="O período novo paga-se por inteiro. 0 se paga depois." />
            @endif

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="plus-circle" :disabled="! ($this->extension['free'] ?? false)">Prolongar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal: saída e pagamento --}}
    <flux:modal name="checkout" class="w-full max-w-md">
        @php $paying = $payingId ? $this->bookings->firstWhere('id', $payingId) : null; @endphp
        <form wire:submit="checkOut" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $w['unit'] === 'viatura' ? 'Devolução e pagamento' : 'Saída e pagamento' }}</flux:heading>
                @if ($paying)
                    <flux:text class="mt-1">{{ $paying->customer->name }} · {{ $paying->summary() }}</flux:text>
                @endif
            </div>
            @if ($paying)
                <div class="space-y-1.5 rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/60">
                    <div class="flex justify-between"><span>Total da reserva</span><span>{{ format_kz($paying->total_price) }}</span></div>
                    <div class="flex justify-between"><span>Já recebido</span><span>{{ format_kz($paying->payments->where('kind', '!=', 'extra')->sum('amount')) }}</span></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-1.5 font-bold dark:border-zinc-700"><span>Falta receber</span><span>{{ format_kz($paying->rentDue()) }}</span></div>
                </div>
                @if ($paying->rentPeriod() !== 'hour' && $paying->stay_to->gt(today()->addDay()))
                    <flux:text class="text-sm">Se sair antes do previsto, o tempo que falta fica livre.</flux:text>
                @endif
            @endif

            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="extra" type="number" min="0" step="50" label="Extra (Kz)" placeholder="0" />
                <flux:input wire:model="extraNote" label="Motivo do extra" :placeholder="$w['unit'] === 'viatura' ? 'Ex.: Combustível' : 'Ex.: Minibar'" />
            </div>
            <flux:text class="-mt-3 text-xs">Opcional: atraso, combustível, danos, minibar…</flux:text>

            <flux:radio.group wire:model="method" label="Método de pagamento" variant="segmented">
                @foreach (PaymentMethod::cases() as $m)
                    <flux:radio :value="$m->value" :label="$m->label()" />
                @endforeach
            </flux:radio.group>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check">Registar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal: mudar de unidade --}}
    <flux:modal name="move-unit" class="w-full max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Mudar de {{ $w['unit'] }}</flux:heading>
                @if ($this->moving)
                    <flux:text class="mt-1">{{ $this->moving->customer->name }} · {{ $this->moving->summary() }} · {{ $this->moving->timeLine() }}</flux:text>
                @endif
            </div>
            <div class="space-y-2">
                @forelse ($this->moveOptions as $unit)
                    <button type="button" wire:key="mv-{{ $unit->id }}" wire:click="moveTo({{ $unit->id }})" class="flex w-full items-center justify-between gap-3 rounded-xl border border-zinc-200 p-3 text-left hover:border-brand-400 dark:border-zinc-700">
                        <span>
                            <span class="font-semibold">{{ $unit->name }}</span>
                            <span class="text-sm text-zinc-500">· {{ $unit->type->name }}</span>
                        </span>
                        <span @class(['text-sm', 'text-zinc-500' => $unit->type->max_guests >= ($this->moving?->guests ?? 1), 'text-highlight-600' => $unit->type->max_guests < ($this->moving?->guests ?? 1)])>{{ $unit->type->guestsLabel() }}</span>
                    </button>
                @empty
                    <p class="py-4 text-center text-sm text-zinc-500">Não há outro {{ $w['unit'] }} livre nessas datas.</p>
                @endforelse
            </div>
            <flux:text class="text-xs">O preço da reserva não muda.</flux:text>
        </div>
    </flux:modal>

    {{-- Modal: cancelar --}}
    <flux:modal name="cancel-stay" class="w-full max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Cancelar a reserva?</flux:heading>
                <flux:text class="mt-2">O cliente é avisado e não conta como falta. As datas ficam livres.</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Voltar</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="cancel">Cancelar reserva</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Modal: mensagens --}}
    <flux:modal name="chat" class="w-full max-w-md">
        @php $chat = $chatId ? $this->bookings->firstWhere('id', $chatId) : null; @endphp
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Mensagens</flux:heading>
                @if ($chat)
                    <flux:text class="mt-1">{{ $chat->customer->name }} · {{ $chat->timeLine() }}</flux:text>
                @endif
            </div>

            <div class="max-h-72 space-y-2 overflow-y-auto">
                @forelse ($chat?->messages ?? [] as $msg)
                    <div wire:key="cm-{{ $msg->id }}" @class([
                        'max-w-[85%] rounded-2xl px-3.5 py-2 text-sm',
                        'ml-auto rounded-br-md bg-brand-600 text-white' => $msg->sender === Party::Owner,
                        'rounded-bl-md bg-zinc-100 dark:bg-zinc-800' => $msg->sender === Party::Customer,
                    ])>
                        <p>{{ $msg->body }}</p>
                        <p @class(['mt-0.5 text-[11px]', 'text-white/70' => $msg->sender === Party::Owner, 'text-zinc-500' => $msg->sender === Party::Customer])>{{ $msg->created_at->format('d/m H:i') }}</p>
                    </div>
                @empty
                    <p class="py-6 text-center text-sm text-zinc-500">Ainda não há mensagens.</p>
                @endforelse
            </div>

            @if ($chat && $chat->status === BookingStatus::Confirmed)
                <form wire:submit="sendReply" class="flex gap-2">
                    <div class="flex-1"><flux:input wire:model="reply" placeholder="Ex.: O seu quarto está pronto" maxlength="500" /></div>
                    <flux:button type="submit" variant="primary" icon="paper-airplane" aria-label="Enviar" />
                </form>
                <flux:error name="message" />
                <flux:text class="text-xs">O cliente recebe a mensagem por email.</flux:text>
            @endif
        </div>
    </flux:modal>
</div>
