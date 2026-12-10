<?php

use App\Actions\HandleReview;
use App\Models\Review;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/** Avaliações públicas dos clientes (HandleReview): o dono vê e responde. */
new #[Title('Avaliações')] class extends Component {
    use WithPagination;

    #[Url(as: 'filtro')]
    public string $filter = '';

    public ?int $replyingId = null;

    public string $reply = '';

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function summary(): array
    {
        $counts = $this->business->reviews()->selectRaw('rating, count(*) as n')->groupBy('rating')->pluck('n', 'rating');

        return ['rating' => $this->business->rating(), 'counts' => $counts, 'unanswered' => $this->business->reviews()->whereNull('reply')->count()];
    }

    #[Computed]
    public function reviews()
    {
        return $this->business->reviews()
            ->with(['customer', 'booking'])
            ->when($this->filter === 'sem-resposta', fn ($q) => $q->whereNull('reply'))
            ->when($this->filter === 'baixas', fn ($q) => $q->where('rating', '<=', 3))
            ->latest()
            ->paginate(20);
    }

    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, ['sem-resposta', 'baixas'], true) ? $filter : '';
        $this->resetPage();
    }

    public function startReply(int $id): void
    {
        $review = $this->find($id);
        $this->replyingId = $review->id;
        $this->reply = (string) $review->reply;
        $this->resetValidation();
    }

    public function saveReply(HandleReview $action): void
    {
        $action->reply($this->find($this->replyingId), $this->reply);
        $this->replyingId = null;
        $this->reply = '';
        unset($this->reviews, $this->summary);
    }

    private function find(?int $id): Review
    {
        return $this->business->reviews()->findOrFail($id);
    }
}; ?>

<div class="mx-auto w-full max-w-3xl space-y-6 p-4 sm:p-6 lg:p-8">
    <div class="animate-fade-up">
        <flux:heading size="xl" class="!font-extrabold">Avaliações</flux:heading>
        <flux:text class="mt-1">Só os clientes atendidos podem avaliar. As avaliações aparecem na sua página e no Explorar. Não se apagam, mas pode responder: os clientes leem as respostas.</flux:text>
    </div>

    @php($s = $this->summary)
    <div class="card grid gap-5 p-5 sm:grid-cols-[auto_1fr] animate-fade-up">
        <div class="text-center sm:pr-6">
            <div class="text-5xl font-extrabold">{{ $s['rating']['avg'] !== null ? number_format($s['rating']['avg'], 1, ',', '') : '–' }}</div>
            <x-stars :rating="$s['rating']['avg'] ?? 0" class="mt-1" />
            <div class="mt-1 text-sm text-zinc-500">{{ $s['rating']['count'] }} {{ $s['rating']['count'] === 1 ? 'avaliação' : 'avaliações' }}</div>
        </div>
        <div class="space-y-1.5">
            @foreach ([5, 4, 3, 2, 1] as $n)
                @php($n_count = (int) ($s['counts'][$n] ?? 0))
                <div class="flex items-center gap-2 text-sm">
                    <span class="w-3 text-zinc-500">{{ $n }}</span>
                    <flux:icon.star variant="micro" class="text-amber-400" />
                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                        <div class="h-full rounded-full bg-amber-400" style="width: {{ $s['rating']['count'] ? $n_count / $s['rating']['count'] * 100 : 0 }}%"></div>
                    </div>
                    <span class="w-6 text-right text-zinc-500">{{ $n_count }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach (['' => 'Todas', 'sem-resposta' => 'Sem resposta ('.$s['unanswered'].')', 'baixas' => '3 estrelas ou menos'] as $key => $label)
            <flux:button size="sm" :variant="$filter === $key ? 'primary' : 'filled'" wire:click="setFilter('{{ $key }}')">{{ $label }}</flux:button>
        @endforeach
    </div>

    <div class="space-y-3">
        @forelse ($this->reviews as $review)
            <div wire:key="review-{{ $review->id }}" class="card p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="font-semibold">{{ $review->customer->name }}</span>
                        <span class="text-sm text-zinc-500"> · {{ $review->booking?->summary() }}</span>
                    </div>
                    <div class="flex items-center gap-2 text-xs text-zinc-500"><x-stars :rating="$review->rating" /> {{ $review->created_at->translatedFormat('j M Y') }}</div>
                </div>
                @if ($review->comment)
                    <p class="mt-2 whitespace-pre-line text-sm">{{ $review->comment }}</p>
                @endif

                @if ($replyingId === $review->id)
                    <form wire:submit="saveReply" class="mt-3 space-y-2">
                        <flux:textarea wire:model="reply" rows="3" maxlength="{{ HandleReview::MAX_LENGTH }}" placeholder="Agradeça ou explique o que vai melhorar. A resposta é pública." />
                        <flux:error name="reply" />
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" wire:click="$set('replyingId', null)">Cancelar</flux:button>
                            <flux:button size="sm" type="submit" variant="primary">Publicar resposta</flux:button>
                        </div>
                    </form>
                @elseif ($review->reply)
                    <div class="mt-3 rounded-xl bg-zinc-50 p-3 text-sm dark:bg-zinc-800/50">
                        <div class="mb-1 flex items-center justify-between text-xs font-semibold text-zinc-500">
                            <span>A sua resposta</span>
                            <button type="button" wire:click="startReply({{ $review->id }})" class="hover:text-brand-600">Editar</button>
                        </div>
                        <p class="whitespace-pre-line">{{ $review->reply }}</p>
                    </div>
                @else
                    <flux:button size="sm" icon="chat-bubble-left" class="mt-3" wire:click="startReply({{ $review->id }})">Responder</flux:button>
                @endif
            </div>
        @empty
            <div class="card p-8 text-center text-sm text-zinc-500">
                {{ $filter ? 'Nenhuma avaliação neste filtro.' : 'Ainda não há avaliações. Depois de cada atendimento, o cliente recebe um pedido para avaliar.' }}
            </div>
        @endforelse
    </div>

    {{ $this->reviews->links() }}
</div>
