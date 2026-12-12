{{-- «Avisa-me se abrir vaga» (App\Models\WaitlistEntry), no passo do dia e da hora. --}}
@use('App\Models\WaitlistEntry')

@if ($this->canWait && ($this->waitEntry || $this->waitPeriods !== []))
    <div class="mt-4" id="avisa-me">
        @if ($entry = $this->waitEntry)
            <div class="flex items-center gap-3 rounded-2xl border border-brand-200 bg-brand-50 p-4 text-sm animate-fade-in dark:border-brand-900 dark:bg-brand-950/50">
                <flux:icon.bell-alert variant="mini" class="shrink-0 text-brand-600" />
                <span class="flex-1 text-brand-900 dark:text-brand-100">
                    Combinado: avisamos se abrir vaga neste dia{{ $entry->period !== 'any' ? ' ('.mb_strtolower($entry->periodLabel()).')' : '' }}. Quem marcar primeiro fica com ela.
                </span>
                <flux:button size="sm" variant="ghost" wire:click="leaveWaitlist">Cancelar aviso</flux:button>
            </div>
        @elseif ($waitOpen)
            <div class="card space-y-4 p-4 animate-fade-in">
                <div>
                    <div class="font-semibold">Avisar-me se abrir vaga a {{ \Carbon\CarbonImmutable::parse($date)->translatedFormat('l, j \d\e F') }}</div>
                    <div class="text-sm text-zinc-500">Recebe um aviso no telemóvel{{ auth()->user()?->email ? ' e por email' : '' }} se alguém cancelar.</div>
                </div>
                <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Parte do dia">
                    @foreach (array_intersect_key(WaitlistEntry::PERIODS, array_flip($this->waitPeriods)) as $key => [$label])
                        <button type="button" wire:key="wp-{{ $key }}" wire:click="$set('waitPeriod', '{{ $key }}')" role="radio" aria-checked="{{ $waitPeriod === $key ? 'true' : 'false' }}"
                            @class([
                                'rounded-full border px-4 py-1.5 text-sm font-semibold transition',
                                'border-brand-600 bg-brand-600 text-white' => $waitPeriod === $key,
                                'border-zinc-200 bg-white hover:border-brand-400 dark:border-zinc-700 dark:bg-zinc-900' => $waitPeriod !== $key,
                            ])>{{ $label }}</button>
                    @endforeach
                </div>
                <flux:error name="wait" />
                <div class="flex justify-end gap-2">
                    <flux:button size="sm" variant="ghost" wire:click="$set('waitOpen', false)">Voltar</flux:button>
                    <flux:button size="sm" variant="primary" icon="bell-alert" wire:click="joinWaitlist">Avisar-me</flux:button>
                </div>
            </div>
        @elseif ($full)
            <div class="text-center">
                <flux:button variant="primary" icon="bell-alert" wire:click="openWait">Avisa-me se abrir vaga</flux:button>
            </div>
        @else
            <button type="button" wire:click="openWait" class="inline-flex items-center gap-1.5 text-sm font-medium text-zinc-500 hover:text-brand-600">
                <flux:icon.bell-alert variant="mini" /> Nenhuma hora dá jeito? Avisa-me se abrir outra
            </button>
        @endif
    </div>
@endif
