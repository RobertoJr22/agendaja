<?php

use App\Models\CatalogItem;
use App\Support\ImageUpload;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/** Menu ou catálogo do negócio (modelo Contacto): o que vende ou serve, com preço e foto. */
new class extends Component {
    use WithFileUploads;

    public ?int $editingId = null;

    public string $name = '';
    public string $description = '';
    public int|string|null $price = null;
    public bool $is_active = true;
    public $photo;
    public bool $removePhoto = false;

    public ?int $deletingId = null;

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function items()
    {
        return $this->business->catalogItems()->get();
    }

    public function rendering($view): void
    {
        $view->title($this->business->catalogLabel());
    }

    public function create(): void
    {
        $this->resetForm();
        Flux::modal('item-form')->show();
    }

    public function edit(int $id): void
    {
        $item = $this->findItem($id);

        $this->resetForm();
        $this->editingId = $item->id;
        $this->name = $item->name;
        $this->description = (string) $item->description;
        $this->price = $item->price !== null ? (int) $item->price : null;
        $this->is_active = $item->is_active;

        Flux::modal('item-form')->show();
    }

    public function save(): void
    {
        if (! $this->editingId && $this->items->count() >= CatalogItem::MAX) {
            $this->addError('name', 'Já tem o máximo de '.CatalogItem::MAX.' artigos. Apague algum para juntar outro.');

            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:80', new \App\Rules\CleanContent],
            'description' => ['nullable', 'string', 'max:200', new \App\Rules\CleanContent],
            'price' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'is_active' => ['boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [], ['name' => 'nome', 'description' => 'descrição', 'price' => 'preço', 'photo' => 'foto']);

        $data = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?: null,
            'price' => $validated['price'] === '' ? null : $validated['price'],
            'is_active' => $validated['is_active'],
        ];

        $item = $this->editingId ? $this->findItem($this->editingId) : null;
        $oldPhoto = $item?->photo_path;

        if ($this->photo) {
            $data['photo_path'] = ImageUpload::store($this->photo, 'businesses/'.$this->business->id.'/catalogo', 1000, small: 320);
        } elseif ($this->removePhoto) {
            $data['photo_path'] = null;
        }

        if ($item) {
            $item->update($data);

            if ($oldPhoto && array_key_exists('photo_path', $data)) {
                ImageUpload::delete($oldPhoto);
            }
        } else {
            $this->business->catalogItems()->create($data + ['position' => (int) $this->items->max('position') + 1]);
        }

        unset($this->items);
        Flux::modal('item-form')->close();
        $this->resetForm();
    }

    public function toggle(int $id): void
    {
        $item = $this->findItem($id);
        $item->update(['is_active' => ! $item->is_active]);
        unset($this->items);
    }

    /** Sobe ou desce um lugar na lista (é a ordem que os clientes veem). */
    public function move(int $id, int $direction): void
    {
        $items = $this->items->values()->all();
        $index = array_search($id, array_map(fn (CatalogItem $i) => $i->id, $items), true);
        $target = $index === false ? null : $index + ($direction < 0 ? -1 : 1);

        if ($target === null || ! isset($items[$target])) {
            return;
        }

        [$items[$index], $items[$target]] = [$items[$target], $items[$index]];

        foreach ($items as $position => $item) {
            $item->update(['position' => $position + 1]);
        }

        unset($this->items);
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $this->findItem($id)->id;
        Flux::modal('item-delete')->show();
    }

    public function delete(): void
    {
        if ($this->deletingId) {
            $this->findItem($this->deletingId)->delete();
        }

        $this->deletingId = null;
        unset($this->items);
        Flux::modal('item-delete')->close();
    }

    /** Só encontra artigos do próprio negócio. */
    private function findItem(int $id): CatalogItem
    {
        return $this->business->catalogItems()->findOrFail($id);
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'description', 'price', 'is_active', 'photo', 'removePhoto']);
        $this->resetValidation();
    }
}; ?>

@php($label = $this->business->catalogLabel())
@php($word = $label === 'Menu' ? 'prato' : 'artigo')
<div class="mx-auto w-full max-w-5xl">
    <x-page-header :title="$label" :subtitle="$label === 'Menu' ? 'O que serve e quanto custa. Aparece na sua página.' : 'O que vende ou faz, e quanto custa. Aparece na sua página.'">
        <flux:button variant="primary" icon="plus" wire:click="create">{{ $label === 'Menu' ? 'Novo prato' : 'Novo artigo' }}</flux:button>
    </x-page-header>

    @if (session('status'))
        <flux:callout icon="check-circle" color="teal" class="mb-6 animate-fade-in" :text="session('status')" />
    @endif

    @if ($this->items->isEmpty())
        <div class="card flex flex-col items-center px-6 py-16 text-center animate-fade-up">
            <div class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                <flux:icon.queue-list class="size-7" />
            </div>
            <flux:heading size="lg">O {{ mb_strtolower($label) }} está vazio</flux:heading>
            <flux:text class="mt-1 max-w-sm">Junte o que {{ $label === 'Menu' ? 'serve' : 'vende' }}, com preço e foto. É opcional, mas ajuda muito os clientes a decidirem.</flux:text>
            <flux:button variant="primary" icon="plus" class="mt-6" wire:click="create">{{ $label === 'Menu' ? 'Juntar o primeiro prato' : 'Juntar o primeiro artigo' }}</flux:button>
        </div>
    @else
        <div class="card divide-y divide-zinc-100 animate-fade-up dark:divide-zinc-800">
            @foreach ($this->items as $i => $item)
                <div wire:key="item-{{ $item->id }}" @class(['flex items-center gap-3 p-3 sm:gap-4 sm:p-4', 'opacity-60' => ! $item->is_active])>
                    <div class="flex flex-col">
                        <button type="button" wire:click="move({{ $item->id }}, -1)" @disabled($i === 0) class="rounded p-0.5 text-zinc-400 hover:text-zinc-700 disabled:opacity-30 dark:hover:text-zinc-200" aria-label="Subir"><flux:icon.chevron-up variant="micro" /></button>
                        <button type="button" wire:click="move({{ $item->id }}, 1)" @disabled($loop->last) class="rounded p-0.5 text-zinc-400 hover:text-zinc-700 disabled:opacity-30 dark:hover:text-zinc-200" aria-label="Descer"><flux:icon.chevron-down variant="micro" /></button>
                    </div>
                    <div class="size-14 shrink-0 overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-800">
                        @if ($item->photoUrl())
                            <img src="{{ $item->photoUrl() }}" alt="" class="size-full object-cover">
                        @else
                            <flux:icon.photo class="m-auto mt-4 size-6 text-zinc-300 dark:text-zinc-600" />
                        @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <span class="truncate font-semibold">{{ $item->name }}</span>
                            @unless ($item->is_active)
                                <flux:badge size="sm" color="zinc">Escondido</flux:badge>
                            @endunless
                        </div>
                        @if ($item->description)
                            <p class="truncate text-sm text-zinc-500">{{ $item->description }}</p>
                        @endif
                    </div>
                    <span class="shrink-0 font-bold text-brand-700 dark:text-brand-300">{{ $item->price !== null ? format_kz($item->price) : '' }}</span>
                    <div class="flex shrink-0 items-center">
                        <flux:button size="sm" variant="ghost" :icon="$item->is_active ? 'eye' : 'eye-slash'" wire:click="toggle({{ $item->id }})" :aria-label="$item->is_active ? 'Esconder' : 'Mostrar'" />
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $item->id }})" aria-label="Editar" />
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmDelete({{ $item->id }})" aria-label="Apagar" />
                    </div>
                </div>
            @endforeach
        </div>
        <flux:text class="mt-3 text-sm">Use as setas para mudar a ordem. O olho esconde um {{ $word }} sem o apagar (por exemplo, quando acaba).</flux:text>
    @endif

    {{-- Formulário --}}
    <flux:modal name="item-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Editar '.$word : ($label === 'Menu' ? 'Novo prato' : 'Novo artigo') }}</flux:heading>

            <flux:input wire:model="name" label="Nome" :placeholder="$label === 'Menu' ? 'Ex.: Muamba de galinha' : 'Ex.: Capa para telemóvel'" required />
            <flux:textarea wire:model="description" label="Descrição" rows="2" placeholder="Opcional" />
            <flux:input wire:model="price" label="Preço (Kz)" type="number" min="0" step="50" placeholder="Opcional" />

            <flux:field>
                <flux:label>Foto</flux:label>
                <div class="flex items-center gap-3">
                    @php($current = $editingId && ! $removePhoto ? $this->items->firstWhere('id', $editingId)?->photoUrl() : null)
                    @if ($photo)
                        <img src="{{ $photo->temporaryUrl() }}" alt="" class="size-16 rounded-xl object-cover">
                    @elseif ($current)
                        <img src="{{ $current }}" alt="" class="size-16 rounded-xl object-cover">
                    @endif
                    <input type="file" wire:model="photo" accept="image/*" class="block w-full text-sm text-zinc-600 file:mr-3 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:font-semibold file:text-zinc-800 hover:file:bg-zinc-200 dark:text-zinc-400 dark:file:bg-zinc-800 dark:file:text-zinc-200">
                </div>
                @if ($current && ! $photo)
                    <button type="button" wire:click="$set('removePhoto', true)" class="mt-1 text-left text-sm font-medium text-red-600 hover:underline">Tirar a foto</button>
                @endif
                <div wire:loading wire:target="photo" class="text-sm text-zinc-500">A enviar a foto…</div>
                <flux:error name="photo" />
            </flux:field>

            <flux:switch wire:model="is_active" label="Mostrar na página" align="left" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Confirmação de apagar --}}
    <flux:modal name="item-delete" class="w-full max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Apagar {{ $word }}?</flux:heading>
                <flux:text class="mt-2">Se só acabou por agora, esconda-o com o olho em vez de apagar.</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="delete">Apagar</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
