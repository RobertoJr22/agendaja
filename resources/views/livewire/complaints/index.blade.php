<?php

use App\Actions\HandleComplaint;
use App\Enums\ComplaintStatus;
use App\Models\Complaint;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Title('Reclamações')] class extends Component {
    use WithPagination;

    #[Url(except: 'open')]
    public string $filter = 'open';

    #[Url(as: 'prof', except: '')]
    public string $staffFilter = '';

    // Responder
    public ?int $replyingId = null;
    public string $reply = '';
    public bool $resolve = true;

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function complaints()
    {
        return $this->business->complaints()
            ->with(['booking.customer', 'booking.items', 'staffMember'])
            ->when($this->filter !== 'all', fn ($q) => $q->where('status', $this->filter))
            ->when($this->staffFilter !== '', fn ($q) => $q->where('staff_member_id', (int) $this->staffFilter))
            ->orderByRaw("case when status = 'open' then 0 else 1 end")
            ->latest()
            ->paginate(10);
    }

    #[Computed]
    public function counts(): array
    {
        $query = $this->business->complaints()
            ->when($this->staffFilter !== '', fn ($q) => $q->where('staff_member_id', (int) $this->staffFilter));

        return [
            'open' => (clone $query)->where('status', ComplaintStatus::Open)->count(),
            'resolved' => (clone $query)->where('status', ComplaintStatus::Resolved)->count(),
            'all' => (clone $query)->count(),
        ];
    }

    /** Profissionais que já receberam reclamações (para o filtro). */
    #[Computed]
    public function staff()
    {
        return $this->business->staffMembers()->has('complaints')->withCount('complaints')->ordered()->get();
    }

    #[Computed]
    public function replying(): ?Complaint
    {
        return $this->replyingId ? $this->find($this->replyingId)->load('booking.customer') : null;
    }

    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, ['open', 'resolved', 'all'], true) ? $filter : 'open';
        $this->resetPage();
    }

    public function filterStaff(string $id): void
    {
        $this->staffFilter = $this->staffFilter === $id ? '' : $id;
        $this->resetPage();
    }

    public function openReply(int $id): void
    {
        $complaint = $this->find($id);

        $this->replyingId = $complaint->id;
        $this->reply = $complaint->reply ?? '';
        $this->resolve = true;
        $this->resetValidation();

        Flux::modal('complaint-reply')->show();
    }

    public function sendReply(HandleComplaint $action): void
    {
        $complaint = $this->find($this->replyingId);
        $action->reply($complaint, $this->reply, $this->resolve);

        Flux::modal('complaint-reply')->close();
        Flux::toast(
            text: $complaint->booking->customer->email ? 'O cliente vai receber a resposta por email.' : 'O cliente não tem email: vê a resposta no link da marcação.',
            heading: 'Resposta enviada',
            variant: 'success',
        );

        $this->reset(['replyingId', 'reply']);
        unset($this->complaints, $this->counts);
    }

    public function resolve(int $id, HandleComplaint $action): void
    {
        $action->resolve($this->find($id));
        unset($this->complaints, $this->counts);
    }

    public function reopen(int $id, HandleComplaint $action): void
    {
        $action->reopen($this->find($id));
        unset($this->complaints, $this->counts);
    }

    private function find(?int $id): Complaint
    {
        return $this->business->complaints()->findOrFail($id);
    }
}; ?>

@php($filters = ['open' => 'Abertas', 'resolved' => 'Resolvidas', 'all' => 'Todas'])

<div class="mx-auto w-full max-w-4xl">
    <x-page-header title="Reclamações" subtitle="Reclamações privadas dos clientes. Só você as vê: não são públicas e os profissionais não têm acesso." />

    <div class="mb-6 flex flex-col gap-3">
        <div class="flex flex-wrap gap-1.5">
            @foreach ($filters as $key => $label)
                <button type="button" wire:click="setFilter('{{ $key }}')" wire:key="f-{{ $key }}" @class([
                    'inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-medium transition',
                    'bg-brand-600 text-white shadow-sm' => $filter === $key,
                    'bg-white text-zinc-600 ring-1 ring-zinc-200 hover:bg-zinc-50 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-zinc-700' => $filter !== $key,
                ])>
                    {{ $label }}
                    <span @class(['rounded-full px-1.5 text-xs', 'bg-white/20' => $filter === $key, 'bg-zinc-100 dark:bg-zinc-800' => $filter !== $key])>{{ $this->counts[$key] }}</span>
                </button>
            @endforeach
        </div>

        @if ($this->staff->isNotEmpty())
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="mr-1 text-sm text-zinc-500">Profissional:</span>
                @foreach ($this->staff as $member)
                    <button type="button" wire:click="filterStaff('{{ $member->id }}')" wire:key="sf-{{ $member->id }}" @class([
                        'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm transition',
                        'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' => $staffFilter === (string) $member->id,
                        'bg-white text-zinc-600 ring-1 ring-zinc-200 hover:bg-zinc-50 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-zinc-700' => $staffFilter !== (string) $member->id,
                    ])>
                        <span class="size-2 rounded-full {{ $member->colorClasses() }}"></span>
                        {{ $member->firstName() }}
                        <span class="text-xs opacity-70">{{ $member->complaints_count }}</span>
                    </button>
                @endforeach
            </div>
        @endif
    </div>

    @if ($this->complaints->isEmpty())
        <div class="card flex flex-col items-center px-6 py-16 text-center animate-fade-up">
            <div class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                <flux:icon.face-smile class="size-7" />
            </div>
            <flux:heading size="lg">{{ $filter === 'open' ? 'Nenhuma reclamação por resolver' : 'Sem reclamações' }}</flux:heading>
            <flux:text class="mt-1 max-w-sm">
                Depois de uma marcação concluída, o cliente tem {{ HandleComplaint::DAYS_TO_COMPLAIN }} dias para reclamar no link privado da marcação.
            </flux:text>
        </div>
    @else
        <div class="stagger space-y-3">
            @foreach ($this->complaints as $complaint)
                @php($booking = $complaint->booking)
                <article wire:key="complaint-{{ $complaint->id }}" class="card p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold">{{ $booking->customer->name }}</span>
                                <a href="tel:{{ $booking->customer->phone }}" class="text-sm text-zinc-500 hover:text-brand-600">{{ $booking->customer->phone }}</a>
                            </div>
                            <div class="mt-0.5 text-sm text-zinc-500">
                                <span class="font-mono">{{ $booking->code }}</span>
                                · {{ $booking->starts_at->translatedFormat('j M') }}, {{ $booking->starts_at->format('H:i') }}
                                · {{ $booking->items->pluck('name')->join(' + ') }}
                            </div>
                        </div>
                        <flux:badge size="sm" :color="$complaint->isOpen() ? 'amber' : 'teal'">{{ $complaint->status->label() }}</flux:badge>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                        <span class="rounded-full bg-zinc-100 px-2.5 py-0.5 font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">Sobre: {{ $complaint->about->label() }}</span>
                        @if ($complaint->staffMember)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-0.5 font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                                <span class="size-2 rounded-full {{ $complaint->staffMember->colorClasses() }}"></span>
                                Atendido por {{ $complaint->staffMember->name }}
                            </span>
                        @endif
                        <span class="text-zinc-400">{{ $complaint->created_at->diffForHumans() }}</span>
                    </div>

                    <p class="mt-3 whitespace-pre-line text-sm">{{ $complaint->body }}</p>

                    @if ($complaint->reply)
                        <div class="mt-3 rounded-xl border-l-2 border-brand-500 bg-zinc-50 py-2.5 pl-3.5 pr-3 text-sm dark:bg-zinc-800/50">
                            <div class="mb-0.5 text-xs font-semibold text-zinc-500">A sua resposta · {{ $complaint->replied_at->format('d/m H:i') }}</div>
                            <p class="whitespace-pre-line">{{ $complaint->reply }}</p>
                        </div>
                    @endif

                    <div class="mt-4 flex flex-wrap justify-end gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                        @if ($complaint->isOpen())
                            <flux:button size="sm" variant="ghost" icon="check" wire:click="resolve({{ $complaint->id }})">Marcar resolvida</flux:button>
                        @else
                            <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" wire:click="reopen({{ $complaint->id }})">Reabrir</flux:button>
                        @endif
                        <flux:button size="sm" :variant="$complaint->reply ? 'filled' : 'primary'" icon="chat-bubble-left-ellipsis" wire:click="openReply({{ $complaint->id }})">
                            {{ $complaint->reply ? 'Responder de novo' : 'Responder' }}
                        </flux:button>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="mt-6">{{ $this->complaints->links() }}</div>
    @endif

    {{-- Responder --}}
    <flux:modal name="complaint-reply" class="w-full max-w-lg">
        @if ($this->replying)
            <form wire:submit="sendReply" class="space-y-5">
                <div>
                    <flux:heading size="lg">Responder a {{ $this->replying->booking->customer->name }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ $this->replying->booking->customer->email ? 'A resposta vai por email e fica no link da marcação.' : 'O cliente não tem email: a resposta fica no link da marcação.' }}
                    </flux:text>
                </div>

                <div class="rounded-xl bg-zinc-50 p-3 text-sm text-zinc-600 dark:bg-zinc-800/50 dark:text-zinc-300">
                    “{{ str($this->replying->body)->limit(220) }}”
                </div>

                <flux:textarea wire:model="reply" label="Resposta" rows="5" maxlength="{{ HandleComplaint::MAX_LENGTH }}" placeholder="Peça desculpa, explique o que aconteceu e o que vai fazer." />
                <flux:error name="reply" />

                <flux:checkbox wire:model="resolve" label="Marcar como resolvida" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Enviar resposta</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
