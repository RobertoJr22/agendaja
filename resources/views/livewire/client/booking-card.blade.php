<?php

use App\Enums\BookingStatus;
use App\Livewire\Concerns\ManagesBookingAsCustomer;
use App\Models\Booking;
use Flux\Flux;
use Livewire\Volt\Component;

/**
 * Cartão de uma marcação na área do cliente. Fechado mostra o essencial;
 * aberto ("Gerir") permite remarcar, cancelar, mandar mensagens e reclamar ali mesmo.
 */
new class extends Component {
    use ManagesBookingAsCustomer;

    public Booking $booking;

    public bool $open = false;

    /** Marcação acabada de fazer: mostra o aviso de confirmação. */
    public bool $isNew = false;

    public function mount(Booking $booking, bool $open = false, bool $isNew = false): void
    {
        $this->booking = $booking->loadMissing(['business', 'customer', 'items', 'staffMember', 'complaint', 'review']);
        $this->open = $open;
        $this->isNew = $isNew;
        $this->authorizeCustomer();
    }

    /** Só a conta Cliente dona da marcação pode mexer nela. */
    protected function authorizeCustomer(): void
    {
        abort_unless($this->booking->user_id !== null && $this->booking->user_id === auth()->id(), 403);
    }

    protected function afterCustomerChange(): void
    {
        $this->isNew = false;
        $this->booking->refresh()->load(['business', 'customer', 'items', 'staffMember', 'complaint', 'review']);

        // Cancelada: sai das próximas e passa para o histórico.
        if ($this->booking->status !== BookingStatus::Confirmed) {
            Flux::toast(text: 'Marcação cancelada. O negócio foi avisado.', variant: 'success');
            $this->dispatch('booking-changed');
        }
    }

    public function toggle(): void
    {
        $this->open = ! $this->open;
        $this->rescheduling = false;
        $this->complaining = false;
    }
}; ?>

@php
    $business = $booking->business;
    $status = $booking->status;
    $isPast = $booking->ends_at->isPast();
    $badge = match ($status) {
        BookingStatus::Confirmed => $isPast ? ['Por concluir', 'zinc'] : ($booking->depositPending() ? [$booking->depositLabel(), 'amber'] : ['Confirmada', 'teal']),
        BookingStatus::Completed => ['Concluída', 'zinc'],
        BookingStatus::Cancelled => ['Cancelada', 'red'],
        BookingStatus::NoShow => ['Faltou', 'amber'],
    };
@endphp

<article @class(['card overflow-hidden transition', 'ring-2 ring-brand-500/40' => $open]) id="marcacao-{{ $booking->id }}">
    @if ($isNew && $status === BookingStatus::Confirmed && $booking->depositAwaiting())
        <div class="flex items-center gap-2 bg-highlight-500 px-5 py-2.5 text-sm font-semibold text-white">
            <flux:icon.banknotes variant="mini" class="animate-pop" /> Falta só o sinal: pague e envie o comprovativo, aqui em baixo.
        </div>
    @elseif ($isNew && $status === BookingStatus::Confirmed)
        <div class="flex items-center gap-2 bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white">
            <flux:icon.check-circle variant="mini" class="animate-pop" /> Marcação confirmada! Enviámos os detalhes para {{ $booking->customer->email }}.
        </div>
    @endif

    {{-- Resumo (sempre visível) --}}
    <button type="button" wire:click="toggle" aria-expanded="{{ $open ? 'true' : 'false' }}" class="flex w-full items-center gap-4 p-4 text-left sm:p-5">
        <div @class([
            'flex size-14 shrink-0 flex-col items-center justify-center rounded-xl',
            'bg-brand-600 text-white' => $status === BookingStatus::Confirmed && ! $isPast,
            'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' => $status !== BookingStatus::Confirmed || $isPast,
        ])>
            <span class="text-[11px] font-semibold uppercase leading-none">{{ $booking->starts_at->translatedFormat('M') }}</span>
            <span class="text-2xl font-extrabold leading-none">{{ $booking->starts_at->format('j') }}</span>
        </div>
        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2">
                <span class="truncate font-bold">{{ $business->name }}</span>
                <flux:badge size="sm" :color="$badge[1]" class="shrink-0">{{ $badge[0] }}</flux:badge>
            </div>
            <div class="truncate text-sm text-zinc-600 dark:text-zinc-400">
                <span class="first-letter:uppercase">{{ $booking->starts_at->translatedFormat('D') }}</span>, {{ $booking->starts_at->format('H:i') }} · {{ $booking->summary() }}
            </div>
            @if ($booking->staffMember)
                <div class="mt-0.5 flex items-center gap-1.5 text-xs text-zinc-500">
                    <span class="size-2 rounded-full {{ $booking->staffMember->colorClasses() }}"></span>
                    {{ $status === BookingStatus::Completed ? 'Atendido por' : 'Com' }} {{ $booking->staffMember->name }}
                </div>
            @endif
        </div>
        <span class="hidden text-sm font-semibold text-brand-700 sm:inline dark:text-brand-300">{{ $open ? 'Fechar' : 'Gerir' }}</span>
        <flux:icon.chevron-down variant="mini" @class(['shrink-0 text-zinc-400 transition-transform duration-200', 'rotate-180' => $open]) />
    </button>

    {{-- Gestão (estica ao abrir) --}}
    @if ($open)
        <div class="border-t border-zinc-100 px-4 pb-5 pt-4 animate-fade-in sm:px-5 dark:border-zinc-800">
            @if ($justRescheduled)
                <div class="mb-4 flex items-center gap-2 rounded-xl bg-brand-50 p-3 text-sm font-medium text-brand-800 dark:bg-brand-950/60 dark:text-brand-200">
                    <flux:icon.check-circle variant="mini" /> Remarcada para {{ $booking->starts_at->translatedFormat('l, j \d\e F') }} às {{ $booking->starts_at->format('H:i') }}. O negócio foi avisado.
                </div>
            @endif

            <div class="grid gap-4 text-sm sm:grid-cols-2">
                <div class="space-y-1">
                    <div class="font-semibold first-letter:uppercase">{{ $booking->starts_at->translatedFormat('l, j \d\e F') }}</div>
                    <div class="text-zinc-600 dark:text-zinc-400">{{ $booking->timeLine() }} · Código <span class="font-mono">{{ $booking->code }}</span></div>
                </div>
                <div class="space-y-1">
                    @if ($booking->isAtHome())
                        <div class="flex gap-1.5 text-zinc-600 dark:text-zinc-400"><flux:icon.home variant="micro" class="mt-0.5 shrink-0" /> Ao domicílio: {{ $booking->homeAddressLine() }}</div>
                    @elseif ($business->address || $business->locationLine())
                        <a href="{{ $business->googleMapsUrl() }}" target="_blank" rel="noopener" class="flex gap-1.5 text-zinc-600 hover:text-brand-600 dark:text-zinc-400"><flux:icon.map-pin variant="micro" class="mt-0.5 shrink-0" /> {{ collect([$business->address, $business->locationLine()])->filter()->implode(' · ') }}</a>
                    @endif
                    @if ($business->phone)
                        <a href="tel:{{ preg_replace('/\s+/', '', $business->phone) }}" class="flex gap-1.5 text-zinc-600 hover:text-brand-600 dark:text-zinc-400"><flux:icon.phone variant="micro" class="mt-0.5 shrink-0" /> {{ $business->phone }}</a>
                    @endif
                </div>
            </div>

            @if ($booking->isStay())
                @include('livewire.booking.partials.stay-box')
            @elseif ($booking->isReservation())
                @include('livewire.booking.partials.reservation-box')
            @else
            <div class="mt-4 rounded-xl bg-zinc-50 p-3 text-sm dark:bg-zinc-800/50">
                @foreach ($booking->items as $item)
                    <div class="flex justify-between gap-3"><span>{{ $item->name }}</span><span>{{ format_kz($item->price) }}</span></div>
                @endforeach
                @if ($booking->travel_fee > 0)
                    <div class="flex justify-between gap-3"><span>Deslocação</span><span>{{ format_kz($booking->travel_fee) }}</span></div>
                @endif
                <div class="mt-2 flex justify-between border-t border-zinc-200 pt-2 font-bold dark:border-zinc-700">
                    <span>Total <span class="text-xs font-normal text-zinc-500">(pago no local)</span></span><span>{{ format_kz($booking->total_price) }}</span>
                </div>
            </div>
            <x-promo-note :booking="$booking" class="mt-2" />
            @endif

            @include('livewire.booking.partials.customer-deposit', ['embedded' => true])
            @include('livewire.booking.partials.customer-messages', ['embedded' => true])
            @include('livewire.booking.partials.customer-review', ['embedded' => true])
            @include('livewire.booking.partials.customer-complaint', ['embedded' => true])
            @include('livewire.booking.partials.customer-reschedule', ['embedded' => true])

            @if ($status === BookingStatus::Confirmed && ! $isPast)
                <div class="mt-4 flex justify-center">
                    @include('livewire.booking.partials.add-to-calendar')
                </div>
                @include('livewire.booking.partials.customer-actions', ['embedded' => true])
            @else
                <div class="mt-5 flex justify-center">
                    <flux:button size="sm" icon="arrow-path" :href="route('booking.public', $business).'?servicos='.collect($booking->serviceIds())->join(',')">Marcar de novo</flux:button>
                </div>
            @endif
        </div>
    @endif
</article>
