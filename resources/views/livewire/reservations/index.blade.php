<?php

use App\Actions\CreateWalkInReservation;
use App\Actions\ManageBooking;
use App\Actions\SendBookingMessage;
use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Models\Booking;
use App\Services\TableAvailability;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Agenda do modelo Mesa/lugar (docs/PLANO-NEGOCIOS.md, Fase B): as reservas do dia,
 * com o grupo, a zona e a mesa. Chegou, terminou, não compareceu, mudar de mesa,
 * cancelar e reservas ao balcão.
 */
new #[Title('Reservas')] class extends Component {
    #[Url(as: 'dia')]
    public string $date = '';

    // Mudar de mesa
    public ?int $movingId = null;

    // Cancelar
    public ?int $cancellingId = null;

    // Mensagens
    public ?int $chatId = null;
    public string $reply = '';

    // Reserva ao balcão
    public int|string $wiParty = 2;
    public string $wiDate = '';
    public string $wiTime = '';
    public string $wiName = '';
    public string $wiPhone = '';
    public string $wiEmail = '';
    public string $wiNotes = '';
    public string $wiSpot = '';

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
            ->whereNotNull('party_size')
            ->with(['customer', 'messages', 'business', 'spot', 'zone', 'promotion'])
            ->withCount(['messages as unread_count' => fn ($q) => $q->where('sender', Party::Customer)->whereNull('read_at')])
            ->whereDate('starts_at', $this->date)
            ->orderBy('starts_at')
            ->get();
    }

    /** Segunda a domingo da semana escolhida, com o número de reservas de cada dia. */
    #[Computed]
    public function week(): array
    {
        $start = $this->day->startOfWeek();
        $counts = $this->business->bookings()->occupying()->whereNotNull('party_size')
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
            'people' => $active->sum('party_size'),
            'noShows' => $this->bookings->where('status', BookingStatus::NoShow)->count(),
        ];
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

    public function finish(int $id, ManageBooking $manage): void
    {
        $manage->finishReservation($this->find($id));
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
        Flux::modal('cancel-reservation')->show();
    }

    public function cancel(ManageBooking $manage): void
    {
        $manage->cancelByOwner($this->find($this->cancellingId));
        $this->cancellingId = null;
        Flux::modal('cancel-reservation')->close();
        $this->refreshLists();
    }

    // ── Mudar de mesa ───────────────────────────────────────────────

    #[Computed]
    public function moving(): ?Booking
    {
        return $this->movingId ? $this->bookings->firstWhere('id', $this->movingId) : null;
    }

    /** Mesas livres durante a reserva (as que servem ao grupo primeiro). */
    #[Computed]
    public function moveOptions()
    {
        $booking = $this->moving;

        return $booking
            ? (new TableAvailability($this->business))->freeSpotsAt($booking->starts_at, $booking->party_size, $booking->id, $booking->occupied_until)
                ->reject(fn ($spot) => $spot->id === $booking->spot_id)->values()
            : collect();
    }

    public function openMove(int $id): void
    {
        $this->movingId = $this->find($id)->id;
        unset($this->moving, $this->moveOptions);
        $this->resetValidation();
        Flux::modal('move-spot')->show();
    }

    public function moveTo(int $spotId, ManageBooking $manage): void
    {
        $spot = $this->business->spots()->findOrFail($spotId);
        $manage->changeSpot($this->find($this->movingId), $spot);

        $this->movingId = null;
        Flux::modal('move-spot')->close();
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

    #[Computed]
    public function wiSpots()
    {
        if (! $this->wiDate || ! $this->wiTime || ! strtotime("{$this->wiDate} {$this->wiTime}")) {
            return collect();
        }

        return (new TableAvailability($this->business))->freeSpotsAt(CarbonImmutable::parse("{$this->wiDate} {$this->wiTime}"), max(1, (int) $this->wiParty));
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['wiDate', 'wiTime', 'wiParty'], true)) {
            unset($this->wiSpots);

            if ($this->wiSpot !== '' && ! $this->wiSpots->contains('id', (int) $this->wiSpot)) {
                $this->wiSpot = '';
            }
        }
    }

    public function openWalkIn(): void
    {
        $this->reset(['wiParty', 'wiName', 'wiPhone', 'wiEmail', 'wiNotes', 'wiSpot']);
        $this->resetValidation();

        // Hoje: a próxima meia hora. Noutro dia: 20:00.
        $next = now()->addMinutes(30 - now()->minute % 30)->second(0);
        $this->wiDate = $this->day->isToday() ? $next->toDateString() : $this->date;
        $this->wiTime = $this->day->isToday() ? $next->format('H:i') : '20:00';
        unset($this->wiSpots);

        Flux::modal('walk-in')->show();
    }

    public function createWalkIn(CreateWalkInReservation $action): void
    {
        $data = $this->validate([
            'wiParty' => ['required', 'integer', 'min:1', 'max:500'],
            'wiDate' => ['required', 'date'],
            'wiTime' => ['required', 'date_format:H:i'],
            'wiName' => ['required', 'string', 'max:80', new \App\Rules\CleanContent],
            'wiPhone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'],
            'wiEmail' => ['nullable', 'email', 'max:120'],
            'wiNotes' => ['nullable', 'string', 'max:500', new \App\Rules\CleanContent],
            'wiSpot' => ['nullable'],
        ], [], [
            'wiParty' => 'pessoas', 'wiDate' => 'dia', 'wiTime' => 'hora', 'wiName' => 'nome',
            'wiPhone' => 'telefone', 'wiEmail' => 'email', 'wiNotes' => 'observações',
        ]);

        $action->handle(
            $this->business,
            (int) $data['wiParty'],
            CarbonImmutable::parse("{$data['wiDate']} {$data['wiTime']}"),
            ['name' => $data['wiName'], 'phone' => $data['wiPhone'], 'email' => $data['wiEmail'] ?: null, 'notes' => $data['wiNotes']],
            $data['wiSpot'] !== '' && $data['wiSpot'] !== null ? (int) $data['wiSpot'] : null,
        );

        Flux::modal('walk-in')->close();
        $this->goTo($this->wiDate);
    }

    // ── Auxiliares ──────────────────────────────────────────────────

    /** Só encontra reservas do próprio negócio. */
    private function find(?int $id): Booking
    {
        return $this->business->bookings()->whereNotNull('party_size')->with(['business', 'customer'])->findOrFail($id);
    }

    /** O painel «Sinais» mudou uma marcação (recebido, cancelada…). */
    #[On('deposit-changed')]
    public function depositChanged(): void
    {
        $this->refreshLists();
    }

    private function refreshLists(): void
    {
        unset($this->bookings, $this->week, $this->stats, $this->day, $this->moving, $this->moveOptions);
    }
}; ?>

@php
    $manage = app(\App\Actions\ManageBooking::class);
    $word = $this->business->spotWord();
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
            <flux:callout.text>As reservas online estão desligadas. Pode continuar a registar reservas ao balcão. <a href="{{ route('spots.index') }}" wire:navigate class="font-semibold underline">Ligar em {{ ucfirst($this->business->spotWord(plural: true)) }}</a></flux:callout.text>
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
            ['Reservas', $this->stats['count']],
            ['Pessoas', $this->stats['people']],
            ['Faltas', $this->stats['noShows']],
        ] as [$label, $value])
            <div class="card px-3 py-3 sm:px-5 sm:py-4">
                <div class="text-xs font-medium text-zinc-500 sm:text-sm">{{ $label }}</div>
                <div class="mt-1 truncate text-lg font-extrabold tracking-tight sm:text-2xl">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    <flux:error name="booking" class="mb-4" />
    <flux:error name="spot" class="mb-4" />

    {{-- Lista do dia --}}
    <div wire:loading.class="opacity-60" wire:target="goTo,shift" class="space-y-3 transition-opacity">
        @forelse ($this->bookings as $booking)
            @php
                $status = $booking->status;
                $suggestNoShow = $manage->canMarkNoShow($booking);
                $phone = $booking->customer->phone;
                $wa = whatsapp_number($phone);
            @endphp

            <article wire:key="rs-{{ $booking->id }}" @class([
                'card flex flex-col gap-4 p-4 animate-fade-up sm:flex-row sm:p-5',
                'opacity-60' => in_array($status, [BookingStatus::Cancelled, BookingStatus::NoShow]),
                '!border-highlight-400/60' => $suggestNoShow,
            ])>
                {{-- Hora --}}
                <div class="flex shrink-0 items-center gap-3 sm:w-20 sm:flex-col sm:items-start sm:gap-0">
                    <div class="text-xl font-extrabold tabular-nums tracking-tight">{{ $booking->starts_at->format('H:i') }}</div>
                    <div class="text-sm tabular-nums text-zinc-500">até {{ $booking->occupied_until->format('H:i') }}</div>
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

                    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-2.5 py-0.5 font-semibold text-brand-800 dark:bg-brand-950/60 dark:text-brand-200">
                            <flux:icon.user-group variant="micro" /> {{ $booking->party_size }} {{ $booking->party_size === 1 ? 'pessoa' : 'pessoas' }}
                        </span>
                        <span class="font-semibold">{{ $booking->spot?->name ?? ucfirst($word).' apagada' }}</span>
                        @if ($booking->zone)
                            <span class="text-zinc-500">· {{ $booking->zone->name }}@if ($booking->zone_requested) (escolhida pelo cliente)@endif</span>
                        @endif
                    </div>

                    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm text-zinc-500">
                        <a href="tel:{{ $phone }}" class="inline-flex items-center gap-1 hover:text-brand-600"><flux:icon.phone variant="micro" /> {{ $phone }}</a>
                        <a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 hover:text-brand-600"><flux:icon.chat-bubble-left-right variant="micro" /> WhatsApp</a>
                        <span>{{ $booking->code }}</span>
                    </div>

                    <x-promo-note :booking="$booking" class="mt-2" />
                    @if ($booking->notes)
                        <div class="mt-2 rounded-lg bg-zinc-50 px-3 py-2 text-sm text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">“{{ $booking->notes }}”</div>
                    @endif

                    @if ($booking->arrived_at && $status === BookingStatus::Confirmed)
                        <div class="mt-3 inline-flex items-center gap-1 text-sm font-medium text-brand-700 animate-fade-in dark:text-brand-300">
                            <flux:icon.check-circle variant="mini" /> Chegou às {{ $booking->arrived_at->format('H:i') }}
                            @if ($booking->late_minutes) ({{ $booking->late_minutes }} min de atraso) @endif
                        </div>
                    @endif

                    @if ($suggestNoShow)
                        <div class="mt-3 flex items-center gap-2 text-sm font-medium text-highlight-600">
                            <flux:icon.exclamation-triangle variant="mini" /> Passou a tolerância e o grupo ainda não chegou.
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
                            <flux:button size="sm" variant="primary" icon="arrow-right-start-on-rectangle" wire:click="finish({{ $booking->id }})">Já saiu</flux:button>
                        @endif

                        <flux:dropdown align="end">
                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Mais ações" />
                            <flux:menu>
                                <flux:menu.item icon="arrows-right-left" wire:click="openMove({{ $booking->id }})">Mudar de {{ $word }}</flux:menu.item>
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
                    <flux:icon.user-group />
                </div>
                <p class="font-semibold">Sem reservas neste dia</p>
                <p class="mt-1 text-sm text-zinc-500">Partilhe o seu link ou registe uma reserva ao balcão.</p>
            </div>
        @endforelse
    </div>

    {{-- Modal: reserva ao balcão --}}
    <flux:modal name="walk-in" class="w-full max-w-lg">
        <form wire:submit="createWalkIn" class="space-y-5">
            <div>
                <flux:heading size="lg">Reserva ao balcão</flux:heading>
                <flux:text class="mt-1">Para quem ligou, escreveu ou chegou sem reserva. Pode reservar fora das regras online.</flux:text>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <flux:input wire:model.live.debounce.400ms="wiParty" type="number" min="1" label="Pessoas" required />
                <flux:input wire:model.live="wiDate" type="date" label="Dia" required />
                <flux:input wire:model.live="wiTime" type="time" step="900" label="Hora" required />
            </div>

            <flux:select wire:model="wiSpot" :label="ucfirst($word)">
                <flux:select.option value="">A mais pequena livre onde cabem</flux:select.option>
                @foreach ($this->wiSpots as $spot)
                    <flux:select.option :value="$spot->id">{{ $spot->name }} · {{ $spot->zone?->name }} · {{ $spot->seatsLabel() }}{{ $spot->fits((int) $wiParty) ? '' : ' (não é do tamanho)' }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="wiSpot" />
            @if ($wiDate && $wiTime && $this->wiSpots->isEmpty())
                <flux:text class="-mt-3 text-sm text-highlight-600">Não há {{ $this->business->spotWord(plural: true) }} livres a essa hora.</flux:text>
            @endif

            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input wire:model="wiName" label="Nome" required />
                <flux:input wire:model="wiPhone" label="Telefone" type="tel" placeholder="923 000 000" required />
            </div>
            <flux:input wire:model="wiEmail" label="Email (opcional)" type="email" description:trailing="Se indicar, o cliente recebe a confirmação." />
            <flux:textarea wire:model="wiNotes" label="Observações" rows="2" placeholder="Ex.: Aniversário, cadeira de bebé" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Reservar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal: mudar de mesa --}}
    <flux:modal name="move-spot" class="w-full max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Mudar de {{ $word }}</flux:heading>
                @if ($this->moving)
                    <flux:text class="mt-1">{{ $this->moving->customer->name }} · {{ $this->moving->party_size }} pessoas · {{ $this->moving->starts_at->format('H:i') }}–{{ $this->moving->occupied_until->format('H:i') }}</flux:text>
                @endif
            </div>
            <div class="space-y-2">
                @forelse ($this->moveOptions as $spot)
                    <button type="button" wire:key="mv-{{ $spot->id }}" wire:click="moveTo({{ $spot->id }})" class="flex w-full items-center justify-between gap-3 rounded-xl border border-zinc-200 p-3 text-left hover:border-brand-400 dark:border-zinc-700">
                        <span>
                            <span class="font-semibold">{{ $spot->name }}</span>
                            <span class="text-sm text-zinc-500">· {{ $spot->zone?->name }}</span>
                        </span>
                        <span @class(['text-sm', 'text-zinc-500' => $spot->fits($this->moving?->party_size ?? 1), 'text-highlight-600' => ! $spot->fits($this->moving?->party_size ?? 1)])>{{ $spot->seatsLabel() }}</span>
                    </button>
                @empty
                    <p class="py-4 text-center text-sm text-zinc-500">Não há outra {{ $word }} livre a essa hora.</p>
                @endforelse
            </div>
        </div>
    </flux:modal>

    {{-- Modal: cancelar --}}
    <flux:modal name="cancel-reservation" class="w-full max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Cancelar a reserva?</flux:heading>
                <flux:text class="mt-2">O cliente é avisado e não conta como falta.</flux:text>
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
                        <p>{{ $msg->body }}</p>
                        <p @class(['mt-0.5 text-[11px]', 'text-white/70' => $msg->sender === Party::Owner, 'text-zinc-500' => $msg->sender === Party::Customer])>{{ $msg->created_at->format('d/m H:i') }}</p>
                    </div>
                @empty
                    <p class="py-6 text-center text-sm text-zinc-500">Ainda não há mensagens.</p>
                @endforelse
            </div>

            @if ($chat && $chat->status === BookingStatus::Confirmed)
                <form wire:submit="sendReply" class="flex gap-2">
                    <div class="flex-1"><flux:input wire:model="reply" placeholder="Ex.: A sua mesa está pronta" maxlength="500" /></div>
                    <flux:button type="submit" variant="primary" icon="paper-airplane" aria-label="Enviar" />
                </form>
                <flux:error name="message" />
                <flux:text class="text-xs">O cliente recebe a mensagem por email.</flux:text>
            @endif
        </div>
    </flux:modal>
</div>
