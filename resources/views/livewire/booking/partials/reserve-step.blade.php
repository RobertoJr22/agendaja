{{-- Reserva de mesa/lugar, passo 1: quantas pessoas e em que zona. --}}
@php
    $max = (int) $business->max_party_online;
    $quick = range(1, min($max, 8));
    $word = $business->spotWord();
@endphp

<section wire:key="step-1-reserve" class="animate-scale-in space-y-6">
    <div class="card p-5 sm:p-6">
        <h2 class="mb-4 text-lg font-bold">Quantas pessoas?</h2>
        <div class="flex flex-wrap items-center gap-2" role="radiogroup" aria-label="Número de pessoas">
            @foreach ($quick as $n)
                <button type="button" wire:key="party-{{ $n }}" wire:click="setParty({{ $n }})" role="radio" aria-checked="{{ $party === $n ? 'true' : 'false' }}"
                    @class([
                        'size-11 rounded-xl border text-base font-bold tabular-nums transition duration-150 active:scale-95',
                        'border-brand-600 bg-brand-600 text-white shadow-[var(--shadow-lift)]' => $party === $n,
                        'border-zinc-200 bg-white hover:border-brand-400 dark:border-zinc-700 dark:bg-zinc-900' => $party !== $n,
                    ])>{{ $n }}</button>
            @endforeach
            @if ($max > 8)
                <div class="flex items-center gap-1 rounded-xl border border-zinc-200 p-1 dark:border-zinc-700">
                    <flux:button size="sm" variant="ghost" icon="minus" wire:click="setParty({{ $party - 1 }})" :disabled="$party <= 1" aria-label="Menos uma pessoa" />
                    <span @class(['w-8 text-center font-bold tabular-nums', 'text-brand-700 dark:text-brand-300' => $party > 8])>{{ $party > 8 ? $party : '9+' }}</span>
                    <flux:button size="sm" variant="ghost" icon="plus" wire:click="setParty({{ max(9, $party + 1) }})" :disabled="$party >= $max" aria-label="Mais uma pessoa" />
                </div>
            @endif
        </div>
        <p class="mt-3 text-sm text-zinc-500">
            Mais de {{ $max }} pessoas?
            @if ($wa = $business->whatsappUrl('Olá! Queria reservar para um grupo grande no '.$business->name.'.'))
                <a href="{{ $wa }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 underline dark:text-brand-300">Fale connosco pelo WhatsApp</a>.
            @elseif ($call = $business->phoneUrl())
                <a href="{{ $call }}" class="font-semibold text-brand-700 underline dark:text-brand-300">Ligue-nos</a>.
            @endif
        </p>
        <flux:error name="party" class="mt-2" />
    </div>

    <div class="card p-5 sm:p-6">
        <h2 class="mb-4 text-lg font-bold">Onde prefere ficar?</h2>
        @if ($this->zoneOptions->isEmpty())
            <p class="text-sm text-zinc-500">Não há {{ $business->spotWord(plural: true) }} para {{ $party }} pessoas. Fale connosco por WhatsApp ou chamada.</p>
        @else
            <div class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Zona">
                <button type="button" wire:click="selectZone(null)" role="radio" aria-checked="{{ $zoneId === null ? 'true' : 'false' }}"
                    @class([
                        'rounded-xl border p-3 text-left transition duration-150',
                        'border-brand-600 bg-brand-50 ring-1 ring-brand-600 dark:bg-brand-950/50' => $zoneId === null,
                        'border-zinc-200 hover:border-brand-400 dark:border-zinc-700' => $zoneId !== null,
                    ])>
                    <span class="flex items-center gap-2 font-semibold"><flux:icon.sparkles variant="mini" class="text-brand-600" /> Qualquer uma</span>
                    <span class="mt-0.5 block text-sm text-zinc-500">Damos-lhe a primeira {{ $word }} livre.</span>
                </button>
                @foreach ($this->zoneOptions as $zone)
                    @php($isOn = $zoneId === $zone->id)
                    <button type="button" wire:key="zone-{{ $zone->id }}" wire:click="selectZone({{ $zone->id }})" role="radio" aria-checked="{{ $isOn ? 'true' : 'false' }}"
                        @class([
                            'rounded-xl border p-3 text-left transition duration-150',
                            'border-brand-600 bg-brand-50 ring-1 ring-brand-600 dark:bg-brand-950/50' => $isOn,
                            'border-zinc-200 hover:border-brand-400 dark:border-zinc-700' => ! $isOn,
                        ])>
                        <span class="block font-semibold">{{ $zone->name }}</span>
                        @if ($zone->description)
                            <span class="mt-0.5 block text-sm text-zinc-500">{{ $zone->description }}</span>
                        @endif
                        @if ($rules = $zone->rulesLine())
                            <span class="mt-1 block text-sm font-medium text-amber-700 dark:text-amber-400">{{ $rules }}</span>
                        @endif
                    </button>
                @endforeach
            </div>
        @endif
    </div>

    @include('livewire.booking.partials.catalog-list')
    @include('livewire.booking.partials.business-info')
</section>
