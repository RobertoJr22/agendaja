<?php

use App\Actions\HandleQueue;
use App\Models\Business;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

/** Cartão «Fila ao vivo» na página do negócio: quantos estão à espera e o botão para entrar. */
new class extends Component {
    public Business $business;
    public string $service = '';
    public bool $choosing = false;

    #[Computed]
    public function mine()
    {
        $user = auth()->user();

        return $user?->isClient() ? $this->business->queueEntries()->active()->where('user_id', $user->id)->first() : null;
    }

    #[Computed]
    public function waiting(): int
    {
        return $this->business->queueEntries()->active()->where('status', 'waiting')->count();
    }

    public function start(): void
    {
        if (! auth()->check()) {
            session()->put('url.intended', url($this->business->slug));
            $this->redirectRoute('login', ['tipo' => 'client']);

            return;
        }

        $this->choosing = true;
    }

    public function join(HandleQueue $queue): void
    {
        try {
            $entry = $queue->join($this->business, auth()->user(), $this->service !== '' ? (int) $this->service : null);
        } catch (ValidationException $e) {
            $this->addError('queue', collect($e->errors())->flatten()->first());

            return;
        }

        $this->redirectRoute('queue.show', $entry->token);
    }
}; ?>

<div>
    @if ($this->mine)
        <a href="{{ route('queue.show', $this->mine->token) }}" class="mt-6 flex items-center gap-3 rounded-2xl bg-brand-600 p-4 text-white animate-fade-in">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-white/15 text-lg font-extrabold">{{ $this->mine->number }}</span>
            <span class="flex-1 text-sm"><span class="block font-semibold">Está na fila</span><span class="text-white/80">{{ $this->mine->isCalled() ? 'É a sua vez! Dirija-se ao balcão.' : 'Toque para ver quantos faltam.' }}</span></span>
            <flux:icon.chevron-right />
        </a>
    @elseif ($business->queue_open)
        <div class="card mt-6 p-4 ring-1 ring-brand-500/30 animate-fade-in">
            <div class="flex flex-wrap items-center gap-3">
                <span class="relative flex size-3"><span class="absolute inline-flex size-full animate-ping rounded-full bg-brand-400 opacity-75"></span><span class="relative inline-flex size-3 rounded-full bg-brand-500"></span></span>
                <div class="flex-1 text-sm">
                    <div class="font-semibold">Fila ao vivo</div>
                    <div class="text-zinc-500">
                        {{ $this->waiting === 0 ? 'Ninguém à espera' : $this->waiting.' '.($this->waiting === 1 ? 'pessoa' : 'pessoas').' à espera' }}
                        · cerca de {{ app(HandleQueue::class)->waitMinutes($business) }} min
                    </div>
                </div>
                @unless ($choosing)
                    <flux:button variant="primary" size="sm" icon="users" wire:click="start">Entrar na fila</flux:button>
                @endunless
            </div>

            @if ($choosing)
                <form wire:submit="join" class="mt-4 flex flex-wrap items-end gap-2">
                    <div class="min-w-48 flex-1">
                        <flux:select wire:model="service" label="O que vai fazer? (opcional)" size="sm">
                            <flux:select.option value="">Decido no local</flux:select.option>
                            @foreach ($business->services()->active()->orderBy('name')->get() as $s)
                                <flux:select.option :value="$s->id">{{ $s->name }} · {{ format_kz($s->price) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <flux:button type="submit" variant="primary" size="sm">Entrar</flux:button>
                </form>
            @endif
            <flux:error name="queue" />
        </div>
    @endif
</div>
