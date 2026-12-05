@use('App\Enums\BusinessCategory')

{{-- Categoria e localização do negócio (configuração inicial e página Negócio). --}}
<div class="space-y-6">
    <flux:field>
        <flux:label>Categoria</flux:label>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-5">
            @foreach (BusinessCategory::cases() as $cat)
                <button type="button" wire:click="$set('category', '{{ $cat->value }}')" aria-pressed="{{ $category === $cat->value ? 'true' : 'false' }}"
                    @class([
                        'flex flex-col items-center gap-1 rounded-xl border px-2 py-3 text-center text-xs font-semibold transition active:scale-95',
                        'border-brand-500 bg-brand-50 text-brand-800 ring-2 ring-brand-500/30 dark:bg-brand-950/40 dark:text-brand-200' => $category === $cat->value,
                        'border-zinc-200 text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:text-zinc-300' => $category !== $cat->value,
                    ])>
                    <flux:icon :name="$cat->icon()" variant="outline" class="size-5" />
                    {{ $cat->label() }}
                </button>
            @endforeach
        </div>
        <flux:error name="category" />
    </flux:field>

    @if ($category === BusinessCategory::Other->value)
        <flux:input wire:model="category_other" label="Qual é a categoria?" placeholder="Ex.: Fotografia, Pastelaria, Explicações" maxlength="40" class="animate-fade-in" />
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
