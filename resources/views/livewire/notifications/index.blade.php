<?php

use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/**
 * Notificações: todas as notificações da pessoa. Ligar o push e escolher o que toca no
 * telemóvel fica nas definições (/notificacoes/definicoes). Cada um vê a página no seu ambiente.
 */
new #[Title('Notificações')] class extends Component {
    use WithPagination;

    public function rendering($view): void
    {
        $view->layout(match (true) {
            auth()->user()->isClient() => 'components.layouts.client',
            (bool) auth()->user()->business => 'components.layouts.app',
            default => 'components.layouts.public',
        });
    }

    #[Computed]
    public function items()
    {
        return auth()->user()->appNotifications()->latest('id')->paginate(20);
    }

    public function markAllRead(): void
    {
        auth()->user()->appNotifications()->unread()->update(['read_at' => now()]);
        unset($this->items);
    }

    public function clearRead(): void
    {
        auth()->user()->appNotifications()->whereNotNull('read_at')->delete();
        unset($this->items);
    }
}; ?>

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">Notificações</flux:heading>
            <flux:text class="mt-1">Tudo o que acontece nas suas marcações{{ auth()->user()->isClient() ? '' : ' e no seu negócio' }}, num só lugar.</flux:text>
        </div>
        <div class="flex gap-2">
            <flux:button size="sm" variant="ghost" wire:click="markAllRead">Marcar todas como lidas</flux:button>
            <flux:button size="sm" variant="ghost" wire:click="clearRead" wire:confirm="Apagar as notificações já lidas?">Limpar lidas</flux:button>
            <flux:button size="sm" variant="ghost" icon="cog-6-tooth" :href="route('settings.notifications')" wire:navigate aria-label="Definições das notificações" title="Definições" />
        </div>
    </div>

    <div class="card overflow-hidden p-0">
        @forelse ($this->items as $n)
            @include('livewire.notifications.partials.item', ['n' => $n])
        @empty
            <div class="px-6 py-14 text-center text-zinc-500">
                <flux:icon.bell class="mx-auto mb-2 size-10 text-zinc-300" />
                Ainda não tem notificações.
            </div>
        @endforelse
    </div>

    {{ $this->items->links() }}
</div>
