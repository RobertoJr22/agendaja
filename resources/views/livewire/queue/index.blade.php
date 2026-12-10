<?php

use App\Actions\HandleQueue;
use App\Models\QueueEntry;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/** Fila virtual do dono: abrir e fechar, chamar o próximo, atendido / não apareceu, juntar quem chega. */
new #[Title('Fila')] class extends Component {
    public bool $open = false;
    public string $walkInName = '';
    public string $walkInService = '';

    public function mount(): void
    {
        $this->open = (bool) $this->business->queue_open;
    }

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function entries()
    {
        return $this->business->queueEntries()->active()->with('service')->orderBy('number')->get();
    }

    #[Computed]
    public function doneToday(): int
    {
        return $this->business->queueEntries()->where('status', QueueEntry::SERVED)->where('created_at', '>=', today())->count();
    }

    #[Computed]
    public function services()
    {
        return $this->business->services()->active()->orderBy('name')->get();
    }

    public function updatedOpen(HandleQueue $queue): void
    {
        $queue->setOpen($this->business, $this->open);
    }

    public function callNext(HandleQueue $queue): void
    {
        $queue->callNext($this->business);
        unset($this->entries);
    }

    public function call(int $id, HandleQueue $queue): void
    {
        $queue->call($this->entry($id));
        unset($this->entries);
    }

    public function served(int $id, HandleQueue $queue): void
    {
        $queue->finish($this->entry($id), QueueEntry::SERVED);
        unset($this->entries, $this->doneToday);
    }

    public function noShow(int $id, HandleQueue $queue): void
    {
        $queue->finish($this->entry($id), QueueEntry::NO_SHOW);
        unset($this->entries);
    }

    public function remove(int $id, HandleQueue $queue): void
    {
        $queue->leave($this->entry($id));
        unset($this->entries);
    }

    public function openWalkIn(): void
    {
        $this->reset(['walkInName', 'walkInService']);
        $this->resetValidation();
        Flux::modal('walk-in')->show();
    }

    public function addWalkIn(HandleQueue $queue): void
    {
        $this->validate(['walkInName' => 'required|string|max:80'], ['walkInName.required' => 'Escreva o nome.']);
        $queue->addWalkIn($this->business, $this->walkInName, $this->walkInService !== '' ? (int) $this->walkInService : null);
        Flux::modal('walk-in')->close();
        unset($this->entries);
    }

    private function entry(int $id): QueueEntry
    {
        return $this->business->queueEntries()->findOrFail($id);
    }
}; ?>

<div class="mx-auto w-full max-w-3xl space-y-6 p-4 sm:p-6 lg:p-8" wire:poll.15s>
    <div class="flex flex-wrap items-end justify-between gap-4 animate-fade-up">
        <div>
            <flux:heading size="xl" class="!font-extrabold">Fila</flux:heading>
            <flux:text class="mt-1 max-w-xl">Para quem chega sem marcação. Com a fila aberta, o cliente entra pela sua página, vê quantos estão à frente e quanto tempo falta, e recebe um aviso quando está quase e quando é chamado.</flux:text>
        </div>
    </div>

    <div class="card flex flex-wrap items-center justify-between gap-4 p-4">
        <flux:switch wire:model.live="open" :label="$open ? 'Fila aberta' : 'Fila fechada'" :description="$open ? 'Os clientes podem entrar pela sua página.' : 'Abra quando estiver a atender sem marcação.'" />
        <div class="flex gap-2">
            <flux:button icon="user-plus" wire:click="openWalkIn">Juntar à fila</flux:button>
            <flux:button variant="primary" icon="megaphone" wire:click="callNext" :disabled="! $this->entries->contains('status', 'waiting')">Chamar o próximo</flux:button>
        </div>
    </div>

    <div class="grid grid-cols-3 gap-3 text-center">
        <div class="card p-3"><div class="text-2xl font-extrabold">{{ $this->entries->where('status', 'waiting')->count() }}</div><div class="text-xs text-zinc-500">À espera</div></div>
        <div class="card p-3"><div class="text-2xl font-extrabold">{{ $this->entries->where('status', 'called')->count() }}</div><div class="text-xs text-zinc-500">Chamados</div></div>
        <div class="card p-3"><div class="text-2xl font-extrabold">{{ $this->doneToday }}</div><div class="text-xs text-zinc-500">Atendidos hoje</div></div>
    </div>

    @forelse ($this->entries as $entry)
        <div wire:key="q-{{ $entry->id }}" @class(['card flex flex-wrap items-center gap-3 p-4', 'ring-2 ring-brand-500' => $entry->isCalled()])>
            <span @class(['flex size-12 shrink-0 items-center justify-center rounded-xl text-lg font-extrabold',
                'bg-brand-600 text-white' => $entry->isCalled(), 'bg-zinc-100 dark:bg-zinc-800' => ! $entry->isCalled()])>{{ $entry->number }}</span>
            <div class="min-w-0 flex-1 text-sm">
                <div class="font-semibold">{{ $entry->name }} @if (! $entry->user_id)<span class="font-normal text-zinc-400">· balcão</span>@endif</div>
                <div class="text-zinc-500">{{ $entry->service?->name ?? 'Serviço por escolher' }} · {{ $entry->isCalled() ? 'chamado '.$entry->called_at->diffForHumans() : 'entrou '.$entry->created_at->diffForHumans() }}</div>
            </div>
            <div class="flex gap-1.5">
                @if ($entry->isCalled())
                    <flux:button size="sm" variant="primary" icon="check" wire:click="served({{ $entry->id }})">Atendido</flux:button>
                    <flux:button size="sm" variant="ghost" wire:click="noShow({{ $entry->id }})">Não apareceu</flux:button>
                @else
                    <flux:button size="sm" wire:click="call({{ $entry->id }})">Chamar</flux:button>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="remove({{ $entry->id }})" wire:confirm="Tirar {{ $entry->name }} da fila?" aria-label="Tirar da fila" />
                @endif
            </div>
        </div>
    @empty
        <div class="card px-6 py-12 text-center">
            <flux:icon.users class="mx-auto mb-3 size-8 text-zinc-400" />
            <flux:text>{{ $open ? 'Ninguém na fila. Quem entrar pela sua página aparece aqui.' : 'Abra a fila para os clientes entrarem pelo telemóvel.' }}</flux:text>
        </div>
    @endforelse

    <flux:modal name="walk-in" class="w-full max-w-md">
        <form wire:submit="addWalkIn" class="space-y-5">
            <flux:heading size="lg">Juntar à fila</flux:heading>
            <flux:input wire:model="walkInName" label="Nome" maxlength="80" autofocus />
            <flux:select wire:model="walkInService" label="Serviço (opcional)">
                <flux:select.option value="">—</flux:select.option>
                @foreach ($this->services as $service)
                    <flux:select.option :value="$service->id">{{ $service->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Juntar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
