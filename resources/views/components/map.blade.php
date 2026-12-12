@props(['lat' => null, 'lng' => null, 'editable' => false])

{{-- Mapa OpenStreetMap. Editável: o dono toca no mapa (ou usa a localização do telemóvel) para marcar o sítio. --}}
<div wire:ignore x-data="leafletMap({ lat: @js($lat), lng: @js($lng), editable: @js((bool) $editable) })" {{ $attributes->class('space-y-2') }}>
    <div class="relative">
        <div x-ref="map" class="isolate z-0 h-56 w-full overflow-hidden rounded-xl border border-zinc-200 bg-zinc-100 sm:h-64 dark:border-zinc-700 dark:bg-zinc-800"
            role="img" aria-label="{{ $editable ? 'Mapa: toque para marcar o sítio do negócio' : 'Mapa com a localização do negócio' }}"></div>
        @unless ($editable)
            {{-- Com «Poupança de dados» ligada no telemóvel, o mapa só carrega se a pessoa pedir. --}}
            <div x-show="waiting && saveData" x-cloak class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-center text-sm text-zinc-500">
                <flux:button size="sm" icon="map" x-on:click="load()">Mostrar o mapa</flux:button>
                <span class="text-xs">Escondido para poupar dados.</span>
            </div>
        @endunless
    </div>

    @if ($editable)
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <flux:button size="sm" icon="map-pin" x-on:click="locate()" x-bind:disabled="locating">
                <span x-text="locating ? 'A localizar…' : 'Usar a minha localização'"></span>
            </flux:button>
            <flux:button size="sm" variant="ghost" icon="x-mark" x-show="lat !== null" x-on:click="clear()">Tirar o pino</flux:button>
            <span class="text-zinc-500" x-show="lat === null">Ou toque no mapa no sítio do negócio.</span>
            <span class="text-zinc-500" x-show="lat !== null" x-cloak>Pode arrastar o pino para acertar.</span>
        </div>
        <p class="text-sm text-red-600" x-show="error" x-text="error" x-cloak></p>
    @endif
</div>
