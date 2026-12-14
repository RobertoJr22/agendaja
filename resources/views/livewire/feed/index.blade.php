<?php

use App\Actions\PostSocial;
use App\Actions\PublishPost;
use App\Enums\BusinessCategory;
use App\Models\Post;
use App\Models\PostComment;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * «Vitrine»: fotos do que os negócios fazem, perto do cliente e de quem ele segue.
 * Ver é livre; guardar, seguir e denunciar pedem conta de cliente; reagir e comentar pedem uma conta.
 *
 * Ordem: recentes primeiro, com pontos a mais para quem o cliente segue, o mesmo município,
 * os mais guardados e os negócios bem avaliados.
 */
new #[Layout('components.layouts.public')] #[Title('Vitrine')] class extends Component {
    public const PER_PAGE = 12;

    /** perto | seguir | guardados */
    #[Url(as: 'ver', except: 'perto')]
    public string $tab = 'perto';

    #[Url(as: 'tipo', except: '')]
    public string $group = '';

    #[Url(as: 'municipio', except: '')]
    public string $municipality = '';

    /** Só os trabalhos de um negócio (vindo da página dele). */
    #[Url(as: 'negocio', except: '')]
    public string $business = '';

    /** Um trabalho partilhado: aparece primeiro. */
    #[Url(as: 'trabalho', except: '')]
    public string $first = '';

    public int $limit = self::PER_PAGE;

    public ?int $reportingId = null;
    public string $reason = '';
    public bool $reported = false;

    // Comentários (numa janela)
    public ?int $commentsPostId = null;
    public string $body = '';
    public ?int $editingCommentId = null;
    public string $editBody = '';
    public ?int $reportingCommentId = null;
    public string $commentReason = '';
    public string $commentNote = '';
    public string $reportNote = '';

    public function mount(): void
    {
        $user = auth()->user();

        if ($this->municipality === '' && $user?->isClient()) {
            $this->municipality = (string) $user->addresses()->value('municipality');
        }

        if ((! $this->isClient() && $this->tab === 'seguir') || (! auth()->check() && $this->tab === 'guardados')) {
            $this->tab = 'perto';
        }

        // Link partilhado de uma publicação: a foto e o texto dela na pré-visualização do WhatsApp.
        if ($this->first !== '' && ($shared = Post::query()->visible()->with(['photos', 'business', 'service', 'catalogItem', 'unitType'])->find((int) $this->first))) {
            \App\Support\Seo::set(
                collect([$shared->itemName(), $shared->priceLine(), $shared->caption])->filter()->join(' · ').' — '.$shared->business->name.' no AgendaJá.',
                $shared->photos->first()?->url(),
                'article',
                title: ($shared->itemName() ?: 'Publicação').' · '.$shared->business->name,
            );
        } else {
            \App\Support\Seo::set('Veja o que os negócios perto de si fazem: cortes, tranças, pratos, quartos e mais. Marque direto da foto.');
        }

        // Vindo de um aviso de comentário: abre logo os comentários dessa publicação.
        if ($this->first !== '' && request()->boolean('comentarios')) {
            $this->commentsPostId = (int) $this->first;
        }
    }

    /** A minha reação em cada publicação (post_id => chave). */
    #[Computed]
    public function myReactions(): array
    {
        return auth()->check()
            ? \App\Models\PostReaction::query()->where('user_id', auth()->id())->whereIn('post_id', $this->feed['posts']->pluck('id'))->pluck('emoji', 'post_id')->all()
            : [];
    }

    /** As reações mais usadas de cada publicação (post_id => [chaves]). */
    #[Computed]
    public function topReactions(): array
    {
        return \App\Models\PostReaction::query()
            ->whereIn('post_id', $this->feed['posts']->pluck('id'))
            ->selectRaw('post_id, emoji, count(*) as n')->groupBy('post_id', 'emoji')
            ->orderByDesc('n')->get()
            ->groupBy('post_id')->map(fn ($rows) => $rows->take(3)->pluck('emoji')->all())->all();
    }

    #[Computed]
    public function commentsPost(): ?Post
    {
        return $this->commentsPostId ? Post::query()->visible()->with('business')->find($this->commentsPostId) : null;
    }

    #[Computed]
    public function comments()
    {
        return $this->commentsPost
            ? $this->commentsPost->comments()->visible()->with(['user', 'reactions'])->limit(200)->get()
            : collect();
    }

    public function reactComment(int $id, string $key, PostSocial $social): void
    {
        if (! $this->requireLogin()) {
            return;
        }

        $social->reactComment(auth()->user(), $this->findComment($id), $key);
        unset($this->comments);
    }

    #[Computed]
    public function followedIds(): array
    {
        return $this->isClient() ? auth()->user()->favorites()->whereNull('service_id')->pluck('business_id')->all() : [];
    }

    #[Computed]
    public function savedIds(): array
    {
        return auth()->check() ? auth()->user()->postSaves()->latest()->pluck('post_id')->all() : [];
    }

    /** Novidades de 24 h no topo («stories»): primeiro quem segue, depois quem está perto. */
    #[Computed]
    public function deals()
    {
        $followed = array_flip($this->followedIds);

        return \App\Models\Deal::query()->active()
            ->whereHas('business', fn (Builder $b) => $b->listed())
            ->when($this->tab === 'seguir', fn (Builder $q) => $q->whereIn('business_id', $this->followedIds ?: [0]))
            ->with(['business', 'service'])
            ->orderBy('expires_at')
            ->limit(60)
            ->get()
            ->sortByDesc(fn ($d) => (isset($followed[$d->business_id]) ? 2 : 0) + ($this->municipality !== '' && $d->business->municipality === $this->municipality ? 1 : 0))
            ->take(15)
            ->values();
    }

    /** Os trabalhos, já ordenados; $more diz se há mais para carregar. */
    #[Computed]
    public function feed(): array
    {
        $groupCategories = isset(BusinessCategory::GROUPS[$this->group])
            ? array_map(fn (BusinessCategory $c) => $c->value, BusinessCategory::inGroup($this->group))
            : null;

        $candidates = Post::query()
            ->visible()
            ->with(['photos', 'service', 'catalogItem', 'unitType', 'staffMember',
                'business' => fn ($q) => $q->withAvg('reviews', 'rating')->withCount('reviews')])
            ->when($this->business !== '', fn (Builder $q) => $q->whereHas('business', fn (Builder $b) => $b->where('slug', $this->business)))
            ->when($this->tab === 'seguir', fn (Builder $q) => $q->whereIn('business_id', $this->followedIds ?: [0]))
            ->when($this->tab === 'guardados', fn (Builder $q) => $q->whereIn('id', $this->savedIds ?: [0]))
            ->when($groupCategories, fn (Builder $q) => $q->whereHas('business', fn (Builder $b) => $b->whereIn('category', $groupCategories)))
            ->when($this->tab !== 'guardados', fn (Builder $q) => $q->where('created_at', '>=', now()->subDays(120)))
            ->latest()
            ->limit(400)
            ->get();

        // Guardados: pela ordem em que os guardou (o último primeiro).
        if ($this->tab === 'guardados') {
            $order = array_flip($this->savedIds);
            $ranked = $candidates->sortBy(fn (Post $p) => $order[$p->id] ?? PHP_INT_MAX)->values();

            return ['posts' => $ranked->take($this->limit), 'more' => $ranked->count() > $this->limit];
        }

        $followed = array_flip($this->followedIds);
        $ranked = $candidates->sortByDesc(function (Post $post) use ($followed) {
            $b = $post->business;
            $days = $post->created_at->diffInHours(now()) / 24;
            $score = 100 / (1 + $days / 3);                                   // novidade
            $score += isset($followed[$b->id]) ? 40 : 0;                      // quem segue
            $score += $this->municipality !== '' && $b->municipality === $this->municipality ? 50 : 0; // perto
            $score += min(30, $post->saves_count * 2);                        // guardados
            $score += $b->reviews_count >= 3 ? ((float) $b->reviews_avg_rating - 3) * 5 : 0;          // bem avaliado

            return $score;
        })->values();

        if ($this->first !== '' && ($shared = Post::query()->visible()->with(['photos', 'business'])->find((int) $this->first))) {
            $ranked = $ranked->reject(fn (Post $p) => $p->id === $shared->id)->prepend($shared)->values();
        }

        return ['posts' => $ranked->take($this->limit), 'more' => $ranked->count() > $this->limit];
    }

    public function more(): void
    {
        $this->limit += self::PER_PAGE;
        unset($this->feed);
    }

    public function setTab(string $tab): void
    {
        if ($tab === 'seguir' && ! $this->requireClient()) {
            return;
        }
        if ($tab === 'guardados' && ! $this->requireLogin()) {
            return;
        }

        $this->tab = in_array($tab, ['seguir', 'guardados'], true) ? $tab : 'perto';
        $this->resetList();
    }

    public function setGroup(string $group): void
    {
        $this->group = isset(BusinessCategory::GROUPS[$group]) && $this->group !== $group ? $group : '';
        $this->resetList();
    }

    public function updatedMunicipality(): void
    {
        $this->resetList();
    }

    public function clearBusiness(): void
    {
        $this->business = '';
        $this->resetList();
    }

    public function toggleSave(int $id, PublishPost $action): void
    {
        if (! $this->requireLogin()) {
            return;
        }

        $post = Post::query()->visible()->with('business')->findOrFail($id);
        abort_if($post->business->user_id === auth()->id(), 403);
        $action->toggleSave(auth()->user(), $post);
        unset($this->savedIds, $this->feed);
    }

    public function toggleFollow(int $businessId, PublishPost $action): void
    {
        if (! $this->requireClient()) {
            return;
        }

        $post = Post::query()->visible()->where('business_id', $businessId)->firstOrFail();
        $action->toggleFollow(auth()->user(), $post->business);
        unset($this->followedIds, $this->feed);
    }

    public function openReport(int $id): void
    {
        if (! $this->requireClient()) {
            return;
        }

        $this->reportingId = $id;
        $this->reset('reason', 'reportNote');
        $this->resetValidation();
        Flux::modal('report')->show();
    }

    public function report(PublishPost $action): void
    {
        $this->resetValidation();
        $action->report(auth()->user(), Post::query()->visible()->findOrFail($this->reportingId), $this->reason, $this->reportNote);
        $this->reportingId = null;
        Flux::modal('report')->close();
        $this->reported = true;
        unset($this->feed);
    }

    public function react(int $id, string $key, PostSocial $social): void
    {
        if (! $this->requireLogin()) {
            return;
        }

        $social->react(auth()->user(), Post::query()->visible()->findOrFail($id), $key);
        unset($this->myReactions, $this->topReactions, $this->feed);
    }

    public function openComments(int $id): void
    {
        $this->commentsPostId = Post::query()->visible()->findOrFail($id)->id;
        $this->reset('body', 'editingCommentId', 'editBody');
        $this->resetValidation();
        unset($this->commentsPost, $this->comments);
        Flux::modal('comments')->show();
    }

    public function addComment(PostSocial $social): void
    {
        if (! $this->requireLogin()) {
            return;
        }

        $this->resetValidation();
        $social->comment(auth()->user(), $this->commentsPost ?? abort(404), $this->body);
        $this->body = '';
        unset($this->comments, $this->feed);
    }

    public function startEdit(int $id): void
    {
        $comment = $this->findComment($id);
        abort_unless($comment->user_id === auth()->id(), 403);
        $this->editingCommentId = $comment->id;
        $this->editBody = $comment->body;
        $this->resetValidation();
    }

    public function saveEdit(PostSocial $social): void
    {
        try {
            $social->edit(auth()->user(), $this->findComment((int) $this->editingCommentId), $this->editBody);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['editBody' => $e->validator->errors()->first()]);
        }
        $this->reset('editingCommentId', 'editBody');
        unset($this->comments);
    }

    public function cancelEdit(): void
    {
        $this->reset('editingCommentId', 'editBody');
    }

    public function deleteComment(int $id, PostSocial $social): void
    {
        $social->delete(auth()->user(), $this->findComment($id));
        unset($this->comments, $this->feed);
    }

    public function openCommentReport(int $id): void
    {
        if (! $this->requireLogin()) {
            return;
        }

        $this->reportingCommentId = $this->findComment($id)->id;
        $this->reset('commentReason', 'commentNote');
        $this->resetValidation();
        Flux::modal('report-comment')->show();
    }

    public function reportComment(PostSocial $social): void
    {
        $this->resetValidation();
        $social->report(auth()->user(), $this->findComment((int) $this->reportingCommentId), $this->commentReason, $this->commentNote);
        $this->reportingCommentId = null;
        Flux::modal('report-comment')->close();
        Flux::toast(text: 'Obrigado. A equipa do AgendaJá vai ver.', variant: 'success');
        unset($this->comments);
    }

    private function findComment(int $id): PostComment
    {
        return PostComment::query()->visible()->whereHas('post', fn (Builder $q) => $q->visible())->with('post.business')->findOrFail($id);
    }

    /** Sem sessão: vai entrar e volta à Vitrine. */
    private function requireLogin(): bool
    {
        if (auth()->check()) {
            return true;
        }

        session()->put('url.intended', route('feed', $this->first !== '' ? ['trabalho' => $this->first] : []));
        $this->redirectRoute('login', ['tipo' => 'client']);

        return false;
    }

    private function isClient(): bool
    {
        return (bool) auth()->user()?->isClient();
    }

    /** Sem conta de cliente: vai entrar e volta ao feed. */
    private function requireClient(): bool
    {
        if ($this->isClient()) {
            return true;
        }

        if (! auth()->check()) {
            session()->put('url.intended', route('feed'));
            $this->redirectRoute('login', ['tipo' => 'client']);
        }

        return false;
    }

    private function resetList(): void
    {
        $this->limit = self::PER_PAGE;
        $this->first = '';
        unset($this->feed);
    }
}; ?>

<div class="mx-auto max-w-xl px-4 pb-16 pt-6 sm:px-6">
    <div class="animate-fade-up">
        <h1 class="text-3xl font-extrabold tracking-tight">Vitrine</h1>
        <p class="mt-1 text-zinc-600 dark:text-zinc-400">Inspire-se no que se faz perto de si e marque com quem fez.</p>
    </div>

    {{-- Novidades de 24 h --}}
    @if ($this->deals->isNotEmpty())
        <div class="-mx-4 mt-4 flex gap-3 overflow-x-auto px-4 py-1 [scrollbar-width:none] sm:-mx-1 sm:px-1" aria-label="Novidades de hoje">
            @foreach ($this->deals as $deal)
                <a href="{{ $deal->url() }}" wire:key="story-{{ $deal->id }}" class="flex w-20 shrink-0 flex-col items-center gap-1 text-center">
                    <span class="rounded-full bg-gradient-to-tr from-amber-400 to-brand-500 p-0.5">
                        <span class="flex size-16 items-center justify-center overflow-hidden rounded-full border-2 border-white bg-zinc-100 text-lg font-bold text-zinc-600 dark:border-zinc-950 dark:bg-zinc-800 dark:text-zinc-300">
                            @if ($deal->photoUrl() ?? $deal->business->logoUrl())
                                <img src="{{ $deal->photoUrl() ?? $deal->business->logoUrl() }}" alt="" class="size-full object-cover">
                            @else
                                {{ mb_strtoupper(mb_substr($deal->business->name, 0, 1)) }}
                            @endif
                        </span>
                    </span>
                    <span class="w-full truncate text-xs font-semibold">{{ $deal->business->name }}</span>
                    <span class="-mt-1 w-full truncate text-[11px] {{ $deal->isSlot() ? 'font-semibold text-amber-600 dark:text-amber-400' : 'text-zinc-500' }}">
                        {{ $deal->isSlot() ? ($deal->discount_percent ? '−'.$deal->discount_percent.'% · ' : '').$deal->starts_at->format('H:i') : $deal->text }}
                    </span>
                </a>
            @endforeach
        </div>
    @endif

    {{-- Separadores --}}
    <div class="mt-5 flex gap-1 rounded-xl bg-zinc-100 p-1 dark:bg-zinc-800">
        @foreach (['perto' => 'Perto de si', 'seguir' => 'A seguir', 'guardados' => 'Guardados'] as $key => $label)
            @continue($key === 'seguir' && auth()->check() && ! auth()->user()->isClient())
            <button type="button" wire:click="setTab('{{ $key }}')" @class([
                'flex-1 rounded-lg py-2 text-sm font-semibold transition',
                'bg-white text-brand-700 shadow-sm dark:bg-zinc-900 dark:text-brand-300' => $tab === $key,
                'text-zinc-600 dark:text-zinc-400' => $tab !== $key,
            ])>{{ $label }}</button>
        @endforeach
    </div>

    {{-- Filtros --}}
    <div class="-mx-1 mt-2 flex gap-1.5 overflow-x-auto px-1 py-1 [scrollbar-width:none]">
        @foreach (['beleza', 'comer', 'dormir', 'carro', 'saude', 'lazer', 'servicos'] as $key)
            @php([$label, $icon] = BusinessCategory::GROUPS[$key])
            <button type="button" wire:click="setGroup('{{ $key }}')" @class([
                'inline-flex shrink-0 items-center gap-1 rounded-full px-3 py-1.5 text-xs font-semibold ring-1 transition',
                'bg-brand-600 text-white ring-brand-600' => $group === $key,
                'bg-white text-zinc-700 ring-zinc-200 hover:ring-brand-300 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-zinc-800' => $group !== $key,
            ])><flux:icon :name="$icon" variant="micro" /> {{ $label }}</button>
        @endforeach
    </div>
    <div class="mt-2 flex items-center gap-2">
        <flux:select wire:model.live="municipality" size="sm" class="max-w-52">
            <flux:select.option value="">Todos os municípios</flux:select.option>
            @foreach (config('agendaja.municipalities') as $m)
                <flux:select.option :value="$m">{{ $m }}</flux:select.option>
            @endforeach
        </flux:select>
        @if ($business !== '')
            <flux:button size="sm" variant="filled" icon-trailing="x-mark" wire:click="clearBusiness">Só deste negócio</flux:button>
        @endif
    </div>

    @if ($reported)
        <flux:callout icon="check-circle" color="green" class="mt-4">
            <flux:callout.text>Obrigado pela denúncia. Publicações com várias denúncias ficam escondidas.</flux:callout.text>
        </flux:callout>
    @endif

    @php($feed = $this->feed)
    <div class="mt-6 space-y-6">
        @forelse ($feed['posts'] as $post)
            @php($biz = $post->business)
            @php($saved = in_array($post->id, $this->savedIds, true))
            @php($following = in_array($biz->id, $this->followedIds, true))
            @php($price = $post->priceLine())
            @php($mine = $this->myReactions[$post->id] ?? null)
            @php($action = $post->action())
            @php($counts = $post->show_counts || auth()->id() === $biz->user_id)
            <article wire:key="feed-{{ $post->id }}" class="card overflow-hidden" x-data="{ slide: 0 }">
                {{-- Cabeçalho: o negócio --}}
                <div class="flex items-center gap-3 p-3">
                    <a href="{{ url($biz->slug) }}" class="flex min-w-0 flex-1 items-center gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-brand-600 font-extrabold text-white">
                            @if ($biz->logoUrl())
                                <img src="{{ $biz->logoUrl() }}" alt="" loading="lazy" class="size-full object-cover">
                            @else
                                {{ mb_strtoupper(mb_substr($biz->name, 0, 1)) }}
                            @endif
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-bold">{{ $biz->name }}</span>
                            <span class="block truncate text-xs text-zinc-500">
                                @if ($biz->reviews_count > 0)
                                    <flux:icon.star variant="micro" class="-mt-0.5 inline size-3 text-amber-400" /> {{ number_format((float) $biz->reviews_avg_rating, 1, ',', '') }} ·
                                @endif
                                {{ $biz->neighborhood ?: $biz->municipality }} · {{ $post->created_at->diffForHumans(short: true) }}
                            </span>
                            <x-badges :business="$biz" :limit="1" size="sm" class="mt-0.5" />
                        </span>
                    </a>
                    @unless (auth()->check() && ! auth()->user()->isClient())
                        <button type="button" wire:click="toggleFollow({{ $biz->id }})" @class([
                            'shrink-0 rounded-full px-3 py-1 text-xs font-semibold transition',
                            'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' => $following,
                            'bg-brand-600 text-white hover:bg-brand-700' => ! $following,
                        ])>{{ $following ? 'A seguir' : 'Seguir' }}</button>
                    @endunless
                    <flux:dropdown position="bottom" align="end">
                        <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Mais" />
                        <flux:menu>
                            <flux:menu.item icon="flag" wire:click="openReport({{ $post->id }})">Denunciar</flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                </div>

                {{-- Fotos: desliza para o lado --}}
                <div class="relative bg-zinc-100 dark:bg-zinc-800">
                    <div class="flex aspect-square snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] sm:aspect-[4/3]"
                         x-on:scroll.debounce.50ms="slide = Math.round($el.scrollLeft / $el.clientWidth)">
                        @foreach ($post->photos as $photo)
                            <img src="{{ $photo->smallUrl() }}" alt="{{ $post->caption ?: 'Trabalho de '.$biz->name }}" loading="lazy" decoding="async" class="size-full shrink-0 snap-center object-cover">
                        @endforeach
                    </div>
                    @if ($post->photos->count() > 1)
                        <div class="pointer-events-none absolute inset-x-0 bottom-2 flex justify-center gap-1">
                            @foreach ($post->photos as $i => $photo)
                                <span class="size-1.5 rounded-full transition" x-bind:class="slide === {{ $i }} ? 'bg-white' : 'bg-white/50'"></span>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Ações e texto --}}
                <div class="space-y-2 p-3">
                    <div class="flex items-center gap-1">
                        {{-- Reagir: toque para escolher; tocar na mesma tira --}}
                        <div class="relative" x-data="{ pick: false }" x-on:click.outside="pick = false" x-on:keydown.escape="pick = false">
                            <button type="button" x-on:click="pick = ! pick" aria-label="Reagir" class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-sm font-semibold transition active:scale-90 hover:bg-zinc-100 dark:hover:bg-zinc-800">
                                @if ($mine)
                                    <span class="text-xl leading-none">{{ Post::REACTIONS[$mine] }}</span>
                                @else
                                    <flux:icon.face-smile class="size-6 text-zinc-500" />
                                @endif
                            </button>
                            <div x-show="pick" x-cloak x-transition.origin.bottom.left class="absolute bottom-full left-0 z-20 mb-1 flex gap-0.5 rounded-full bg-white p-1 shadow-lg ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-700">
                                @foreach (Post::REACTIONS as $key => $emoji)
                                    <button type="button" wire:click="react({{ $post->id }}, '{{ $key }}')" x-on:click="pick = false" @class([
                                        'flex size-10 items-center justify-center rounded-full text-2xl transition hover:scale-125',
                                        'bg-brand-50 dark:bg-brand-950/50' => $mine === $key,
                                    ]) aria-label="Reagir com {{ $emoji }}">{{ $emoji }}</button>
                                @endforeach
                            </div>
                        </div>
                        @if ($counts && $post->reactions_count > 0)
                            <span data-reactions="{{ $post->reactions_count }}" class="mr-1 inline-flex shrink-0 items-center gap-0.5 whitespace-nowrap rounded-full bg-white px-1.5 py-0.5 text-xs text-zinc-600 shadow-sm ring-1 ring-zinc-200 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-zinc-700">
                                @foreach ($this->topReactions[$post->id] ?? [] as $key){{ Post::REACTIONS[$key] ?? '' }}@endforeach
                                {{ $post->reactions_count }}
                            </span>
                        @endif
                        @if ($post->comments_enabled)
                            <button type="button" wire:click="openComments({{ $post->id }})" class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-sm font-semibold text-zinc-600 transition hover:bg-zinc-100 active:scale-90 dark:text-zinc-300 dark:hover:bg-zinc-800">
                                <flux:icon.chat-bubble-oval-left class="size-6 text-zinc-500" />
                                @if ($counts && $post->comments_count > 0)<span class="text-xs">{{ $post->comments_count }}</span>@endif
                            </button>
                        @endif
                        @unless (auth()->id() === $biz->user_id)
                            <button type="button" wire:click="toggleSave({{ $post->id }})" aria-pressed="{{ $saved ? 'true' : 'false' }}" aria-label="{{ $saved ? 'Guardado' : 'Guardar' }}" title="{{ $saved ? 'Guardado' : 'Guardar' }}" class="rounded-full p-1.5 transition active:scale-90 hover:bg-rose-50 dark:hover:bg-rose-950/40">
                                <flux:icon.bookmark :variant="$saved ? 'solid' : 'outline'" class="size-6 {{ $saved ? 'text-rose-500' : 'text-zinc-500' }}" />
                            </button>
                        @endunless
                        @if ($post->saves_count >= Post::SHOW_SAVES_FROM)
                            <span class="-ml-1 whitespace-nowrap text-xs text-zinc-500" title="{{ $post->saves_count }} guardaram">{{ $post->saves_count }}<span class="max-sm:hidden"> guardaram</span></span>
                        @endif
                        <button type="button" aria-label="Partilhar"
                            x-data="{ share() { const d = { title: @js($biz->name), text: @js(($post->itemName() ?: 'Trabalho').' em '.$biz->name.':'), url: @js($post->shareUrl()) }; navigator.share ? navigator.share(d).catch(() => {}) : window.open('https://wa.me/?text=' + encodeURIComponent(d.text + ' ' + d.url), '_blank') } }"
                            x-on:click="share()" class="ml-auto rounded-full p-1.5 text-zinc-500 transition hover:bg-zinc-100 active:scale-90 dark:hover:bg-zinc-800">
                            <flux:icon.share class="size-6" />
                        </button>
                    </div>

                    @if ($post->itemName() || $post->staffMember)
                        <div class="text-sm font-semibold">
                            {{ $post->itemName() }}@if ($post->staffMember) <span class="font-normal text-zinc-500">· com {{ $post->staffMember->name }}</span>@endif
                            @if ($price) <span class="text-brand-700 dark:text-brand-300">· {{ $price }}</span>@endif
                        </div>
                    @endif
                    @if ($post->caption)
                        <p class="whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">{{ $post->caption }}</p>
                    @endif

                    @if ($post->comments_enabled && $post->comments_count > 0)
                        <button type="button" wire:click="openComments({{ $post->id }})" class="text-sm text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200">
                            {{ ! $counts ? 'Ver os comentários' : 'Ver '.($post->comments_count === 1 ? 'o comentário' : 'os '.$post->comments_count.' comentários') }}
                        </button>
                    @endif

                    @if ($action)
                        <flux:button :href="$action['url']" variant="primary" class="w-full" :icon-trailing="$action['icon']" :target="$action['external'] ? '_blank' : null">{{ $action['label'] }}</flux:button>
                    @endif
                </div>
            </article>
        @empty
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950"><flux:icon.photo class="size-7" /></div>
                <flux:heading size="lg">{{ match ($tab) { 'seguir' => 'Ainda não segue ninguém com trabalhos', 'guardados' => 'Ainda não guardou nenhuma publicação', default => 'Ainda não há trabalhos aqui' } }}</flux:heading>
                <flux:text class="mt-1 max-w-sm">{{ match ($tab) { 'seguir' => 'Carregue em «Seguir» nos trabalhos de que gostar para os ver aqui.', 'guardados' => 'Carregue em «Guardar» numa publicação para a encontrar aqui mais tarde.', default => 'Experimente outro município ou outro tipo.' } }}</flux:text>
                <flux:button class="mt-5" icon="magnifying-glass" :href="route('explore')">Explorar negócios</flux:button>
            </div>
        @endforelse
    </div>

    @if ($feed['more'])
        <div class="mt-6 text-center">
            <flux:button wire:click="more" icon="arrow-down">Ver mais</flux:button>
        </div>
    @endif

    {{-- Denunciar --}}
    <flux:modal name="report" class="w-full max-w-sm">
        <form wire:submit="report" class="space-y-5">
            <flux:heading size="lg">Denunciar publicação</flux:heading>
            <flux:radio.group wire:model.live="reason" label="Porquê?">
                @foreach (Post::REPORT_REASONS as $value => $label)
                    <flux:radio :value="$value" :label="$label" />
                @endforeach
            </flux:radio.group>
            <flux:error name="reason" />
            @if ($reason === 'other')
                <flux:textarea wire:model="reportNote" label="Conte-nos o que se passa" rows="3" maxlength="{{ \App\Support\ReportNote::MAX }}" placeholder="Ex.: esta foto foi tirada de outro salão." />
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Denunciar</flux:button>
            </div>
        </form>
    </flux:modal>
    {{-- Comentários --}}
    @if ($commentsPostId && request()->boolean('comentarios'))
        <div x-init="$nextTick(() => $flux.modal('comments').show())"></div>
    @endif
    <flux:modal name="comments" class="w-full max-w-lg">
        @if ($cp = $this->commentsPost)
            <div class="flex max-h-[75vh] flex-col">
                <flux:heading size="lg">Comentários</flux:heading>
                <flux:text class="text-xs">{{ $cp->business->name }}</flux:text>

                <div class="-mx-2 mt-3 flex-1 space-y-3 overflow-y-auto px-2">
                    @forelse ($this->comments as $c)
                        @php($isOwner = $c->user_id === $cp->business->user_id)
                        <div wire:key="c-{{ $c->id }}" class="flex gap-2">
                            <div @class(['flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-bold', 'bg-brand-600 text-white' => $isOwner, 'bg-zinc-200 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200' => ! $isOwner])>
                                {{ $isOwner ? mb_strtoupper(mb_substr($cp->business->name, 0, 1)) : $c->user->initials() }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div @class(['rounded-2xl px-3 py-2 text-sm', 'bg-brand-50 dark:bg-brand-950/40' => $isOwner, 'bg-zinc-100 dark:bg-zinc-800' => ! $isOwner])>
                                    <div class="flex items-center gap-1.5 text-xs font-semibold">
                                        {{ $isOwner ? $cp->business->name : str($c->user->name)->before(' ') }}
                                        @if ($isOwner)<flux:badge size="sm" color="emerald">Dono</flux:badge>@endif
                                    </div>
                                    @if ($editingCommentId === $c->id)
                                        <form wire:submit="saveEdit" class="mt-1 space-y-2">
                                            <flux:textarea wire:model="editBody" rows="2" maxlength="{{ PostComment::MAX_LENGTH }}" />
                                            <flux:error name="editBody" />
                                            <div class="flex justify-end gap-1">
                                                <flux:button size="xs" variant="ghost" wire:click="cancelEdit">Cancelar</flux:button>
                                                <flux:button size="xs" type="submit" variant="primary">Guardar</flux:button>
                                            </div>
                                        </form>
                                    @else
                                        <p class="whitespace-pre-line break-words">{{ $c->body }}</p>
                                    @endif
                                </div>
                                @php($cMine = auth()->check() ? $c->reactions->firstWhere('user_id', auth()->id())?->emoji : null)
                                <div class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 px-2 text-xs text-zinc-500">
                                    @if ($c->reactions_count > 0)
                                        <span class="inline-flex items-center gap-0.5 rounded-full bg-white px-1.5 py-0.5 text-zinc-600 shadow-sm ring-1 ring-zinc-200 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-zinc-700">
                                            @foreach ($c->reactions->countBy('emoji')->sortDesc()->keys()->take(3) as $key){{ Post::REACTIONS[$key] ?? '' }}@endforeach
                                            {{ $c->reactions_count }}
                                        </span>
                                    @endif
                                    <span>{{ $c->created_at->gt(now()->subMinute()) ? 'agora' : $c->created_at->diffForHumans(short: true) }}{{ $c->edited_at ? ' · editado' : '' }}</span>
                                    <div class="flex items-center gap-1" x-data="{ pick: false }" x-on:click.outside="pick = false" x-on:keydown.escape="pick = false">
                                        <button type="button" x-on:click="pick = ! pick" @class(['font-semibold hover:text-zinc-800 dark:hover:text-zinc-200', 'text-brand-600 dark:text-brand-400' => $cMine])>
                                            {{ $cMine ? Post::REACTIONS[$cMine].' Reagiu' : 'Reagir' }}
                                        </button>
                                        <div x-show="pick" x-cloak x-transition class="flex gap-0.5 rounded-full bg-white p-0.5 shadow ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-700">
                                            @foreach (Post::REACTIONS as $key => $emoji)
                                                <button type="button" wire:click="reactComment({{ $c->id }}, '{{ $key }}')" x-on:click="pick = false" @class([
                                                    'flex size-8 items-center justify-center rounded-full text-lg transition hover:scale-125',
                                                    'bg-brand-50 dark:bg-brand-950/50' => $cMine === $key,
                                                ]) aria-label="Reagir com {{ $emoji }}">{{ $emoji }}</button>
                                            @endforeach
                                        </div>
                                    </div>
                                    @auth
                                        @if ($c->user_id === auth()->id() && $editingCommentId !== $c->id)
                                            <button type="button" wire:click="startEdit({{ $c->id }})" class="font-semibold hover:text-zinc-800 dark:hover:text-zinc-200">Editar</button>
                                        @endif
                                        @if ($c->user_id === auth()->id() || $cp->business->user_id === auth()->id())
                                            <button type="button" wire:click="deleteComment({{ $c->id }})" wire:confirm="Apagar este comentário?" class="font-semibold hover:text-red-600">Apagar</button>
                                        @endif
                                        @if ($c->user_id !== auth()->id())
                                            <button type="button" wire:click="openCommentReport({{ $c->id }})" class="font-semibold hover:text-zinc-800 dark:hover:text-zinc-200">Denunciar</button>
                                        @endif
                                    @endauth
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="py-6 text-center text-sm text-zinc-500">Ainda sem comentários. Seja o primeiro!</p>
                    @endforelse
                </div>

                <div class="mt-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    @auth
                        <form wire:submit="addComment" class="flex items-end gap-2">
                            <div class="min-w-0 flex-1">
                                <flux:textarea wire:model="body" rows="1" maxlength="{{ PostComment::MAX_LENGTH }}" placeholder="{{ $cp->business->user_id === auth()->id() ? 'Responder aos clientes…' : 'Escreva um comentário…' }}" resize="vertical" />
                            </div>
                            <flux:button type="submit" variant="primary" icon="paper-airplane" aria-label="Enviar" />
                        </form>
                        <flux:error name="body" />
                    @else
                        <flux:button class="w-full" :href="route('login')" icon="arrow-right-end-on-rectangle">Entre para comentar</flux:button>
                    @endauth
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- Denunciar comentário --}}
    <flux:modal name="report-comment" class="w-full max-w-sm">
        <form wire:submit="reportComment" class="space-y-5">
            <flux:heading size="lg">Denunciar comentário</flux:heading>
            <flux:radio.group wire:model.live="commentReason" label="Porquê?">
                @foreach (PostComment::REPORT_REASONS as $value => $label)
                    <flux:radio :value="$value" :label="$label" />
                @endforeach
            </flux:radio.group>
            <flux:error name="commentReason" />
            @if ($commentReason === 'other')
                <flux:textarea wire:model="commentNote" label="Conte-nos o que se passa" rows="3" maxlength="{{ \App\Support\ReportNote::MAX }}" placeholder="Ex.: está a enganar as pessoas com preços falsos." />
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Denunciar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
