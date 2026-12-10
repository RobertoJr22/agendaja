<?php

use App\Actions\HandleQueue;
use App\Models\QueueEntry;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/** A senha do cliente na fila: atualiza sozinha, mostra quantos faltam e o tempo de espera. */
new #[Layout('components.layouts.public')] #[Title('A sua vez na fila')] class extends Component {
    public string $token;

    #[Computed]
    public function entry(): QueueEntry
    {
        return QueueEntry::query()->where('token', $this->token)->with(['business', 'service'])->firstOrFail();
    }

    public function mount(): void
    {
        $this->entry; // 404 se a senha não existir
    }

    public function leave(HandleQueue $queue): void
    {
        $queue->leave($this->entry);
        unset($this->entry);
    }
}; ?>

@php($entry = $this->entry)
@php($queue = app(\App\Actions\HandleQueue::class))
@php($ahead = $queue->ahead($entry))

<div class="mx-auto max-w-md px-4 pb-16 pt-8 text-center" @if ($entry->isActive()) wire:poll.10s @endif>
    <a href="{{ url($entry->business->slug) }}" class="text-sm font-semibold text-brand-700 hover:underline dark:text-brand-300">{{ $entry->business->name }}</a>
    <div class="mt-1 text-xs text-zinc-500">{{ $entry->business->address }}</div>

    <div @class(['card mt-6 p-8', 'ring-4 ring-brand-500 animate-pulse' => $entry->isCalled()])>
        <div class="text-xs font-semibold uppercase tracking-wide text-zinc-500">A sua senha</div>
        <div class="mt-1 text-7xl font-extrabold tracking-tight">{{ $entry->number }}</div>

        @if ($entry->isCalled())
            <div class="mt-4 text-2xl font-extrabold text-brand-600">É a sua vez!</div>
            <p class="mt-1 text-zinc-600 dark:text-zinc-300">Dirija-se ao balcão.</p>
        @elseif ($entry->isWaiting())
            <div class="mt-6 grid grid-cols-2 gap-3">
                <div class="rounded-xl bg-zinc-100 p-3 dark:bg-zinc-800">
                    <div class="text-3xl font-extrabold">{{ $ahead }}</div>
                    <div class="text-xs text-zinc-500">{{ $ahead === 1 ? 'pessoa à frente' : 'pessoas à frente' }}</div>
                </div>
                <div class="rounded-xl bg-zinc-100 p-3 dark:bg-zinc-800">
                    <div class="text-3xl font-extrabold">~{{ $queue->waitMinutes($entry->business, $entry) }}</div>
                    <div class="text-xs text-zinc-500">minutos</div>
                </div>
            </div>
            <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-300">
                {{ $ahead <= \App\Actions\HandleQueue::SOON_AHEAD ? 'Está quase! Venha a caminho.' : 'Pode esperar onde quiser. Avisamos quando faltarem '.\App\Actions\HandleQueue::SOON_AHEAD.' pessoas.' }}
            </p>
        @else
            <div class="mt-4 text-lg font-semibold">{{ $entry->statusLabel() }}</div>
            <a href="{{ url($entry->business->slug) }}" class="mt-2 inline-block text-sm text-brand-700 hover:underline dark:text-brand-300">Voltar à página do negócio</a>
        @endif

        @if ($entry->service)
            <div class="mt-4 text-sm text-zinc-500">{{ $entry->service->name }} · {{ format_kz($entry->service->price) }}</div>
        @endif
    </div>

    @if ($entry->isWaiting())
        <p class="mt-4 text-xs text-zinc-500">Esta página atualiza sozinha.</p>
        <flux:button class="mt-4" variant="ghost" size="sm" wire:click="leave" wire:confirm="Sair da fila? Perde o seu lugar.">Sair da fila</flux:button>
    @endif
</div>
