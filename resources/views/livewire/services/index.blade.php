<?php

use App\Enums\ServiceLocation;
use App\Models\Service;
use Illuminate\Validation\Rule;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Serviços')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';
    public string $description = '';
    public int|string $duration_minutes = 30;
    public int|string $price = '';
    public bool $is_active = true;
    public string $location = 'on_site';

    public ?int $deletingId = null;

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function services()
    {
        return $this->business->services()->orderByDesc('is_active')->orderBy('name')->get();
    }

    public function create(): void
    {
        $this->resetForm();
        Flux::modal('service-form')->show();
    }

    public function edit(int $id): void
    {
        $service = $this->findService($id);

        $this->editingId = $service->id;
        $this->name = $service->name;
        $this->description = (string) $service->description;
        $this->duration_minutes = $service->duration_minutes;
        $this->price = (int) $service->price;
        $this->is_active = $service->is_active;
        $this->location = $service->location->value;
        $this->resetValidation();

        Flux::modal('service-form')->show();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:80', new \App\Rules\CleanContent],
            'description' => ['nullable', 'string', 'max:500', new \App\Rules\CleanContent],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:720', 'multiple_of:5'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'is_active' => ['boolean'],
            'location' => ['required', Rule::enum(ServiceLocation::class)],
        ], [
            'duration_minutes.multiple_of' => 'A duração deve ser em múltiplos de 5 minutos.',
        ], [
            'name' => 'nome',
            'description' => 'descrição',
            'duration_minutes' => 'duração',
            'price' => 'preço',
        ]);

        if ($this->editingId) {
            $this->findService($this->editingId)->update($validated);
        } else {
            $this->business->services()->create($validated);
        }

        unset($this->services);
        Flux::modal('service-form')->close();
        $this->resetForm();
    }

    public function toggle(int $id): void
    {
        $service = $this->findService($id);
        $service->update(['is_active' => ! $service->is_active]);
        unset($this->services);
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $this->findService($id)->id;
        Flux::modal('service-delete')->show();
    }

    public function delete(): void
    {
        if ($this->deletingId) {
            // As marcações antigas mantêm nome, duração e preço (guardados em booking_service).
            $this->findService($this->deletingId)->delete();
        }

        $this->deletingId = null;
        unset($this->services);
        Flux::modal('service-delete')->close();
    }

    /** Só encontra serviços do próprio negócio. */
    private function findService(int $id): Service
    {
        return $this->business->services()->findOrFail($id);
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'description', 'duration_minutes', 'price', 'is_active', 'location']);
        $this->resetValidation();
    }
}; ?>

<div class="mx-auto w-full max-w-5xl">
    <x-page-header title="Serviços" subtitle="O que oferece, quanto tempo demora e quanto custa.">
        <flux:button variant="primary" icon="plus" wire:click="create">Novo serviço</flux:button>
    </x-page-header>

    @if (session('status'))
        <flux:callout icon="check-circle" color="teal" class="mb-6 animate-fade-in" :text="session('status')" />
    @endif

    @if ($this->services->isEmpty())
        <div class="card flex flex-col items-center px-6 py-16 text-center animate-fade-up">
            <div class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                <flux:icon.scissors class="size-7" />
            </div>
            <flux:heading size="lg">Ainda não tem serviços</flux:heading>
            <flux:text class="mt-1 max-w-sm">Crie o primeiro serviço para que os clientes possam começar a marcar.</flux:text>
            <flux:button variant="primary" icon="plus" class="mt-6" wire:click="create">Criar primeiro serviço</flux:button>
        </div>
    @else
        <div class="stagger grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($this->services as $service)
                <div wire:key="service-{{ $service->id }}" @class(['card card-interactive flex flex-col p-5', 'opacity-60' => ! $service->is_active])>
                    <div class="mb-3 flex items-start justify-between gap-3">
                        <flux:heading size="lg" class="!font-bold leading-snug">{{ $service->name }}</flux:heading>
                        @unless ($service->is_active)
                            <flux:badge size="sm" color="zinc">Inativo</flux:badge>
                        @endunless
                    </div>

                    @if ($service->description)
                        <flux:text class="mb-4 line-clamp-2">{{ $service->description }}</flux:text>
                    @endif

                    <div class="mt-auto flex items-center gap-4 text-sm">
                        <span class="inline-flex items-center gap-1.5 text-zinc-600 dark:text-zinc-400">
                            <flux:icon.clock variant="micro" /> {{ format_duration($service->duration_minutes) }}
                        </span>
                        <span class="inline-flex items-center gap-1.5 text-zinc-600 dark:text-zinc-400" title="{{ $service->location->label() }}">
                            <flux:icon :name="$service->location->icon()" variant="micro" /> {{ $service->location->shortLabel() }}
                        </span>
                        <span class="ml-auto text-lg font-bold text-brand-700 dark:text-brand-300">{{ format_kz($service->price) }}</span>
                    </div>

                    <div class="mt-4 flex items-center gap-2 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                        <flux:switch wire:click="toggle({{ $service->id }})" :checked="$service->is_active" aria-label="Ativo" />
                        <span class="text-sm text-zinc-500">{{ $service->is_active ? 'Ativo' : 'Inativo' }}</span>
                        <flux:spacer />
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $service->id }})" aria-label="Editar" />
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmDelete({{ $service->id }})" aria-label="Apagar" />
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Formulário --}}
    <flux:modal name="service-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Editar serviço' : 'Novo serviço' }}</flux:heading>
                @if ($editingId)
                    <flux:text class="mt-1">Alterações de duração e preço valem só para marcações novas.</flux:text>
                @endif
            </div>

            <flux:input wire:model="name" label="Nome" placeholder="Ex.: Corte simples" required />
            <flux:textarea wire:model="description" label="Descrição" rows="2" placeholder="Opcional" />

            <div class="grid grid-cols-2 gap-4">
                <flux:select wire:model="duration_minutes" label="Duração">
                    @foreach ([10, 15, 20, 30, 40, 45, 50, 60, 75, 90, 105, 120, 150, 180, 240, 300, 360, 480] as $minutes)
                        <flux:select.option :value="$minutes">{{ format_duration($minutes) }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input wire:model="price" label="Preço (Kz)" type="number" min="0" step="50" placeholder="3000" required />
            </div>

            <flux:radio.group wire:model="location" label="Onde faz este serviço?" variant="cards" class="max-sm:flex-col">
                @foreach (ServiceLocation::cases() as $place)
                    <flux:radio :value="$place->value" :label="$place->shortLabel()" :icon="$place->icon()" />
                @endforeach
            </flux:radio.group>
            <flux:text class="!-mt-3 text-sm">Ao domicílio, valem as zonas, a taxa e o tempo de deslocação definidos em <a href="{{ route('business.settings') }}#domicilio" class="font-medium text-brand-700 underline dark:text-brand-300">Negócio</a>.</flux:text>

            <flux:switch wire:model="is_active" label="Disponível para marcação" align="left" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Confirmação de apagar --}}
    <flux:modal name="service-delete" class="w-full max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Apagar serviço?</flux:heading>
                <flux:text class="mt-2">As marcações já feitas não são afetadas. Se só quer deixar de oferecer este serviço por agora, desative-o em vez de apagar.</flux:text>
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
