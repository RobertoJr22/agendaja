@props(['business'])

@php
    $url = url($business->slug);
    $message = $business->isContactOnly()
        ? "Conheça {$business->name}: {$url}"
        : "Marque o seu horário em {$business->name} aqui: {$url}";
@endphp

{{-- Link do negócio: copiar, enviar por WhatsApp, QR code e cartaz para imprimir --}}
<section id="partilhar" {{ $attributes->merge(['class' => 'card p-5 sm:p-6']) }}
    x-data="{ copied: false, copy() { navigator.clipboard.writeText(@js($url)).then(() => { this.copied = true; setTimeout(() => this.copied = false, 2000) }) } }">
    <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
        <a href="{{ route('business.poster') }}" target="_blank" class="mx-auto block w-32 shrink-0 rounded-xl bg-white p-2 shadow-sm ring-1 ring-zinc-200 sm:mx-0 dark:ring-zinc-700 [&_svg]:h-auto [&_svg]:w-full" title="Abrir o cartaz com o QR code">
            {!! \App\Support\Qr::svg($url, 240) !!}
        </a>

        <div class="min-w-0 flex-1">
            <flux:heading size="lg" class="!font-bold">Partilhe o seu link</flux:heading>
            <flux:text class="mt-1">{{ $business->isContactOnly() ? 'Neste link os clientes veem as fotos, o horário e o '.mb_strtolower($business->catalogLabel()).', e falam consigo.' : 'Os clientes marcam sozinhos por este link.' }} Ponha-o no estado do WhatsApp, no Instagram e no balcão.</flux:text>

            <div class="mt-3 flex items-center gap-2 rounded-lg bg-zinc-100 px-3 py-2 text-sm dark:bg-zinc-800">
                <flux:icon.link variant="micro" class="shrink-0 text-zinc-400" />
                <span class="min-w-0 flex-1 truncate font-semibold" data-share-url>{{ $url }}</span>
            </div>

            <div class="mt-3 flex flex-wrap gap-2">
                <flux:button size="sm" icon="clipboard-document" x-on:click="copy()">
                    <span x-show="! copied">Copiar link</span>
                    <span x-show="copied" x-cloak>Copiado!</span>
                </flux:button>
                <flux:button size="sm" icon="chat-bubble-left-right" href="https://wa.me/?text={{ rawurlencode($message) }}" target="_blank">Enviar por WhatsApp</flux:button>
                <flux:button size="sm" icon="printer" :href="route('business.poster')" target="_blank">Cartaz com QR code</flux:button>
                <flux:button size="sm" variant="ghost" icon="arrow-down-tray" :href="route('business.qr')">Descarregar QR</flux:button>
            </div>
        </div>
    </div>
</section>
