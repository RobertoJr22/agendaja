<?php

use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Models\Booking;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.public')] class extends Component {
    public Booking $booking;

    /** Acabou de ser criada (mostra a animação de sucesso). */
    #[Url(as: 'nova')]
    public bool $isNew = false;

    public function mount(string $token): void
    {
        $this->booking = Booking::where('manage_token', $token)
            ->with(['business', 'customer', 'items'])
            ->firstOrFail();
    }

    public function rendering($view): void
    {
        $view->title('Marcação '.$this->booking->code);
    }

    /** O cliente pode cancelar até ao prazo definido pelo negócio (REGRAS.md §6). */
    public function canCancel(): bool
    {
        return $this->booking->status === BookingStatus::Confirmed
            && now()->lte($this->booking->starts_at->copy()->subMinutes($this->booking->business->cancel_deadline_minutes));
    }

    public function cancel(): void
    {
        if (! $this->canCancel()) {
            $this->addError('cancel', 'Já passou o prazo para cancelar online. Por favor contacte o negócio.');

            return;
        }

        $this->booking->update([
            'status' => BookingStatus::Cancelled,
            'cancelled_by' => Party::Customer,
            'cancelled_at' => now(),
        ]);

        $this->isNew = false;
    }
}; ?>

@php
    $business = $booking->business;
    $status = $booking->status;
    $statusStyle = match ($status) {
        BookingStatus::Confirmed => 'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300',
        BookingStatus::Completed => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
        default => 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300',
    };
@endphp

<div class="mx-auto w-full max-w-lg px-4 pb-12 pt-8 sm:pt-14">
    @if ($isNew && $status === BookingStatus::Confirmed)
        <div class="mb-8 text-center">
            <div class="mx-auto mb-4 flex size-20 items-center justify-center rounded-full bg-brand-600 text-white shadow-[var(--shadow-lift)] animate-pop">
                <flux:icon.check class="size-10" />
            </div>
            <h1 class="text-2xl font-extrabold tracking-tight animate-fade-up [animation-delay:150ms] sm:text-3xl">Marcação confirmada!</h1>
            <p class="mt-1 text-zinc-500 animate-fade-up [animation-delay:220ms]">Até breve, {{ str($booking->customer->name)->before(' ') }}. Guarde o código e o link desta página.</p>
        </div>
    @else
        <h1 class="mb-6 text-2xl font-extrabold tracking-tight animate-fade-up">A sua marcação</h1>
    @endif

    <div class="card overflow-hidden animate-fade-up [animation-delay:280ms]">
        {{-- Código --}}
        <div class="flex items-center justify-between gap-3 border-b border-dashed border-zinc-200 bg-zinc-50/60 px-5 py-4 dark:border-zinc-700 dark:bg-zinc-800/40">
            <div>
                <div class="text-xs font-medium uppercase tracking-wide text-zinc-500">Código</div>
                <div class="font-mono text-xl font-bold tracking-wider">{{ $booking->code }}</div>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $statusStyle }}">{{ $status->label() }}</span>
        </div>

        <div class="space-y-5 p-5">
            {{-- Quando --}}
            <div class="flex gap-4">
                <div class="flex size-14 shrink-0 flex-col items-center justify-center rounded-xl bg-brand-600 text-white">
                    <span class="text-[11px] font-semibold uppercase leading-none">{{ $booking->starts_at->translatedFormat('M') }}</span>
                    <span class="text-2xl font-extrabold leading-none">{{ $booking->starts_at->format('j') }}</span>
                </div>
                <div>
                    <div class="font-bold first-letter:uppercase">{{ $booking->starts_at->translatedFormat('l, j \d\e F') }}</div>
                    <div class="text-zinc-600 dark:text-zinc-400">{{ $booking->starts_at->format('H:i') }} – {{ $booking->ends_at->format('H:i') }}</div>
                </div>
            </div>

            {{-- Onde --}}
            <div class="flex gap-3 text-sm">
                <flux:icon.building-storefront variant="mini" class="mt-0.5 shrink-0 text-zinc-400" />
                <div>
                    <a href="{{ route('booking.public', $business) }}" class="font-semibold hover:text-brand-600">{{ $business->name }}</a>
                    @if ($business->address) <div class="text-zinc-500">{{ $business->address }}</div> @endif
                    @if ($business->phone) <a href="tel:{{ preg_replace('/\s+/', '', $business->phone) }}" class="text-zinc-500 hover:text-brand-600">{{ $business->phone }}</a> @endif
                </div>
            </div>

            {{-- O quê --}}
            <div class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/50">
                <ul class="space-y-1.5 text-sm">
                    @foreach ($booking->items as $item)
                        <li class="flex justify-between gap-3">
                            <span>{{ $item->name }} <span class="text-zinc-400">· {{ format_duration($item->duration_minutes) }}</span></span>
                            <span class="font-medium">{{ format_kz($item->price) }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-3 flex justify-between border-t border-zinc-200 pt-3 font-bold dark:border-zinc-700">
                    <span>Total <span class="text-xs font-normal text-zinc-500">(pago no local)</span></span>
                    <span>{{ format_kz($booking->total_price) }}</span>
                </div>
            </div>

            @if ($booking->notes)
                <div class="text-sm"><span class="text-zinc-500">Observações:</span> {{ $booking->notes }}</div>
            @endif
        </div>
    </div>

    {{-- Guardar o link --}}
    @if ($status === BookingStatus::Confirmed)
        <div class="mt-4 flex items-center gap-3 rounded-2xl border border-brand-200 bg-brand-50 p-4 text-sm animate-fade-up [animation-delay:340ms] dark:border-brand-900 dark:bg-brand-950/50"
             x-data="{ copied: false }">
            <flux:icon.bookmark variant="mini" class="shrink-0 text-brand-600" />
            <span class="flex-1 text-brand-900 dark:text-brand-100">Guarde este link para voltar a ver a sua marcação{{ $this->canCancel() ? ' ou cancelá-la' : '' }}.</span>
            <flux:button size="sm" x-on:click="navigator.clipboard.writeText(window.location.href.split('?')[0]); copied = true; setTimeout(() => copied = false, 2000)">
                <span x-show="!copied">Copiar link</span>
                <span x-show="copied" x-cloak>Copiado!</span>
            </flux:button>
        </div>
    @endif

    {{-- Regras --}}
    <details class="card mt-4 p-5 animate-fade-up [animation-delay:400ms]">
        <summary class="cursor-pointer font-semibold">Regras do negócio</summary>
        <ul class="mt-3 space-y-2 text-sm">
            @foreach ($business->publicRules((float) $booking->total_price) as $rule)
                <li class="flex gap-2.5 {{ ($rule['highlight'] ?? false) ? 'font-medium text-highlight-600 dark:text-highlight-400' : '' }}">
                    <flux:icon :name="$rule['icon']" variant="mini" class="mt-px shrink-0 {{ ($rule['highlight'] ?? false) ? '' : 'text-zinc-400' }}" />
                    <span>{{ $rule['text'] }}</span>
                </li>
            @endforeach
        </ul>
    </details>

    {{-- Cancelar --}}
    @if ($status === BookingStatus::Confirmed)
        <div class="mt-6 text-center">
            @if ($this->canCancel())
                <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="cancel" wire:confirm="Tem a certeza que quer cancelar esta marcação?">
                    Cancelar marcação
                </flux:button>
            @else
                <p class="text-sm text-zinc-500">Já passou o prazo para cancelar online. Para alterações, contacte o negócio.</p>
            @endif
            <flux:error name="cancel" />
        </div>
    @elseif ($status === BookingStatus::Cancelled)
        <div class="mt-6 text-center">
            <flux:button variant="primary" :href="route('booking.public', $business)" icon="calendar-days">Fazer nova marcação</flux:button>
        </div>
    @endif
</div>
