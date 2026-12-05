{{-- Passo 3: onde vai ser o atendimento (morada do cliente, ou lembrete da morada do negócio). --}}
<div class="card space-y-4 p-5 sm:p-6">
    @if ($this->isHome)
        <h3 class="flex items-center gap-2 font-bold"><flux:icon.home variant="mini" class="text-brand-600" /> Onde vai ser atendido</h3>

        @if ($this->savedAddresses->isNotEmpty())
            <div class="space-y-2" role="radiogroup" aria-label="Moradas guardadas">
                @foreach ($this->savedAddresses as $saved)
                    @php($on = $addressId === $saved->id)
                    <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" wire:click="$set('addressId', {{ $saved->id }})" wire:key="addr-{{ $saved->id }}"
                        @class(['flex w-full items-start gap-3 rounded-xl border p-3 text-left text-sm transition', 'border-brand-500 bg-brand-50 dark:bg-brand-950/40' => $on, 'border-zinc-200 hover:border-zinc-300 dark:border-zinc-700' => ! $on])>
                        <span @class(['mt-0.5 size-4 shrink-0 rounded-full border-2', 'border-brand-600 bg-brand-600 ring-2 ring-inset ring-white dark:ring-zinc-900' => $on, 'border-zinc-300 dark:border-zinc-600' => ! $on])></span>
                        <span class="min-w-0">
                            <span class="block font-medium">{{ $saved->line() }}</span>
                            @if ($saved->landmark)<span class="block text-zinc-500">Referência: {{ $saved->landmark }}</span>@endif
                            @unless ($business->servesZone($saved->municipality))
                                <span class="mt-1 block text-xs font-medium text-amber-600">O negócio não atende em {{ $saved->municipality }}.</span>
                            @endunless
                        </span>
                    </button>
                @endforeach
                @php($on = $addressId === null)
                <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" wire:click="$set('addressId', null)"
                    @class(['flex w-full items-center gap-3 rounded-xl border p-3 text-left text-sm font-medium transition', 'border-brand-500 bg-brand-50 dark:bg-brand-950/40' => $on, 'border-zinc-200 hover:border-zinc-300 dark:border-zinc-700' => ! $on])>
                    <flux:icon.plus variant="mini" class="text-zinc-400" /> Outra morada
                </button>
            </div>
        @endif

        @if ($addressId === null)
            <div class="grid gap-4 sm:grid-cols-2 animate-fade-in">
                <flux:select wire:model="home_municipality" label="Município" placeholder="Escolha o município">
                    @foreach ($business->homeZones() as $m)
                        <flux:select.option :value="$m">{{ $m }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="home_neighborhood" label="Bairro" placeholder="Ex.: Morro Bento" maxlength="60" />
                <flux:input wire:model="home_address" label="Morada" placeholder="Rua, prédio, casa, andar" class="sm:col-span-2" />
                <flux:input wire:model="home_landmark" label="Ponto de referência" placeholder="Ex.: Portão verde, ao lado da escola (opcional)" maxlength="160" class="sm:col-span-2" />
            </div>
            @if ($business->home_zones)
                <p class="text-xs text-zinc-500">Atende ao domicílio em: {{ implode(', ', $business->homeZones()) }}.</p>
            @endif
            <flux:checkbox wire:model="saveAddress" label="Guardar esta morada na minha conta" />
        @else
            <flux:error name="home_municipality" />
            <flux:error name="home_address" />
        @endif
    @else
        <h3 class="flex items-center gap-2 font-bold"><flux:icon.building-storefront variant="mini" class="text-brand-600" /> No estabelecimento</h3>
        <div class="text-sm text-zinc-600 dark:text-zinc-400">
            @if ($business->address)<p class="font-medium text-zinc-800 dark:text-zinc-200">{{ $business->address }}</p>@endif
            @if ($business->locationLine())<p>{{ $business->locationLine() }}</p>@endif
            @if ($business->landmark)<p>Referência: {{ $business->landmark }}</p>@endif
        </div>
        @if ($business->googleMapsUrl())
            <flux:button size="sm" icon="arrow-top-right-on-square" :href="$business->googleMapsUrl()" target="_blank" rel="noopener">Abrir no Google Maps</flux:button>
        @endif
    @endif
</div>
