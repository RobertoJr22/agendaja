<?php

use App\Models\AdminLog;
use App\Models\PromoType;
use App\Models\Promotion;
use App\Notifications\PromotionRemoved;
use App\Support\Notify;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Promoções: os donos publicam sozinhos; a equipa acompanha, tira do ar o que não estiver bem
 * (com motivo, o dono é avisado) e prepara os modelos que os donos escolhem.
 */
new #[Layout('components.layouts.admin')] #[Title('Promoções · Administração')] class extends Component {
    #[Url(as: 'ver', except: 'ativas')]
    public string $tab = 'ativas'; // ativas | tipos

    public ?int $removeId = null;
    public string $removeReason = '';

    public ?int $typeEditId = null;
    public string $typeMechanic = 'limited';
    public string $typeName = '';
    public string $typeDescription = '';
    public string $typeExample = '';

    #[Computed]
    public function running()
    {
        return Promotion::query()->whereIn('status', ['active', 'paused'])->with('business', 'type')->latest()->limit(200)->get();
    }

    #[Computed]
    public function types()
    {
        return PromoType::query()->ordered()->withCount(['promotions as live_count' => fn ($q) => $q->live()])->get();
    }

    public function askRemove(int $id): void
    {
        $this->removeId = $id;
        $this->removeReason = '';
        $this->resetValidation();
        Flux::modal('remove')->show();
    }

    /** Tirar do ar: fica pausada com o motivo; o dono não a pode retomar. */
    public function remove(): void
    {
        $this->validate(['removeReason' => ['required', 'string', 'min:5', 'max:300']], ['removeReason.required' => 'Diga ao dono porquê.']);

        $p = Promotion::query()->with('business.owner')->findOrFail($this->removeId);
        $p->forceFill(['status' => 'paused', 'removed_reason' => trim($this->removeReason)])->save();
        AdminLog::record('promoção tirada do ar', $p->business->name, $p->title().' · '.$p->removed_reason);

        if ($p->business->owner) {
            Notify::send($p->business->owner, new PromotionRemoved($p));
        }

        Flux::modal('remove')->close();
        $this->reset('removeId', 'removeReason');
        unset($this->running, $this->types);
    }

    public function restore(int $id): void
    {
        $p = Promotion::query()->with('business')->findOrFail($id);
        $p->forceFill(['status' => 'active', 'removed_reason' => null])->save();
        AdminLog::record('promoção reposta', $p->business->name, $p->title());
        unset($this->running, $this->types);
    }

    public function editType(?int $id = null): void
    {
        $this->resetValidation();
        $type = $id ? PromoType::query()->findOrFail($id) : null;
        $this->typeEditId = $type?->id;
        $this->typeMechanic = $type->mechanic ?? 'limited';
        $this->typeName = (string) $type?->name;
        $this->typeDescription = (string) $type?->description;
        $this->typeExample = (string) $type?->example;
        Flux::modal('type-form')->show();
    }

    public function saveType(): void
    {
        $this->validate([
            'typeMechanic' => ['required', Rule::in(PromoType::TEMPLATE_MECHANICS)],
            'typeName' => ['required', 'string', 'max:60', new \App\Rules\CleanContent],
            'typeDescription' => ['required', 'string', 'max:200', new \App\Rules\CleanContent],
            'typeExample' => ['nullable', 'string', 'max:80', new \App\Rules\CleanContent],
        ]);

        $data = ['name' => trim($this->typeName), 'description' => trim($this->typeDescription), 'example' => trim($this->typeExample) ?: null];

        if ($this->typeEditId) {
            $type = PromoType::query()->findOrFail($this->typeEditId);
            $type->update($data); // a mecânica não muda: as promoções já feitas dependem dela
        } else {
            $type = PromoType::query()->create($data + ['mechanic' => $this->typeMechanic, 'is_active' => true, 'sort' => (int) PromoType::query()->max('sort') + 1]);
        }

        AdminLog::record($this->typeEditId ? 'modelo de promoção editado' : 'modelo de promoção criado', $type->name);
        Flux::modal('type-form')->close();
        unset($this->types);
    }

    public function toggleType(int $id): void
    {
        $type = PromoType::query()->findOrFail($id);
        $type->forceFill(['is_active' => ! $type->is_active])->save();
        AdminLog::record($type->is_active ? 'modelo de promoção mostrado' : 'modelo de promoção escondido', $type->name);
        unset($this->types);
    }
}; ?>

<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight">Promoções</h1>
        <p class="text-sm text-zinc-500">Os donos escolhem um modelo (ou criam a sua) e publicam logo. Aqui acompanha-se o que está no ar e preparam-se os modelos.</p>
    </div>

    <div class="flex gap-1 border-b border-zinc-200 dark:border-zinc-800">
        @foreach (['ativas' => 'No ar ('.$this->running->count().')', 'tipos' => 'Modelos'] as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" @class([
                'border-b-2 px-3 pb-2 text-sm font-semibold transition',
                'border-brand-600 text-brand-700 dark:text-brand-300' => $tab === $key,
                'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => $tab !== $key,
            ])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'ativas')
        @forelse ($this->running as $p)
            <div class="card flex flex-col gap-3 p-4 sm:flex-row sm:items-start" wire:key="run-{{ $p->id }}">
                @if ($p->imageUrl())
                    <img src="{{ $p->imageUrl() }}" alt="" class="size-16 shrink-0 rounded-lg object-cover">
                @endif
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ url($p->business->slug) }}" target="_blank" class="font-semibold hover:underline">{{ $p->business->name }}</a>
                        <flux:badge size="sm" :color="$p->removed_reason ? 'red' : $p->statusColor()">{{ $p->removed_reason ? 'Tirada do ar' : $p->statusLabel() }}</flux:badge>
                        <span class="text-xs text-zinc-500">{{ $p->kindLabel() }} · {{ $p->created_at->diffForHumans() }}</span>
                    </div>
                    <p class="mt-1 text-sm font-semibold">{{ $p->title() }}</p>
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $p->body() }}</p>
                    @if ($p->removed_reason)<p class="mt-1 text-xs text-red-600">Motivo: {{ $p->removed_reason }}</p>@endif
                </div>
                <div class="flex shrink-0 gap-1">
                    @if ($p->removed_reason)
                        <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" wire:click="restore({{ $p->id }})">Voltar a pôr</flux:button>
                    @else
                        <flux:button size="sm" variant="ghost" icon="no-symbol" wire:click="askRemove({{ $p->id }})">Tirar do ar</flux:button>
                    @endif
                </div>
            </div>
        @empty
            <div class="card p-8 text-center text-sm text-zinc-500">Ainda não há promoções no ar.</div>
        @endforelse
    @else
        <div class="flex justify-end">
            <flux:button size="sm" variant="primary" icon="plus" wire:click="editType">Novo modelo</flux:button>
        </div>
        @foreach ($this->types as $type)
            <div class="card flex items-start gap-3 p-4" wire:key="type-{{ $type->id }}">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-950/40 dark:text-brand-300"><flux:icon :name="$type->icon()" /></div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold">{{ $type->name }}</span>
                        <flux:badge size="sm">{{ $type->mechanicLabel() }}</flux:badge>
                        @unless ($type->is_active)<flux:badge size="sm" color="zinc">Escondido dos donos</flux:badge>@endunless
                    </div>
                    <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-400">{{ $type->description }}</p>
                    @if ($type->example)<p class="text-xs text-zinc-500">Ex.: {{ $type->example }}</p>@endif
                    <p class="mt-1 text-xs text-zinc-500">{{ $type->live_count }} no ar agora</p>
                </div>
                <div class="flex shrink-0 gap-1">
                    <flux:button size="sm" variant="ghost" icon="pencil" wire:click="editType({{ $type->id }})">Editar</flux:button>
                    <flux:button size="sm" variant="ghost" :icon="$type->is_active ? 'eye-slash' : 'eye'" wire:click="toggleType({{ $type->id }})">{{ $type->is_active ? 'Esconder' : 'Mostrar' }}</flux:button>
                </div>
            </div>
        @endforeach
        <p class="text-xs text-zinc-500">Os donos também podem «Criar a minha», fora dos modelos.</p>
    @endif

    <flux:modal name="remove" class="w-full max-w-md">
        <form wire:submit="remove" class="space-y-4">
            <flux:heading size="lg">Tirar do ar</flux:heading>
            <flux:text>O dono recebe o motivo e não a pode voltar a pôr sozinho.</flux:text>
            <flux:input wire:model="removeReason" label="Motivo" placeholder="Ex.: A oferta não corresponde ao preço real." />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Tirar do ar</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="type-form" class="w-full max-w-lg">
        <form wire:submit="saveType" class="space-y-4">
            <flux:heading size="lg">{{ $typeEditId ? 'Editar modelo' : 'Novo modelo de promoção' }}</flux:heading>
            @if ($typeEditId)
                <flux:text>Como funciona: <strong>{{ \App\Models\PromoType::MECHANICS[$typeMechanic][0] ?? '' }}</strong> (não se pode mudar).</flux:text>
            @else
                <flux:select wire:model="typeMechanic" label="Como funciona">
                    @foreach (\App\Models\PromoType::TEMPLATE_MECHANICS as $key)
                        <flux:select.option :value="$key">{{ \App\Models\PromoType::MECHANICS[$key][0] }} — {{ \App\Models\PromoType::MECHANICS[$key][1] }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <flux:input wire:model="typeName" label="Nome que o dono vê" maxlength="60" placeholder="Ex.: Promoção de Natal" />
            <flux:textarea wire:model="typeDescription" label="Explicação para o dono" rows="2" maxlength="200" />
            <flux:input wire:model="typeExample" label="Exemplo (opcional)" maxlength="80" placeholder="Ex.: 15% em todos os serviços" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
