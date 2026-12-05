@use('App\Enums\ServiceLocation')

{{-- Passo 1: onde é o atendimento (no estabelecimento ou ao domicílio), conforme os serviços escolhidos. --}}
@php
    $options = $this->placeOptions;
    $fee = $business->homeFee();
@endphp

@if ($this->chosen->isNotEmpty())
    <div class="mt-6 animate-fade-in" wire:key="place-choice">
        @if ($options === [])
            <flux:callout icon="exclamation-triangle" color="amber">
                <flux:callout.text>Estes serviços não se podem marcar juntos: uns são só no estabelecimento e outros só ao domicílio. Marque-os em separado.</flux:callout.text>
            </flux:callout>
        @elseif (count($options) === 2)
            <h3 class="mb-3 font-bold">Onde quer ser atendido?</h3>
            <div class="grid gap-3 sm:grid-cols-2" role="radiogroup">
                @foreach ([ServiceLocation::OnSite, ServiceLocation::Home] as $option)
                    @php($on = $place === $option->value)
                    <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" wire:click="selectPlace('{{ $option->value }}')"
                        @class(['card card-interactive flex items-start gap-3 p-4 text-left', '!border-brand-500 ring-2 ring-brand-500/30' => $on])>
                        <flux:icon :name="$option->icon()" variant="outline" class="mt-0.5 size-6 shrink-0 {{ $on ? 'text-brand-600' : 'text-zinc-400' }}" />
                        <span class="min-w-0">
                            <span class="block font-semibold">{{ $option === ServiceLocation::Home ? 'Em sua casa' : 'No estabelecimento' }}</span>
                            <span class="mt-0.5 block text-sm text-zinc-500">
                                @if ($option === ServiceLocation::Home)
                                    {{ $fee > 0 ? 'Taxa de deslocação de '.format_kz($fee) : 'Sem taxa de deslocação' }}
                                @else
                                    {{ $business->locationLine() ?? $business->address ?? 'Na morada do negócio' }}
                                @endif
                            </span>
                        </span>
                    </button>
                @endforeach
            </div>
        @elseif ($options === [ServiceLocation::Home])
            <div class="flex items-start gap-3 rounded-2xl border border-brand-200 bg-brand-50 p-4 text-sm dark:border-brand-900 dark:bg-brand-950/40">
                <flux:icon.home variant="mini" class="mt-0.5 shrink-0 text-brand-600" />
                <p><strong>Ao domicílio:</strong> o profissional vai a sua casa. {{ $fee > 0 ? 'Taxa de deslocação de '.format_kz($fee).'.' : 'Sem taxa de deslocação.' }} Indica a morada no último passo.</p>
            </div>
        @endif
        <flux:error name="location" class="mt-2" />
    </div>
@endif
