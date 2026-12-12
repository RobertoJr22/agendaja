<?php

use App\Actions\PublishPost;
use App\Enums\BusinessCategory;
use App\Models\Post;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Feed «Trabalhos»: fotos do que os negócios fazem, perto do cliente e de quem ele segue.
 * Ver é livre; guardar, seguir e denunciar pedem conta de cliente.
 *
 * Ordem: recentes primeiro, com pontos a mais para quem o cliente segue, o mesmo município,
 * os mais guardados e os negócios bem avaliados.
 */
new #[Layout('components.layouts.public')] #[Title('Trabalhos')] class extends Component {
    public const PER_PAGE = 12;

    /** perto | seguir */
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

    public function mount(): void
    {
        $user = auth()->user();

        if ($this->municipality === '' && $user?->isClient()) {
            $this->municipality = (string) $user->addresses()->value('municipality');
        }

        if (! $this->isClient() && $this->tab === 'seguir') {
            $this->tab = 'perto';
        }
    }

    #[Computed]
    public function followedIds(): array
    {
        return $this->isClient() ? auth()->user()->favorites()->whereNull('service_id')->pluck('business_id')->all() : [];
    }

    #[Computed]
    public function savedIds(): array
    {
        return $this->isClient() ? auth()->user()->postSaves()->pluck('post_id')->all() : [];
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
            ->when($groupCategories, fn (Builder $q) => $q->whereHas('business', fn (Builder $b) => $b->whereIn('category', $groupCategories)))
            ->where('created_at', '>=', now()->subDays(120))
            ->latest()
            ->limit(400)
            ->get();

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

        $this->tab = $tab === 'seguir' ? 'seguir' : 'perto';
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
        if (! $this->requireClient()) {
            return;
        }

        $action->toggleSave(auth()->user(), Post::query()->visible()->findOrFail($id));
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
        $this->reason = '';
        $this->resetValidation();
        Flux::modal('report')->show();
    }

    public function report(PublishPost $action): void
    {
        $action->report(auth()->user(), Post::query()->visible()->findOrFail($this->reportingId), $this->reason);
        $this->reportingId = null;
        Flux::modal('report')->close();
        $this->reported = true;
        unset($this->feed);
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
        <h1 class="text-3xl font-extrabold tracking-tight">Trabalhos</h1>
        <p class="mt-1 text-zinc-600 dark:text-zinc-400">Inspire-se no que se faz perto de si e marque com quem fez.</p>
    </div>

    {{-- Novidades de 24 h --}}
    @if ($this->deals->isNotEmpty())
        <div class="-mx-4 mt-5 flex gap-3 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:px-0" aria-label="Novidades de hoje">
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
        @foreach (['perto' => 'Perto de si', 'seguir' => 'A seguir'] as $key => $label)
            <button type="button" wire:click="setTab('{{ $key }}')" @class([
                'flex-1 rounded-lg py-2 text-sm font-semibold transition',
                'bg-white text-brand-700 shadow-sm dark:bg-zinc-900 dark:text-brand-300' => $tab === $key,
                'text-zinc-600 dark:text-zinc-400' => $tab !== $key,
            ])>{{ $label }}</button>
        @endforeach
    </div>

    {{-- Filtros --}}
    <div class="mt-3 flex gap-1.5 overflow-x-auto pb-1 [scrollbar-width:none]">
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
                    <div class="flex aspect-[4/5] snap-x snap-mandatory overflow-x-auto [scrollbar-width:none]"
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
                        @unless (auth()->check() && ! auth()->user()->isClient())
                            <button type="button" wire:click="toggleSave({{ $post->id }})" aria-pressed="{{ $saved ? 'true' : 'false' }}" class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-sm font-semibold transition active:scale-90 hover:bg-rose-50 dark:hover:bg-rose-950/40">
                                <flux:icon.heart :variant="$saved ? 'solid' : 'outline'" class="size-6 {{ $saved ? 'text-rose-500' : 'text-zinc-500' }}" />
                                <span class="{{ $saved ? 'text-rose-600' : 'text-zinc-600 dark:text-zinc-300' }}">{{ $saved ? 'Guardado' : 'Guardar' }}</span>
                            </button>
                        @endunless
                        @if ($post->saves_count >= Post::SHOW_SAVES_FROM)
                            <span class="text-xs text-zinc-500">{{ $post->saves_count }} guardaram</span>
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

                    <flux:button :href="$post->bookUrl()" variant="primary" class="w-full" icon-trailing="arrow-right">
                        {{ $biz->isContactOnly() ? 'Ver e contactar' : ($biz->usesStays() || $biz->usesTables() ? 'Quero reservar' : 'Quero este') }}
                    </flux:button>
                </div>
            </article>
        @empty
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950"><flux:icon.photo class="size-7" /></div>
                <flux:heading size="lg">{{ $tab === 'seguir' ? 'Ainda não segue ninguém com trabalhos' : 'Ainda não há trabalhos aqui' }}</flux:heading>
                <flux:text class="mt-1 max-w-sm">{{ $tab === 'seguir' ? 'Carregue em «Seguir» nos trabalhos de que gostar para os ver aqui.' : 'Experimente outro município ou outro tipo.' }}</flux:text>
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
            <flux:radio.group wire:model="reason" label="Porquê?">
                @foreach (Post::REPORT_REASONS as $value => $label)
                    <flux:radio :value="$value" :label="$label" />
                @endforeach
            </flux:radio.group>
            <flux:error name="reason" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Denunciar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
