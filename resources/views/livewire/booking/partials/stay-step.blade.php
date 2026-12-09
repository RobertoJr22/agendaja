{{-- Estadia (modelo Quarto), passo 1: datas e quantas pessoas. --}}
@php
    $w = $business->stayWords();
    $maxGuests = $this->maxGuests;
@endphp

<section wire:key="step-1-stay" class="animate-scale-in space-y-6">
    <div class="card p-5 sm:p-6">
        <h2 class="mb-4 text-lg font-bold">Quando?</h2>
        <div class="grid grid-cols-2 gap-3">
            <flux:input wire:model.live="stayIn" type="date" :label="$w['in']" :min="today()->toDateString()" />
            <flux:input wire:model.live="stayOut" type="date" :label="$w['out']" :min="$stayIn ?: today()->toDateString()" />
        </div>
        @if ($this->stayRange)
            <p class="mt-3 text-sm font-medium text-brand-700 dark:text-brand-300">
                {{ $this->stayRange[2] }} {{ $this->stayRange[2] === 1 ? $w['per'] : $w['pers'] }}
            </p>
        @elseif ($this->stayDatesError)
            <p class="mt-3 text-sm font-medium text-highlight-600">{{ $this->stayDatesError }}</p>
        @endif
        <flux:error name="dates" class="mt-2" />
    </div>

    <div class="card p-5 sm:p-6">
        <h2 class="mb-4 text-lg font-bold">Quantas pessoas?</h2>
        <div class="flex items-center gap-3">
            <flux:button variant="filled" icon="minus" wire:click="setGuests({{ $guests - 1 }})" :disabled="$guests <= 1" aria-label="Menos uma pessoa" />
            <span class="w-10 text-center text-2xl font-extrabold tabular-nums">{{ $guests }}</span>
            <flux:button variant="filled" icon="plus" wire:click="setGuests({{ $guests + 1 }})" :disabled="$guests >= $maxGuests" aria-label="Mais uma pessoa" />
        </div>
        @if ($guests >= $maxGuests)
            <p class="mt-3 text-sm text-zinc-500">
                Para mais de {{ $maxGuests }} pessoas,
                @if ($wa = $business->whatsappUrl('Olá! Queria reservar para um grupo no '.$business->name.'.'))
                    <a href="{{ $wa }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 underline dark:text-brand-300">fale connosco pelo WhatsApp</a>.
                @elseif ($call = $business->phoneUrl())
                    <a href="{{ $call }}" class="font-semibold text-brand-700 underline dark:text-brand-300">ligue-nos</a>.
                @else
                    fale com o negócio.
                @endif
            </p>
        @endif
        <flux:error name="guests" class="mt-2" />
    </div>

    @include('livewire.booking.partials.business-info')
</section>
