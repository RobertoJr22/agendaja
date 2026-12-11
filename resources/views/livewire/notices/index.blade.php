<?php

use App\Models\BusinessNotice;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/** Avisos da equipa do AgendaJá para este negócio. O dono lê e confirma; não responde. */
new #[Layout('components.layouts.app')] #[Title('Avisos do AgendaJá')] class extends Component {
    #[Computed]
    public function notices()
    {
        return auth()->user()->business->notices()->get();
    }

    public function acknowledge(int $id): void
    {
        $notice = BusinessNotice::query()->where('business_id', auth()->user()->business->id)->findOrFail($id);

        if (! $notice->read_at) {
            $notice->forceFill(['read_at' => now()])->save();
        }

        unset($this->notices);
        $this->redirectRoute('notices.index', navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl">Avisos do AgendaJá</flux:heading>
        <flux:text class="mt-1">Mensagens da equipa do AgendaJá sobre o seu negócio. Leia com atenção e carregue em «Li e compreendi». Se não concordar, use <a href="{{ route('report', ['assunto' => 'appeal']) }}" class="font-semibold underline">Reportar um problema</a>.</flux:text>
    </div>

    @forelse ($this->notices as $n)
        <div wire:key="notice-{{ $n->id }}" @class([
            'card p-5',
            'ring-2 ring-red-400' => ! $n->read_at && $n->level === 'final',
            'ring-2 ring-amber-400' => ! $n->read_at && $n->level === 'warning',
            'ring-2 ring-blue-400' => ! $n->read_at && $n->level === 'info',
        ])>
            <div class="flex flex-wrap items-center gap-2">
                <flux:badge size="sm" :color="$n->color()">{{ $n->levelLabel() }}</flux:badge>
                <span class="text-sm text-zinc-500">{{ $n->created_at->format('d/m/Y H:i') }}</span>
                @if ($n->read_at)
                    <span class="ml-auto text-xs text-zinc-500">Lido em {{ $n->read_at->format('d/m/Y') }}</span>
                @endif
            </div>
            <p class="mt-3 whitespace-pre-line">{{ $n->body }}</p>
            @if ($n->level === 'final')
                <p class="mt-2 text-sm font-semibold text-red-700 dark:text-red-300">Se a situação se repetir, o negócio pode ser suspenso e deixar de aparecer aos clientes.</p>
            @endif
            @unless ($n->read_at)
                <flux:button class="mt-4" variant="primary" size="sm" icon="check" wire:click="acknowledge({{ $n->id }})">Li e compreendi</flux:button>
            @endunless
        </div>
    @empty
        <div class="card px-6 py-12 text-center text-zinc-500">Não tem avisos. Continue o bom trabalho!</div>
    @endforelse
</div>
