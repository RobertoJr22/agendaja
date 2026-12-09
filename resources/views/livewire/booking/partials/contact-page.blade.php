{{-- Página pública do modelo Contacto: menu ou catálogo, horário, localização e contacto (sem reservas). --}}
@php
    $whatsapp = $business->whatsappUrl();
    $call = $business->phoneUrl();
    $now = now();
    $open = $business->isOpenAt($now);
    $closesAt = $open ? $business->workingHours->first(fn ($h) => (int) $h->weekday === $now->dayOfWeek
        && $h->opens_at <= $now->format('H:i:s') && $h->closes_at > $now->format('H:i:s'))?->closes_at : null;
@endphp

<div class="grid gap-6 lg:grid-cols-3">
    <div class="min-w-0 lg:col-span-2">
        @include('livewire.booking.partials.catalog-list')

        @include('livewire.booking.partials.business-info')
    </div>

    {{-- Contacto (fixo ao lado no computador; barra em baixo no telemóvel) --}}
    <aside class="lg:col-span-1">
        <div class="card space-y-4 p-5 lg:sticky lg:top-6 animate-fade-up [animation-delay:120ms]">
            <div class="flex items-center gap-2">
                <span @class([
                    'rounded-full px-2.5 py-1 text-xs font-semibold',
                    'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' => $open,
                    'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400' => ! $open,
                ])>{{ $open ? 'Aberto agora' : 'Fechado agora' }}</span>
                @if ($closesAt)
                    <span class="text-sm text-zinc-500">Fecha às {{ substr($closesAt, 0, 5) }}</span>
                @endif
            </div>

            <div>
                <h2 class="font-bold">Fale connosco</h2>
                <p class="mt-1 text-sm text-zinc-500">Pergunte o que precisa, peça ou combine diretamente com o {{ $business->name }}.</p>
            </div>

            <div class="space-y-2">
                @if ($whatsapp)
                    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="flex w-full items-center justify-center gap-2 rounded-lg bg-[#25D366] px-4 py-2.5 font-semibold text-white shadow-xs transition hover:bg-[#1ebe5b]">
                        <flux:icon.chat-bubble-left-right variant="mini" /> WhatsApp
                    </a>
                @endif
                @if ($call)
                    <flux:button :href="$call" icon="phone" class="w-full">Ligar {{ $business->phone }}</flux:button>
                @endif
                @if ($maps = $business->googleMapsUrl())
                    <flux:button :href="$maps" target="_blank" rel="noopener" variant="ghost" icon="map-pin" class="w-full">Como chegar</flux:button>
                @endif
            </div>
        </div>
    </aside>
</div>

<div class="fixed inset-x-0 bottom-0 z-20 border-t border-zinc-200 bg-white/90 p-4 backdrop-blur-lg lg:hidden dark:border-zinc-800 dark:bg-zinc-900/90">
    <div class="mx-auto flex max-w-5xl items-center gap-2">
        @if ($whatsapp)
            <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="flex flex-1 items-center justify-center gap-2 rounded-lg bg-[#25D366] px-4 py-2.5 font-semibold text-white">
                <flux:icon.chat-bubble-left-right variant="mini" /> WhatsApp
            </a>
        @endif
        @if ($call)
            <flux:button :href="$call" icon="phone" :class="$whatsapp ? '' : 'flex-1'">Ligar</flux:button>
        @endif
    </div>
</div>
