<?php

use App\Models\AppNotification;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

/** O sininho no topo: número por ler e as últimas notificações. Atualiza sozinho de minuto a minuto. */
new class extends Component {
    /** «sidebar»: abre para cima e para a direita (barra lateral do dono no computador). */
    public string $place = 'top';

    #[Computed]
    public function unread(): int
    {
        return auth()->user()->appNotifications()->unread()->count();
    }

    #[Computed]
    public function latest()
    {
        return auth()->user()->appNotifications()->latest('id')->limit(8)->get();
    }

    public function markAllRead(): void
    {
        auth()->user()->appNotifications()->unread()->update(['read_at' => now()]);
        unset($this->unread, $this->latest);
    }
}; ?>

<div wire:poll.60s.visible x-data="{ open: false }" x-on:keydown.escape.window="open = false" class="relative">
        <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="relative flex size-10 items-center justify-center rounded-xl text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800" aria-label="Notificações{{ $this->unread ? ' ('.$this->unread.' por ler)' : '' }}">
            <flux:icon.bell class="size-5" />
            @if ($this->unread)
                <span class="absolute right-1 top-1 flex min-w-[18px] items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold leading-[18px] text-white">{{ $this->unread > 9 ? '9+' : $this->unread }}</span>
            @endif
        </button>

        <div x-show="open" x-cloak x-transition.origin.top.right x-on:click.outside="open = false"
            @class([
                'z-50 overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-xl dark:border-zinc-700 dark:bg-zinc-900',
                'fixed inset-x-2 top-16 sm:absolute sm:inset-x-auto sm:right-0 sm:top-12 sm:w-[22rem]' => $place !== 'sidebar',
                'absolute bottom-12 left-0 w-[22rem]' => $place === 'sidebar',
            ])>
            <div class="flex items-center justify-between border-b border-zinc-100 px-4 py-3 dark:border-zinc-800">
                <span class="font-bold">Notificações</span>
                @if ($this->unread)
                    <button type="button" wire:click="markAllRead" class="text-xs font-semibold text-brand-600 hover:underline">Marcar todas como lidas</button>
                @endif
            </div>

            <div class="max-h-[60vh] overflow-y-auto">
                @forelse ($this->latest as $n)
                    @include('livewire.notifications.partials.item', ['n' => $n])
                @empty
                    <div class="px-4 py-10 text-center text-sm text-zinc-500">
                        <flux:icon.bell class="mx-auto mb-2 size-8 text-zinc-300" />
                        Ainda não tem notificações.
                    </div>
                @endforelse
            </div>

            <a href="{{ route('notifications.index') }}" wire:navigate class="block border-t border-zinc-100 px-4 py-3 text-center text-sm font-semibold text-brand-600 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800/50">Ver todas e definições</a>
        </div>
</div>
