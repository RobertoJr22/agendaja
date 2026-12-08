@use('App\Enums\BusinessCategory')

{{-- Categoria, modelo e localização do negócio (configuração inicial e página Negócio). --}}
@php($chosen = BusinessCategory::tryFrom($category))
<div class="space-y-6">
    <flux:field>
        <flux:label>Categoria</flux:label>
        <div x-data="{ group: @js($chosen?->group()) }" class="mt-1 space-y-3">
            {{-- 1. O grupo --}}
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-5">
                @foreach (BusinessCategory::GROUPS as $key => [$groupLabel, $groupIcon])
                    <button type="button" x-on:click="group = @js($key)"
                        :aria-pressed="group === @js($key)"
                        :class="group === @js($key) ? 'border-brand-500 bg-brand-50 text-brand-800 ring-2 ring-brand-500/30 dark:bg-brand-950/40 dark:text-brand-200' : 'border-zinc-200 text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:text-zinc-300'"
                        class="flex flex-col items-center gap-1 rounded-xl border px-2 py-3 text-center text-xs font-semibold transition active:scale-95">
                        <flux:icon :name="$groupIcon" variant="outline" class="size-5" />
                        {{ $groupLabel }}
                    </button>
                @endforeach
            </div>

            {{-- 2. A categoria dentro do grupo --}}
            @foreach (BusinessCategory::GROUPS as $key => [$groupLabel])
                <div x-show="group === @js($key)" x-cloak class="flex flex-wrap gap-2 rounded-xl bg-zinc-50 p-3 dark:bg-zinc-800/50">
                    @foreach (BusinessCategory::inGroup($key) as $cat)
                        <button type="button" wire:click="$set('category', '{{ $cat->value }}')" aria-pressed="{{ $category === $cat->value ? 'true' : 'false' }}"
                            @class([
                                'inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm font-medium transition active:scale-95',
                                'border-brand-600 bg-brand-600 text-white' => $category === $cat->value,
                                'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' => $category !== $cat->value,
                            ])>
                            <flux:icon :name="$cat->icon()" variant="micro" />
                            {{ $cat->label() }}
                        </button>
                    @endforeach
                </div>
            @endforeach

            @if ($chosen)
                <p class="text-sm text-zinc-500">Escolheu: <strong class="text-zinc-800 dark:text-zinc-200">{{ $chosen->label() }}</strong></p>
            @else
                <p x-show="! group" class="text-sm text-zinc-500">Escolha o grupo e depois a categoria.</p>
            @endif
        </div>
        <flux:error name="category" />
    </flux:field>

    @if ($category === BusinessCategory::Other->value)
        <flux:input wire:model="category_other" label="Qual é a categoria?" placeholder="Ex.: Fotografia, Pastelaria, Explicações" maxlength="40" class="animate-fade-in" />
    @endif

    {{-- Como os clientes o usam (modelo) --}}
    @if ($chosen)
        @php($modes = $chosen->availableModes())
        @if (count($modes) > 1)
            <flux:radio.group wire:model.live="mode" label="Como os clientes o usam?" variant="cards" class="max-sm:flex-col animate-fade-in">
                @foreach ($modes as $m)
                    <flux:radio :value="$m->value" :label="$m->label()" :description="$m->description()" :icon="$m->icon()" />
                @endforeach
            </flux:radio.group>
        @endif

        @if ($awaits = $chosen->awaitsMode())
            <flux:callout icon="sparkles" color="teal" class="!rounded-xl animate-fade-in">
                <flux:callout.text>
                    A <strong>{{ mb_strtolower($awaits->label()) }}</strong> pelo AgendaJá chega em breve.
                    Por agora, a sua página mostra as fotos, o horário, o {{ mb_strtolower($chosen->catalogLabel()) }} e o seu WhatsApp, e aparece no Explorar.
                </flux:callout.text>
            </flux:callout>
        @elseif (count($modes) === 1 && ! $modes[0]->takesBookings())
            <flux:text class="text-sm animate-fade-in">{{ $modes[0]->description() }}</flux:text>
        @endif
        <flux:error name="mode" />
    @endif

    <div class="grid gap-6 sm:grid-cols-2">
        <flux:select wire:model="municipality" label="Município" placeholder="Escolha o município">
            @foreach (config('agendaja.municipalities') as $m)
                <flux:select.option :value="$m">{{ $m }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:input wire:model="neighborhood" label="Bairro" placeholder="Ex.: Kilamba, Morro Bento" maxlength="60" />
        <flux:input wire:model="address" label="Morada" placeholder="Rua, prédio, número (opcional)" />
        <flux:input wire:model="landmark" label="Ponto de referência" placeholder="Ex.: Ao lado da farmácia Central (opcional)" maxlength="160" />
    </div>
</div>
