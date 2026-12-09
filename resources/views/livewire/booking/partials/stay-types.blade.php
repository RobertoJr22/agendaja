{{-- Estadia (modelo Quarto), passo 2: os tipos livres nessas datas, com o preço total. --}}
@php
    $w = $business->stayWords();
@endphp

<section wire:key="step-2-stay" class="animate-scale-in">
    <h2 class="mb-1 text-lg font-bold">Escolha {{ $w['unit'] === 'viatura' ? 'a' : 'o' }} {{ $w['unit'] }}</h2>
    @if ($this->stayRange)
        <p class="mb-4 text-sm text-zinc-500">
            {{ \Carbon\CarbonImmutable::parse($stayIn)->translatedFormat('D, j M') }} – {{ \Carbon\CarbonImmutable::parse($stayOut)->translatedFormat('D, j M') }}
            · {{ $this->stayRange[2] }} {{ $this->stayRange[2] === 1 ? $w['per'] : $w['pers'] }} · {{ $guests === 1 ? '1 pessoa' : $guests.' pessoas' }}
        </p>
    @endif
    <flux:error name="unitType" class="mb-3" />

    <div class="space-y-3">
        @forelse ($this->stayOptions as $option)
            @php
                $type = $option['type'];
                $free = $option['free'] > 0;
                $isOn = $unitTypeId === $type->id;
                $photos = $type->photoUrls();
            @endphp
            <button type="button" wire:key="ut-{{ $type->id }}" wire:click="selectUnitType({{ $type->id }})" @disabled(! $free)
                role="radio" aria-checked="{{ $isOn ? 'true' : 'false' }}"
                @class([
                    'card flex w-full flex-col overflow-hidden text-left transition duration-150 sm:flex-row',
                    'card-interactive' => $free,
                    '!border-brand-500 ring-2 ring-brand-500/30' => $isOn,
                    'cursor-not-allowed opacity-60' => ! $free,
                ])>
                @if ($photos)
                    <div class="flex shrink-0 gap-0.5 sm:w-48 sm:flex-col">
                        <img src="{{ $photos[0] }}" alt="" loading="lazy" class="aspect-[16/9] w-full object-cover sm:aspect-[4/3]">
                    </div>
                @endif
                <div class="min-w-0 flex-1 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <span class="block font-bold">{{ $type->name }}</span>
                            <span class="text-sm text-zinc-500">{{ $type->guestsLabel() }} · {{ format_kz($type->price) }} por {{ $w['per'] }}</span>
                        </div>
                        <span class="shrink-0 text-right">
                            <span class="block text-lg font-extrabold text-brand-700 dark:text-brand-300">{{ format_kz($option['total']) }}</span>
                            <span class="text-xs text-zinc-500">total</span>
                        </span>
                    </div>
                    @if ($type->description)
                        <p class="mt-2 text-sm text-zinc-600 line-clamp-2 dark:text-zinc-400">{{ $type->description }}</p>
                    @endif
                    @if ($type->amenities)
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($type->amenities as $amenity)
                                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $amenity }}</span>
                            @endforeach
                        </div>
                    @endif
                    <p @class(['mt-3 text-sm font-semibold', 'text-highlight-600' => ! $free, 'text-emerald-700 dark:text-emerald-400' => $free && $option['free'] <= 2, 'text-zinc-500' => $free && $option['free'] > 2])>
                        @if (! $free)
                            Esgotado nestas datas
                        @elseif ($option['free'] === 1)
                            Só resta 1
                        @elseif ($option['free'] === 2)
                            Restam 2
                        @else
                            Disponível
                        @endif
                    </p>
                </div>
            </button>
        @empty
            <div class="card px-6 py-10 text-center">
                <p class="font-medium">Nada para {{ $guests }} pessoas</p>
                <p class="text-sm text-zinc-500">Volte atrás e mude o número de pessoas, ou fale com o negócio.</p>
            </div>
        @endforelse
    </div>
</section>
