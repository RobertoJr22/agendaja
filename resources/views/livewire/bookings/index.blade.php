<?php

use App\Actions\CreateWalkInBooking;
use App\Actions\ManageBooking;
use App\Actions\SendBookingMessage;
use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Services\Availability;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Title('Marcações')] class extends Component {
    use WithFileUploads;

    #[Url(as: 'dia')]
    public string $date = '';

    /** Filtro da agenda por profissional ('' = todos). */
    #[Url(as: 'prof')]
    public string $staffFilter = '';

    // Trocar profissional
    public ?int $changingId = null;

    // Concluir / pagamento
    public ?int $payingId = null;
    public string $method = 'cash';
    public int|string $amount = '';

    // Cancelar
    public ?int $cancellingId = null;

    // Marcação ao balcão
    public array $wiServices = [];
    public string $wiDate = '';
    public string $wiTime = '';
    public string $wiName = '';
    public string $wiPhone = '';
    public string $wiEmail = '';
    public string $wiNotes = '';
    public string $wiStaff = '';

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

    #[Computed]
    public function bookings()
    {
        return $this->business->bookings()
            ->with(['customer', 'items', 'messages', 'business', 'staffMember', 'promotion'])
            ->withCount(['messages as unread_count' => fn ($q) => $q->where('sender', Party::Customer)->whereNull('read_at')])
            ->whereDate('starts_at', $this->date)
            ->when($this->staffFilter !== '', fn ($q) => $q->where('staff_member_id', (int) $this->staffFilter))
            ->orderBy('starts_at')
            ->get();
    }

    // ── Mensagens ───────────────────────────────────────────────────

    public ?int $chatId = null;
    public string $reply = '';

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

    public $voice = null;

    public function sendOwnerVoice(SendBookingMessage $send, int $seconds): void
    {
        $this->validate(['voice' => ['required', 'file', 'max:3072']], [], ['voice' => 'nota de voz']);
        $send->voice($this->find($this->chatId), Party::Owner, $this->voice, $seconds);
        $this->voice = null;
        unset($this->bookings);
    }

    public function sendReply(SendBookingMessage $send): void
    {
        $send->handle($this->find($this->chatId), Party::Owner, $this->reply);
        $this->reply = '';
        unset($this->bookings);
    }

    /** Segunda a domingo da semana escolhida, com o número de marcações de cada dia. */
    #[Computed]
    public function week(): array
    {
        $start = $this->day->startOfWeek();
        $counts = $this->business->bookings()->occupying()
            ->when($this->staffFilter !== '', fn ($q) => $q->where('staff_member_id', (int) $this->staffFilter))
            ->whereBetween('starts_at', [$start, $start->endOfWeek()])
            ->get(['starts_at'])
            ->countBy(fn ($b) => $b->starts_at->toDateString());

        return collect(range(0, 6))->map(fn ($i) => [
            'day' => $d = $start->addDays($i),
            'count' => $counts[$d->toDateString()] ?? 0,
        ])->all();
    }

    #[Computed]
    public function stats(): array
    {
        $active = $this->bookings->filter(fn ($b) => $b->status->occupiesSlot());

        return [
            'count' => $active->count(),
            'expected' => $active->sum(fn ($b) => $b->amountDue()),
            'received' => $this->bookings->where('status', BookingStatus::Completed)->sum('amount_paid'),
        ];
    }

    /** Equipa (ativos primeiro), com o número de marcações do dia. */
    #[Computed]
    public function staff()
    {
        return $this->business->staffMembers()
            ->withCount(['bookings as day_count' => fn ($q) => $q->occupying()->whereDate('starts_at', $this->date)])
            ->orderByDesc('is_active')
            ->ordered()
            ->get();
    }

    #[Computed]
    public function hasTeam(): bool
    {
        return $this->staff->where('is_active', true)->count() > 1;
    }

    public function filterStaff(string $id): void
    {
        $this->staffFilter = $this->staff->contains('id', (int) $id) ? $id : '';
        $this->refreshLists();
    }

    // ── Trocar profissional ─────────────────────────────────────────

    #[Computed]
    public function changing(): ?Booking
    {
        return $this->changingId ? $this->find($this->changingId)->load(['items', 'staffMember']) : null;
    }

    /** Para cada profissional ativo: pode ficar com a marcação? Se não, porquê. */
    #[Computed]
    public function changeOptions(): array
    {
        $booking = $this->changing;

        if (! $booking) {
            return [];
        }

        $availability = new Availability($this->business);
        $serviceIds = $booking->serviceIds();

        return $this->business->staffMembers()->active()->ordered()->with('services:id')->get()
            ->map(function ($member) use ($booking, $availability, $serviceIds) {
                $reason = match (true) {
                    $member->id === $booking->staff_member_id => 'Atual',
                    count(array_diff($serviceIds, $member->services->pluck('id')->all())) > 0 => 'Não faz este serviço',
                    ! $availability->staffCanTake($member, $booking->starts_at, $booking->ends_at, $booking->occupied_until, $booking->id, $booking->occupied_from) => 'Ocupado ou fora do horário',
                    default => null,
                };

                return ['member' => $member, 'reason' => $reason];
            })->all();
    }

    public function openChangeStaff(int $id): void
    {
        $this->changingId = $this->find($id)->id;
        unset($this->changing, $this->changeOptions);
        $this->resetValidation();
        Flux::modal('change-staff')->show();
    }

    public function changeStaff(int $staffId, ManageBooking $manage): void
    {
        $member = $this->business->staffMembers()->findOrFail($staffId);

        try {
            $manage->changeStaff($this->find($this->changingId), $member);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError('staff', $e->errors()['staff'][0] ?? 'Não foi possível trocar.');
            unset($this->changeOptions);

            return;
        }

        Flux::modal('change-staff')->close();
        Flux::toast(variant: 'success', text: "Marcação passada para {$member->name}.");
        $this->changingId = null;
        $this->refreshLists();
    }

    #[Computed]
    public function allServices()
    {
        return $this->business->services()->orderByDesc('is_active')->orderBy('name')->get();
    }

    // ── Navegação ───────────────────────────────────────────────────

    public function goTo(string $date): void
    {
        $this->date = CarbonImmutable::parse($date)->toDateString();
        $this->refreshLists();
    }

    public function shift(int $days): void
    {
        $this->goTo($this->day->addDays($days)->toDateString());
    }

    // ── Ações sobre marcações ───────────────────────────────────────

    public function arrive(int $id, ManageBooking $manage): void
    {
        $manage->arrive($this->find($id));
        $this->refreshLists();
    }

    public function toggleFee(int $id, ManageBooking $manage): void
    {
        $booking = $this->find($id);
        $manage->setFeeWaived($booking, ! $booking->late_fee_waived);
        $this->refreshLists();
    }

    public function openPayment(int $id): void
    {
        $booking = $this->find($id);
        $this->payingId = $booking->id;
        $this->method = 'cash';
        $this->amount = (int) round($booking->leftToPay());
        $this->resetValidation();
        Flux::modal('payment')->show();
    }

    public function complete(ManageBooking $manage): void
    {
        $this->validate(['method' => ['required', 'in:cash,tpa,transfer'], 'amount' => ['required', 'numeric', 'min:0']], [], ['amount' => 'valor', 'method' => 'método']);

        $manage->complete($this->find($this->payingId), PaymentMethod::from($this->method), (float) $this->amount);
        Flux::modal('payment')->close();
        $this->payingId = null;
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
        Flux::modal('cancel')->show();
    }

    public function cancel(ManageBooking $manage): void
    {
        $manage->cancelByOwner($this->find($this->cancellingId));
        Flux::modal('cancel')->close();
        $this->cancellingId = null;
        $this->refreshLists();
    }

    // ── Marcação ao balcão ──────────────────────────────────────────

    public function openWalkIn(): void
    {
        $this->reset(['wiServices', 'wiName', 'wiPhone', 'wiEmail', 'wiNotes']);
        $this->wiStaff = $this->staffFilter;
        $this->wiDate = $this->date;
        $this->wiTime = $this->day->isToday()
            ? now()->addMinutes(15 - now()->minute % 15)->format('H:i')
            : '09:00';
        $this->resetValidation();
        Flux::modal('walk-in')->show();
    }

    public function createWalkIn(CreateWalkInBooking $action): void
    {
        $this->validate([
            'wiServices' => ['required', 'array', 'min:1'],
            'wiDate' => ['required', 'date'],
            'wiTime' => ['required', 'date_format:H:i'],
            'wiName' => ['required', 'string', 'max:80', new \App\Rules\CleanContent],
            'wiPhone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'],
            'wiEmail' => ['nullable', 'email'],
            'wiNotes' => ['nullable', 'string', 'max:500', new \App\Rules\CleanContent],
            'wiStaff' => ['nullable', 'integer'],
        ], [], [
            'wiServices' => 'serviços', 'wiDate' => 'data', 'wiTime' => 'hora',
            'wiName' => 'nome', 'wiPhone' => 'telefone', 'wiEmail' => 'email',
        ]);

        try {
            $action->handle($this->business, array_map('intval', $this->wiServices),
                CarbonImmutable::parse("{$this->wiDate} {$this->wiTime}"),
                ['name' => $this->wiName, 'phone' => $this->wiPhone, 'email' => $this->wiEmail, 'notes' => $this->wiNotes],
                $this->wiStaff !== '' ? (int) $this->wiStaff : null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Mostra o erro junto ao campo certo do formulário.
            foreach ($e->errors() as $key => $messages) {
                $this->addError(match ($key) { 'slot' => 'wiTime', 'staff' => 'wiStaff', default => 'wiServices' }, $messages[0]);
            }

            return;
        }

        Flux::modal('walk-in')->close();
        $this->goTo($this->wiDate);
    }

    // ── Auxiliares ──────────────────────────────────────────────────

    /** Só encontra marcações do próprio negócio. */
    private function find(?int $id): Booking
    {
        return $this->business->bookings()->with(['business', 'customer'])->findOrFail($id);
    }

    /** O painel «Sinais» mudou uma marcação (recebido, cancelada…). */
    #[On('deposit-changed')]
    public function depositChanged(): void
    {
        $this->refreshLists();
    }

    private function refreshLists(): void
    {
        unset($this->bookings, $this->week, $this->stats, $this->day, $this->staff);
    }
}; ?>

@php
    $manage = app(\App\Actions\ManageBooking::class);
    $statusStyles = [
        'confirmed' => 'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300',
        'completed' => 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300',
        'cancelled' => 'bg-zinc-100 text-zinc-400 line-through dark:bg-zinc-800',
        'no_show' => 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300',
    ];
@endphp

<div class="mx-auto w-full max-w-5xl">
    <x-page-header title="Marcações" :subtitle="ucfirst($this->day->translatedFormat('l, j \d\e F'))">
        <flux:button icon="arrow-down-tray" :href="route('export.bookings')" aria-label="Exportar para Excel" title="Exportar para Excel (últimos 12 meses)" />
        <flux:button variant="primary" icon="plus" wire:click="openWalkIn">
            <span class="hidden sm:inline">Marcação ao balcão</span>
            <span class="sm:hidden">Nova</span>
        </flux:button>
    </x-page-header>

    <livewire:deposits.pending />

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

    {{-- Filtro por profissional --}}
    @if ($this->hasTeam)
        <div class="-mx-4 mb-6 flex snap-x gap-2 overflow-x-auto px-4 py-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0 animate-fade-up" role="radiogroup" aria-label="Profissional">
            <button type="button" wire:click="filterStaff('')" role="radio" aria-checked="{{ $staffFilter === '' ? 'true' : 'false' }}"
                @class([
                    'shrink-0 snap-start rounded-full border px-4 py-1.5 text-sm font-semibold transition duration-200',
                    'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' => $staffFilter === '',
                    'border-zinc-200 bg-white hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900' => $staffFilter !== '',
                ])>Todos</button>
            @foreach ($this->staff as $member)
                @continue(! $member->is_active && ! $member->day_count)
                @php $isOn = $staffFilter === (string) $member->id; @endphp
                <button type="button" wire:key="sf-{{ $member->id }}" wire:click="filterStaff('{{ $member->id }}')" role="radio" aria-checked="{{ $isOn ? 'true' : 'false' }}"
                    @class([
                        'flex shrink-0 snap-start items-center gap-2 rounded-full border py-1 pl-1 pr-3 text-sm font-semibold transition duration-200',
                        'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' => $isOn,
                        'border-zinc-200 bg-white hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900' => ! $isOn,
                    ])>
                    <span class="flex size-6 items-center justify-center rounded-full text-[10px] font-bold text-white {{ $member->colorClasses() }}">{{ $member->initials() }}</span>
                    {{ $member->firstName() }}
                    <span @class(['tabular-nums text-xs', 'opacity-70' => $isOn, 'text-zinc-400' => ! $isOn])>{{ $member->day_count }}</span>
                </button>
            @endforeach
        </div>
    @endif

    {{-- Números do dia --}}
    <div class="mb-6 grid grid-cols-3 gap-3 text-center sm:text-left">
        @foreach ([
            ['Marcações', $this->stats['count']],
            ['Previsto', format_kz($this->stats['expected'])],
            ['Recebido', format_kz($this->stats['received'])],
        ] as [$label, $value])
            <div class="card px-3 py-3 sm:px-5 sm:py-4">
                <div class="text-xs font-medium text-zinc-500 sm:text-sm">{{ $label }}</div>
                <div class="mt-1 truncate text-lg font-extrabold tracking-tight sm:text-2xl">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    <flux:error name="booking" class="mb-4" />

    {{-- Lista do dia --}}
    <div wire:loading.class="opacity-60" wire:target="goTo,shift" class="space-y-3 transition-opacity">
        @forelse ($this->bookings as $booking)
            @php
                $status = $booking->status;
                $suggestNoShow = $manage->canMarkNoShow($booking);
                $phone = $booking->customer->phone;
                $wa = whatsapp_number($phone);
            @endphp

            <article wire:key="bk-{{ $booking->id }}" @class([
                'card flex flex-col gap-4 p-4 animate-fade-up sm:flex-row sm:p-5',
                'opacity-60' => in_array($status, [BookingStatus::Cancelled, BookingStatus::NoShow]),
                '!border-highlight-400/60' => $suggestNoShow,
            ])>
                {{-- Hora --}}
                <div class="flex shrink-0 items-center gap-3 sm:w-20 sm:flex-col sm:items-start sm:gap-0">
                    <div class="text-xl font-extrabold tabular-nums tracking-tight">{{ $booking->starts_at->format('H:i') }}</div>
                    <div class="text-sm tabular-nums text-zinc-500">até {{ $booking->ends_at->format('H:i') }}</div>
                </div>

                {{-- Detalhes --}}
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

                    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm text-zinc-500">
                        <a href="tel:{{ $phone }}" class="inline-flex items-center gap-1 hover:text-brand-600"><flux:icon.phone variant="micro" /> {{ $phone }}</a>
                        <a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 hover:text-brand-600"><flux:icon.chat-bubble-left-right variant="micro" /> WhatsApp</a>
                        <span>{{ $booking->code }}</span>
                    </div>

                    @if ($this->hasTeam && $booking->staffMember)
                        <div class="mt-2 inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $booking->staffMember->colorClasses('soft') }}">
                            <span class="size-1.5 rounded-full {{ $booking->staffMember->colorClasses() }}"></span>
                            {{ $booking->staffMember->name }}
                            @if ($booking->staff_requested) <span class="font-normal opacity-70">· escolhido pelo cliente</span> @endif
                        </div>
                    @endif

                    <div class="mt-2 text-sm">
                        {{ $booking->items->pluck('name')->join(' + ') }}
                        <span class="font-semibold">· {{ format_kz($booking->total_price) }}</span>
                        @if ($booking->travel_fee > 0) <span class="text-zinc-500">(inclui deslocação {{ format_kz($booking->travel_fee) }})</span> @endif
                    </div>

                    @if ($booking->isAtHome())
                        <div class="mt-2 flex items-start gap-2 rounded-lg bg-brand-50 px-3 py-2 text-sm text-brand-900 dark:bg-brand-950/40 dark:text-brand-100">
                            <flux:icon.home variant="micro" class="mt-0.5 shrink-0" />
                            <span>
                                <strong>Ao domicílio:</strong>
                                <a href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode($booking->homeAddressLine().', Luanda') }}" target="_blank" rel="noopener" class="underline">{{ $booking->homeAddressLine() }}</a>
                                @if ($booking->home_landmark) · {{ $booking->home_landmark }} @endif
                                <span class="block text-xs opacity-75">Sair às {{ $booking->occupied_from->format('H:i') }} · regresso por volta das {{ $booking->occupied_until->format('H:i') }}</span>
                            </span>
                        </div>
                    @endif

                    <x-promo-note :booking="$booking" class="mt-2" />
                    @if ($booking->notes)
                        <div class="mt-2 rounded-lg bg-zinc-50 px-3 py-2 text-sm text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">“{{ $booking->notes }}”</div>
                    @endif

                    {{-- Chegada, atraso e multa --}}
                    @if ($booking->arrived_at && $status === BookingStatus::Confirmed)
                        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm animate-fade-in">
                            <span class="inline-flex items-center gap-1 font-medium text-brand-700 dark:text-brand-300">
                                <flux:icon.check-circle variant="mini" /> Chegou às {{ $booking->arrived_at->format('H:i') }}
                                @if ($booking->late_minutes) ({{ $booking->late_minutes }} min de atraso) @endif
                            </span>
                            @if ((float) $booking->late_fee > 0)
                                <span @class(['rounded-lg px-2 py-0.5 font-semibold', 'bg-highlight-400/15 text-highlight-600' => ! $booking->late_fee_waived, 'bg-zinc-100 text-zinc-400 line-through dark:bg-zinc-800' => $booking->late_fee_waived])>
                                    Multa {{ format_kz($booking->late_fee) }}
                                </span>
                                <flux:button size="xs" variant="ghost" wire:click="toggleFee({{ $booking->id }})">
                                    {{ $booking->late_fee_waived ? 'Aplicar multa' : 'Perdoar' }}
                                </flux:button>
                            @endif
                        </div>
                    @endif

                    @if ($status === BookingStatus::Completed)
                        <div class="mt-2 text-sm text-zinc-500">
                            Pago {{ format_kz($booking->amount_paid) }} · {{ $booking->payment_method?->label() }}
                            @if ($booking->late_minutes) · {{ $booking->late_minutes }} min de atraso @endif
                        </div>
                    @endif

                    @if ($suggestNoShow)
                        <div class="mt-3 flex items-center gap-2 text-sm font-medium text-highlight-600">
                            <flux:icon.exclamation-triangle variant="mini" /> Passou a tolerância e o cliente ainda não chegou.
                        </div>
                    @endif

                    @php $lateNotice = $booking->messages->whereNotNull('late_minutes')->last(); @endphp
                    @if ($lateNotice && $status === BookingStatus::Confirmed && ! $booking->arrived_at)
                        <div class="mt-3 flex items-center gap-2 text-sm font-medium text-highlight-600">
                            <flux:icon.clock variant="mini" /> Avisou às {{ $lateNotice->created_at->format('H:i') }} que vai atrasar ~{{ $lateNotice->late_minutes }} min.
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

                {{-- Ações --}}
                @if ($status === BookingStatus::Confirmed)
                    <div class="flex shrink-0 items-start gap-2 sm:flex-col sm:items-end">
                        @if (! $booking->arrived_at)
                            <flux:button size="sm" variant="primary" icon="check" wire:click="arrive({{ $booking->id }})">Chegou</flux:button>
                        @else
                            <flux:button size="sm" variant="primary" icon="banknotes" wire:click="openPayment({{ $booking->id }})">Concluir</flux:button>
                        @endif

                        <flux:dropdown align="end">
                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Mais ações" />
                            <flux:menu>
                                @if (! $booking->arrived_at)
                                    <flux:menu.item icon="banknotes" wire:click="openPayment({{ $booking->id }})">Concluir e registar pagamento</flux:menu.item>
                                @endif
                                @if ($this->hasTeam)
                                    <flux:menu.item icon="arrows-right-left" wire:click="openChangeStaff({{ $booking->id }})">Trocar profissional</flux:menu.item>
                                @endif
                                <flux:menu.item icon="user-minus" wire:click="noShow({{ $booking->id }})" :disabled="! $suggestNoShow">
                                    Não compareceu
                                </flux:menu.item>
                                <flux:menu.separator />
                                <flux:menu.item icon="x-mark" variant="danger" wire:click="confirmCancel({{ $booking->id }})">Cancelar marcação</flux:menu.item>
                            </flux:menu>
                        </flux:dropdown>
                    </div>
                @endif
            </article>
        @empty
            <div class="card flex flex-col items-center px-6 py-14 text-center animate-fade-up">
                <div class="mb-3 flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                    <flux:icon.calendar-days />
                </div>
                <p class="font-semibold">Sem marcações neste dia</p>
                <p class="mt-1 text-sm text-zinc-500">Partilhe o seu link ou registe uma marcação ao balcão.</p>
            </div>
        @endforelse
    </div>

    {{-- Modal: concluir e pagamento --}}
    <flux:modal name="payment" class="w-full max-w-md">
        @php $paying = $payingId ? $this->bookings->firstWhere('id', $payingId) : null; @endphp
        <form wire:submit="complete" class="space-y-5">
            <div>
                <flux:heading size="lg">Concluir atendimento</flux:heading>
                @if ($paying)
                    <flux:text class="mt-1">{{ $paying->customer->name }} · {{ $paying->items->pluck('name')->join(' + ') }}</flux:text>
                @endif
            </div>

            @if ($paying)
                <div class="space-y-1.5 rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/60">
                    <div class="flex justify-between"><span>Serviços</span><span>{{ format_kz($paying->total_price) }}</span></div>
                    @if ((float) $paying->late_fee > 0)
                        <div @class(['flex justify-between', 'text-zinc-400 line-through' => $paying->late_fee_waived, 'text-highlight-600' => ! $paying->late_fee_waived])>
                            <span>Multa por atraso{{ $paying->late_fee_waived ? ' (perdoada)' : '' }}</span><span>{{ format_kz($paying->late_fee) }}</span>
                        </div>
                    @endif
                    @if ($paying->depositPaid() > 0)
                        <div class="flex justify-between text-brand-700 dark:text-brand-300"><span>Sinal já pago</span><span>− {{ format_kz($paying->depositPaid()) }}</span></div>
                    @endif
                    <div class="flex justify-between border-t border-zinc-200 pt-1.5 font-bold dark:border-zinc-700"><span>A pagar</span><span>{{ format_kz($paying->leftToPay()) }}</span></div>
                </div>
            @endif

            <flux:radio.group wire:model="method" label="Método de pagamento" variant="segmented">
                @foreach (PaymentMethod::cases() as $m)
                    <flux:radio :value="$m->value" :label="$m->label()" />
                @endforeach
            </flux:radio.group>

            <flux:input wire:model="amount" type="number" min="0" step="50" label="Valor recebido (Kz)" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check">Registar pagamento</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal: mensagens --}}
    <flux:modal name="chat" class="w-full max-w-md">
        @php $chat = $chatId ? $this->bookings->firstWhere('id', $chatId) : null; @endphp
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Mensagens</flux:heading>
                @if ($chat)
                    <flux:text class="mt-1">{{ $chat->customer->name }} · {{ $chat->starts_at->format('d/m H:i') }}</flux:text>
                @endif
            </div>

            <div class="max-h-72 space-y-2 overflow-y-auto">
                @forelse ($chat?->messages ?? [] as $msg)
                    <div wire:key="cm-{{ $msg->id }}" @class([
                        'max-w-[85%] rounded-2xl px-3.5 py-2 text-sm',
                        'ml-auto rounded-br-md bg-brand-600 text-white' => $msg->sender === Party::Owner,
                        'rounded-bl-md bg-zinc-100 dark:bg-zinc-800' => $msg->sender === Party::Customer,
                    ])>
                        @if ($msg->audio_path)
                            <audio controls preload="none" src="{{ $msg->audioUrl() }}" class="h-9 max-w-full"></audio>
                        @else
                            <p>{{ $msg->body }}</p>
                        @endif
                        <p @class(['mt-0.5 text-[11px]', 'text-white/70' => $msg->sender === Party::Owner, 'text-zinc-500' => $msg->sender === Party::Customer])>{{ $msg->created_at->format('d/m H:i') }}</p>
                    </div>
                @empty
                    <p class="py-6 text-center text-sm text-zinc-500">Ainda não há mensagens.</p>
                @endforelse
            </div>

            @if ($chat && $chat->status === BookingStatus::Confirmed)
                <form wire:submit="sendReply" class="flex gap-2">
                    <div class="flex-1"><flux:input wire:model="reply" placeholder="Ex.: Vou atrasar 20 min, desculpe" maxlength="500" /></div>
                    <x-voice-recorder method="sendOwnerVoice" />
                    <flux:button type="submit" variant="primary" icon="paper-airplane" aria-label="Enviar" />
                </form>
                <flux:error name="message" />
                <flux:text class="text-xs">O cliente recebe a mensagem por email.</flux:text>
            @endif
        </div>
    </flux:modal>

    {{-- Modal: trocar profissional --}}
    <flux:modal name="change-staff" class="w-full max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Trocar profissional</flux:heading>
                @if ($this->changing)
                    <flux:text class="mt-1">
                        {{ $this->changing->customer->name }} · {{ $this->changing->starts_at->format('d/m H:i') }}–{{ $this->changing->ends_at->format('H:i') }}
                        · {{ $this->changing->items->pluck('name')->join(' + ') }}
                    </flux:text>
                @endif
            </div>

            <div class="space-y-2">
                @foreach ($this->changeOptions as $option)
                    @php $member = $option['member']; $reason = $option['reason']; @endphp
                    <button type="button" wire:key="co-{{ $member->id }}" wire:click="changeStaff({{ $member->id }})" @disabled($reason)
                        @class([
                            'flex w-full items-center gap-3 rounded-xl border px-3 py-2.5 text-left transition',
                            'border-zinc-200 hover:border-brand-500 hover:bg-brand-50/50 dark:border-zinc-700 dark:hover:bg-brand-950/30' => ! $reason,
                            'cursor-not-allowed border-transparent bg-zinc-50 opacity-60 dark:bg-zinc-800/50' => $reason,
                        ])>
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white {{ $member->colorClasses() }}">{{ $member->initials() }}</span>
                        <span class="min-w-0 flex-1 font-semibold">{{ $member->name }}</span>
                        <span @class(['text-xs', 'text-brand-600 dark:text-brand-400 font-semibold' => ! $reason, 'text-zinc-500' => $reason])>{{ $reason ?? 'Livre' }}</span>
                    </button>
                @endforeach
            </div>

            <flux:error name="staff" />
            <flux:text class="text-xs">Se o cliente deixou email, recebe um aviso com o novo profissional.</flux:text>
        </div>
    </flux:modal>

    {{-- Modal: cancelar --}}
    <flux:modal name="cancel" class="w-full max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Cancelar marcação?</flux:heading>
                <flux:text class="mt-2">O cliente não é penalizado. Lembre-se de o avisar (por telefone ou WhatsApp) e de propor outro horário.</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Voltar</flux:button></flux:modal.close>
                <flux:button variant="danger" wire:click="cancel">Cancelar marcação</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Modal: marcação ao balcão --}}
    <flux:modal name="walk-in" class="w-full max-w-lg">
        <form wire:submit="createWalkIn" class="space-y-5">
            <div>
                <flux:heading size="lg">Marcação ao balcão</flux:heading>
                <flux:text class="mt-1">Para clientes que aparecem ou ligam. Pode marcar fora do horário, mas nunca por cima de outra marcação do mesmo profissional.</flux:text>
            </div>

            <flux:checkbox.group wire:model="wiServices" label="Serviços">
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($this->allServices as $service)
                        <flux:checkbox :value="$service->id" :label="$service->name" :description="format_duration($service->duration_minutes).' · '.format_kz($service->price)" />
                    @endforeach
                </div>
            </flux:checkbox.group>

            @if ($this->hasTeam)
                <flux:select wire:model="wiStaff" label="Profissional">
                    <flux:select.option value="">Automático (quem estiver livre)</flux:select.option>
                    @foreach ($this->staff->where('is_active', true) as $member)
                        <flux:select.option :value="$member->id">{{ $member->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="wiStaff" />
            @endif

            <div class="grid grid-cols-2 gap-4">
                <flux:input type="date" wire:model="wiDate" label="Data" />
                <flux:input type="time" step="300" wire:model="wiTime" label="Hora" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="wiName" label="Nome" />
                <flux:input wire:model="wiPhone" type="tel" label="Telefone" placeholder="923 000 000" />
            </div>
            <flux:input wire:model="wiEmail" type="email" label="Email" placeholder="Opcional" />
            <flux:input wire:model="wiNotes" label="Observações" placeholder="Opcional" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Criar marcação</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
