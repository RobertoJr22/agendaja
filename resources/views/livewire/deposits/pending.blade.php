<?php

use App\Actions\HandleDeposit;
use App\Enums\BookingStatus;
use App\Models\Booking;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

/**
 * Sinais à espera do dono (no topo de Marcações e Reservas): comprovativos para
 * confirmar e sinais para devolver, de qualquer dia. App\Actions\HandleDeposit.
 */
new class extends Component {
    #[Computed]
    public function items()
    {
        return auth()->user()->business->bookings()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereIn('deposit_status', ['awaiting', 'sent'])->where('status', BookingStatus::Confirmed))
                ->orWhere('deposit_status', 'to_refund'))
            ->with(['customer', 'business'])
            ->orderByRaw("case deposit_status when 'sent' then 0 when 'to_refund' then 1 else 2 end")
            ->orderBy('starts_at')
            ->limit(30)
            ->get();
    }

    public function accept(int $id, HandleDeposit $deposits): void
    {
        $deposits->accept($this->find($id));
        $this->changed();
    }

    public function reject(int $id, HandleDeposit $deposits): void
    {
        $deposits->reject($this->find($id));
        $this->changed();
    }

    public function refunded(int $id, HandleDeposit $deposits): void
    {
        $deposits->refunded($this->find($id));
        $this->changed();
    }

    /** Só encontra marcações do próprio negócio. */
    private function find(int $id): Booking
    {
        return auth()->user()->business->bookings()->with(['business.owner', 'customer', 'user'])->findOrFail($id);
    }

    private function changed(): void
    {
        unset($this->items);
        $this->dispatch('deposit-changed');
    }
}; ?>

<div>
    @if ($this->items->isNotEmpty())
        <section class="card mb-6 overflow-hidden animate-fade-up" id="sinais">
            <div class="flex items-center gap-2 border-b border-zinc-100 px-4 py-3 dark:border-zinc-800">
                <flux:icon.banknotes variant="mini" class="text-highlight-500" />
                <h2 class="font-bold">Sinais</h2>
                <span class="text-sm text-zinc-500">· {{ $this->items->count() }}</span>
            </div>

            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($this->items as $b)
                    <li wire:key="dep-{{ $b->id }}" class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                        <div class="min-w-0 flex-1 text-sm">
                            <div class="font-semibold">
                                {{ $b->customer->name }} · {{ format_kz($b->deposit_amount) }}
                                <span class="ml-1 font-mono text-xs font-normal text-zinc-400">{{ $b->code }}</span>
                            </div>
                            <div class="text-zinc-500">
                                {{ ucfirst($b->word()) }} de {{ $b->isStay() ? $b->timeLine() : $b->starts_at->translatedFormat('D, j/n \à\s H:i') }}
                                @if ($b->status === BookingStatus::Cancelled) · cancelada @endif
                            </div>
                            <div @class(['mt-0.5 font-medium', 'text-highlight-600 dark:text-highlight-400' => $b->deposit_status !== 'awaiting', 'text-zinc-500' => $b->deposit_status === 'awaiting'])>
                                @switch ($b->deposit_status)
                                    @case('sent')
                                        Enviou o comprovativo. Veja se o dinheiro chegou à sua conta.
                                        @break
                                    @case('to_refund')
                                        Tem de devolver o sinal{{ $b->deposit_refund_to ? ' para '.$b->deposit_refund_to : '' }}.
                                        @unless ($b->deposit_refund_to) <span class="font-normal text-zinc-500">O cliente ainda não disse para onde.</span> @endunless
                                        @break
                                    @default
                                        À espera do pagamento até {{ $b->deposit_due_at->isToday() ? 'às '.$b->deposit_due_at->format('H:i') : $b->deposit_due_at->translatedFormat('j/n \à\s H:i') }}.
                                @endswitch
                            </div>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            @if ($proof = $b->depositProofUrl())
                                <flux:button size="sm" icon="document-text" :href="$proof" target="_blank">Comprovativo</flux:button>
                            @endif
                            @if ($b->deposit_status === 'to_refund')
                                <flux:button size="sm" variant="primary" icon="check" wire:click="refunded({{ $b->id }})"
                                    wire:confirm="Confirma que já devolveu {{ format_kz($b->deposit_amount) }} a {{ $b->customer->name }}?">Já devolvi</flux:button>
                            @else
                                <flux:button size="sm" variant="primary" icon="check" wire:click="accept({{ $b->id }})">Sinal recebido</flux:button>
                                @if ($b->deposit_status === 'sent')
                                    <flux:button size="sm" variant="ghost" wire:click="reject({{ $b->id }})"
                                        wire:confirm="O dinheiro não chegou? A {{ $b->word() }} vai ser cancelada e o cliente é avisado.">Não recebi</flux:button>
                                @endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
