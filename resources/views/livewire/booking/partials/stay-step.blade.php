{{-- Aluguer (modelo Quarto), passo 1: como alugar (horas, dias ou meses), quando e quantas pessoas. --}}
@php
    $w = $business->stayWords();
    $maxGuests = $this->maxGuests;
    $periods = $business->rentPeriods();
    $periodNames = ['hour' => 'Por horas', 'day' => $business->chargesPerDay() ? 'Por dias' : 'Por noites', 'month' => 'Por meses'];
    $minHours = max(1, (int) $business->min_hours);
    $maxQty = $rentPeriod === 'hour' ? \App\Services\StayAvailability::MAX_HOURS : \App\Services\StayAvailability::MAX_MONTHS;
@endphp

<section wire:key="step-1-stay" class="animate-scale-in space-y-6">
    <div class="card p-5 sm:p-6">
        <h2 class="mb-4 text-lg font-bold">Quando?</h2>

        @if (count($periods) > 1)
            <div class="mb-5 grid gap-1 rounded-xl bg-zinc-100 p-1 dark:bg-zinc-800" style="grid-template-columns: repeat({{ count($periods) }}, minmax(0, 1fr))" role="radiogroup" aria-label="Como quer alugar">
                @foreach ($periods as $period)
                    <button type="button" wire:key="per-{{ $period }}" wire:click="setPeriod('{{ $period }}')" role="radio" aria-checked="{{ $rentPeriod === $period ? 'true' : 'false' }}"
                        @class([
                            'rounded-lg py-2 text-sm font-semibold transition',
                            'bg-white text-brand-700 shadow-sm dark:bg-zinc-900 dark:text-brand-300' => $rentPeriod === $period,
                            'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => $rentPeriod !== $period,
                        ])>{{ $periodNames[$period] }}</button>
                @endforeach
            </div>
        @endif

        @if ($rentPeriod === 'day')
            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model.live="stayIn" type="date" :label="$w['in']" :min="today()->toDateString()" />
                <flux:input wire:model.live="stayOut" type="date" :label="$w['out']" :min="$stayIn ?: today()->toDateString()" />
            </div>
        @else
            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model.live="stayIn" type="date" :label="$rentPeriod === 'hour' ? 'Dia' : 'Começa a'" :min="today()->toDateString()" />
                <div>
                    <flux:label>{{ $rentPeriod === 'hour' ? 'Quantas horas' : 'Quantos meses' }}</flux:label>
                    <div class="mt-2 flex items-center gap-3">
                        <flux:button variant="filled" icon="minus" wire:click="setQty({{ $rentQty - 1 }})" :disabled="$rentQty <= ($rentPeriod === 'hour' ? $minHours : 1)" aria-label="Menos" />
                        <span class="w-8 text-center text-2xl font-extrabold tabular-nums">{{ $rentQty }}</span>
                        <flux:button variant="filled" icon="plus" wire:click="setQty({{ $rentQty + 1 }})" :disabled="$rentQty >= $maxQty" aria-label="Mais" />
                    </div>
                </div>
            </div>

            @if ($rentPeriod === 'month' && $rentQty >= $maxQty)
                <p class="mt-3 text-sm text-zinc-500">
                    Para mais de {{ $maxQty }} meses,
                    @if ($link = $business->whatsappUrl('Olá! Queria alugar por mais de '.$maxQty.' meses no '.$business->name.'.'))
                        <a href="{{ $link }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 underline dark:text-brand-300">fale connosco pelo WhatsApp</a>.
                    @elseif ($call = $business->phoneUrl())
                        <a href="{{ $call }}" class="font-semibold text-brand-700 underline dark:text-brand-300">ligue-nos</a>.
                    @else
                        fale com o negócio.
                    @endif
                </p>
            @endif

            @if ($rentPeriod === 'hour')
                <div class="mt-5">
                    <flux:label>A que horas começa?</flux:label>
                    @if ($this->hourStarts)
                        <div class="mt-2 grid grid-cols-4 gap-2 sm:grid-cols-6">
                            @foreach ($this->hourStarts as $start)
                                <button type="button" wire:key="hs-{{ $start }}" wire:click="setTime('{{ $start }}')"
                                    @class([
                                        'rounded-lg border py-2 text-sm font-semibold tabular-nums transition',
                                        'border-brand-500 bg-brand-600 text-white' => $rentTime === $start,
                                        'border-zinc-200 hover:border-brand-400 dark:border-zinc-700' => $rentTime !== $start,
                                    ])>{{ $start }}</button>
                            @endforeach
                        </div>
                    @else
                        <p class="mt-2 text-sm text-zinc-500">Neste dia não há horas livres para {{ $rentQty }} {{ $rentQty === 1 ? 'hora' : 'horas' }} dentro do horário. Escolha outro dia ou menos horas.</p>
                    @endif
                </div>
            @endif
        @endif

        @if ($this->stayQuote)
            <p class="mt-3 text-sm font-medium text-brand-700 first-letter:uppercase dark:text-brand-300">{{ $this->stayAmount }} · {{ $this->stayLabel }}</p>
        @elseif ($this->stayDatesError && ! ($rentPeriod === 'hour' && $rentTime === ''))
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
