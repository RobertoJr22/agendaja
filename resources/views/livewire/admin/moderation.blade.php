<?php

use App\Models\AdminLog;
use App\Models\Deal;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\Review;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Moderação: publicações denunciadas (manter ou apagar), avaliações (apagar as abusivas)
 * e novidades ativas (terminar as impróprias).
 */
new #[Layout('components.layouts.admin')] #[Title('Moderação · Administração')] class extends Component {
    #[Url(as: 'ver', except: 'denuncias')]
    public string $tab = 'denuncias';   // denuncias | comentarios | avaliacoes | novidades

    #[Computed]
    public function reported()
    {
        return Post::query()->where('reports_count', '>', 0)->whereNull('moderated_at')
            ->with(['photos', 'business', 'reports'])->orderByDesc('reports_count')->latest()->get();
    }

    #[Computed]
    public function reportedComments()
    {
        return PostComment::query()->where('reports_count', '>', 0)->whereNull('moderated_at')
            ->with(['user', 'post.business', 'reports'])->orderByDesc('reports_count')->latest()->get();
    }

    /** O comentário está bem: volta a aparecer e as denúncias são apagadas. */
    public function keepComment(int $id): void
    {
        $c = PostComment::query()->with('post.business')->findOrFail($id);
        $c->reports()->delete();
        if ($c->hidden_at) {
            $c->post->increment('comments_count');
        }
        $c->forceFill(['hidden_at' => null, 'reports_count' => 0, 'moderated_at' => now()])->save();
        AdminLog::record('manteve comentário', $c->post->business->name.' #'.$c->post_id);
        unset($this->reportedComments);
    }

    public function deleteComment(int $id): void
    {
        $c = PostComment::query()->with('post.business')->findOrFail($id);
        AdminLog::record('apagou comentário', $c->post->business->name.' #'.$c->post_id, $c->body);
        if (! $c->hidden_at && $c->post->comments_count > 0) {
            $c->post->decrement('comments_count');
        }
        $c->delete();
        unset($this->reportedComments);
    }

    #[Computed]
    public function reviews()
    {
        return Review::query()->with(['business', 'customer'])
            ->orderByRaw('case when rating <= 2 then 0 else 1 end')->latest()->limit(50)->get();
    }

    #[Computed]
    public function deals()
    {
        return Deal::query()->active()->with(['business', 'service'])->latest()->get();
    }

    /** A publicação está bem: volta a aparecer e as denúncias são apagadas. */
    public function keep(int $id): void
    {
        $post = Post::query()->findOrFail($id);
        $post->reports()->delete();
        $post->forceFill(['hidden_at' => null, 'reports_count' => 0, 'moderated_at' => now()])->save();
        AdminLog::record('manteve publicação', $post->business->name.' #'.$post->id);
        unset($this->reported);
    }

    public function deletePost(int $id): void
    {
        $post = Post::query()->with('business')->findOrFail($id);
        AdminLog::record('apagou publicação', $post->business->name.' #'.$post->id, $post->caption);
        \App\Support\Alerts::postRemoved($post);
        $post->delete();
        unset($this->reported);
    }

    public function deleteReview(int $id): void
    {
        $review = Review::query()->with(['business', 'booking.user'])->findOrFail($id);
        AdminLog::record('apagou avaliação', $review->business->name.' ★'.$review->rating, $review->comment);
        \App\Support\Alerts::reviewRemoved($review);
        $review->delete();
        \Illuminate\Support\Facades\Cache::forget('badges:'.$review->business_id);
        unset($this->reviews);
    }

    public function endDeal(int $id): void
    {
        $deal = Deal::query()->with('business')->findOrFail($id);
        $deal->forceFill(['expires_at' => now()])->save();
        AdminLog::record('terminou novidade', $deal->business->name, $deal->headline());
        unset($this->deals);
    }
}; ?>

<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight">Moderação</h1>
        <p class="text-sm text-zinc-500">Com {{ Post::REPORTS_TO_HIDE }} denúncias uma publicação (ou {{ PostComment::REPORTS_TO_HIDE }}, um comentário) esconde-se sozinha até ser revista aqui.</p>
    </div>

    <div class="flex gap-1 overflow-x-auto rounded-xl bg-zinc-100 p-1 text-sm font-semibold dark:bg-zinc-800">
        @foreach (['denuncias' => 'Publicações ('.$this->reported->count().')', 'comentarios' => 'Comentários ('.$this->reportedComments->count().')', 'avaliacoes' => 'Avaliações', 'novidades' => 'Novidades ativas ('.$this->deals->count().')'] as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" @class([
                'flex-1 shrink-0 whitespace-nowrap rounded-lg px-3 py-2 transition',
                'bg-white text-brand-700 shadow-sm dark:bg-zinc-900 dark:text-brand-300' => $tab === $key,
                'text-zinc-600 dark:text-zinc-400' => $tab !== $key,
            ])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'denuncias')
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($this->reported as $post)
                <div wire:key="rp-{{ $post->id }}" class="card overflow-hidden">
                    <div class="flex snap-x gap-1 overflow-x-auto bg-zinc-100 dark:bg-zinc-800">
                        @foreach ($post->photos as $photo)
                            <a href="{{ $photo->url() }}" target="_blank" class="aspect-square w-full shrink-0 snap-start"><img src="{{ $photo->url() }}" alt="" class="size-full object-cover"></a>
                        @endforeach
                    </div>
                    <div class="space-y-2 p-4 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <a href="{{ url($post->business->slug) }}" target="_blank" class="font-semibold hover:text-brand-600">{{ $post->business->name }}</a>
                            @if ($post->hidden_at)<flux:badge size="sm" color="red">Escondida</flux:badge>@endif
                        </div>
                        @if ($post->caption)<p class="text-zinc-600 dark:text-zinc-300">{{ $post->caption }}</p>@endif
                        <div class="rounded-lg bg-red-50 p-2 text-xs text-red-800 dark:bg-red-950/40 dark:text-red-200">
                            <strong>{{ $post->reports_count }} {{ $post->reports_count === 1 ? 'denúncia' : 'denúncias' }}:</strong>
                            {{ $post->reports->countBy('reason')->map(fn ($n, $r) => (Post::REPORT_REASONS[$r] ?? $r).($n > 1 ? ' ×'.$n : ''))->join('; ') }}
                            @foreach ($post->reports->whereNotNull('note') as $r)
                                <div class="mt-1 italic">«{{ $r->note }}»</div>
                            @endforeach
                        </div>
                        <div class="flex gap-2 pt-1">
                            <flux:button size="sm" class="flex-1" wire:click="keep({{ $post->id }})">Está bem, manter</flux:button>
                            <flux:button size="sm" variant="danger" class="flex-1" wire:click="deletePost({{ $post->id }})" wire:confirm="Apagar esta publicação de vez?">Apagar</flux:button>
                        </div>
                    </div>
                </div>
            @empty
                <div class="card col-span-full px-6 py-12 text-center text-zinc-500">Sem denúncias por rever. 🎉</div>
            @endforelse
        </div>
    @elseif ($tab === 'comentarios')
        <div class="card divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse ($this->reportedComments as $c)
                <div wire:key="rc-{{ $c->id }}" class="space-y-2 p-4 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold">{{ $c->user->name }}</span>
                        <span class="text-zinc-500">em <a href="{{ route('feed', ['trabalho' => $c->post_id]) }}" target="_blank" class="hover:text-brand-600">{{ $c->post->business->name }}</a> · {{ $c->created_at->format('d/m/Y H:i') }}</span>
                        @if ($c->hidden_at)<flux:badge size="sm" color="red">Escondido</flux:badge>@endif
                    </div>
                    <p class="text-zinc-700 dark:text-zinc-300">«{{ $c->body }}»</p>
                    <div class="rounded-lg bg-red-50 p-2 text-xs text-red-800 dark:bg-red-950/40 dark:text-red-200">
                        <strong>{{ $c->reports_count }} {{ $c->reports_count === 1 ? 'denúncia' : 'denúncias' }}:</strong>
                        {{ $c->reports->countBy('reason')->map(fn ($n, $r) => (PostComment::REPORT_REASONS[$r] ?? $r).($n > 1 ? ' ×'.$n : ''))->join('; ') }}
                            @foreach ($c->reports->whereNotNull('note') as $r)
                                <div class="mt-1 italic">«{{ $r->note }}»</div>
                            @endforeach
                    </div>
                    <div class="flex gap-2">
                        <flux:button size="sm" wire:click="keepComment({{ $c->id }})">Está bem, manter</flux:button>
                        <flux:button size="sm" variant="danger" wire:click="deleteComment({{ $c->id }})" wire:confirm="Apagar este comentário?">Apagar</flux:button>
                    </div>
                </div>
            @empty
                <p class="p-10 text-center text-zinc-500">Sem comentários denunciados. 🎉</p>
            @endforelse
        </div>
    @elseif ($tab === 'avaliacoes')
        <div class="card divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse ($this->reviews as $review)
                <div wire:key="rv-{{ $review->id }}" class="flex gap-4 p-4 text-sm">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span @class(['font-semibold', 'text-red-600' => $review->rating <= 2])>{{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}</span>
                            <span class="font-semibold">{{ $review->business?->name }}</span>
                            <span class="text-zinc-500">· {{ $review->authorName() }} · {{ $review->created_at->format('d/m/Y') }}</span>
                        </div>
                        @if ($review->comment)<p class="mt-1 text-zinc-700 dark:text-zinc-300">«{{ $review->comment }}»</p>@endif
                        @if ($review->reply)<p class="mt-1 text-xs text-zinc-500">Resposta: {{ $review->reply }}</p>@endif
                    </div>
                    <flux:button size="sm" variant="ghost" class="!text-red-600" wire:click="deleteReview({{ $review->id }})" wire:confirm="Apagar esta avaliação? Só para avaliações ofensivas ou falsas.">Apagar</flux:button>
                </div>
            @empty
                <p class="p-10 text-center text-zinc-500">Ainda não há avaliações.</p>
            @endforelse
        </div>
        <p class="text-xs text-zinc-500">Primeiro as de 1 e 2 estrelas. Apague só as ofensivas ou falsas: as críticas justas ajudam os clientes.</p>
    @else
        <div class="card divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse ($this->deals as $deal)
                <div wire:key="dl-{{ $deal->id }}" class="flex items-center gap-3 p-4 text-sm">
                    @if ($deal->photoUrl())<img src="{{ $deal->photoUrl() }}" alt="" class="size-12 rounded-lg object-cover">@endif
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ $deal->headline() }}</div>
                        <div class="text-zinc-500">{{ $deal->business->name }}{{ $deal->service ? ' · '.$deal->service->name : '' }} · acaba {{ $deal->expires_at->diffForHumans() }}</div>
                    </div>
                    <flux:button size="sm" variant="ghost" class="!text-red-600" wire:click="endDeal({{ $deal->id }})" wire:confirm="Terminar esta novidade?">Terminar</flux:button>
                </div>
            @empty
                <p class="p-10 text-center text-zinc-500">Sem novidades ativas.</p>
            @endforelse
        </div>
    @endif
</div>
