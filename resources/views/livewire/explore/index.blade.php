<?php

use App\Enums\BusinessCategory;
use App\Enums\BusinessMode;
use App\Enums\ServiceLocation;
use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.public')] #[Title('Explorar')] class extends Component {
    public function mount(): void
    {
        \App\Support\Seo::set('Encontre barbearias, salões, restaurantes, quartos e mais perto de si em Angola. Veja preços, horários e marque online.');
    }

    use WithPagination;

    public const PER_PAGE = 12;

    /** Preços para o filtro "Até". */
    public const PRICES = [5000, 10000, 20000, 50000];

    #[Url]
    public string $q = '';

    #[Url(as: 'grupo')]
    public string $group = '';

    #[Url(as: 'categoria')]
    public string $category = '';

    #[Url(as: 'municipio')]
    public string $municipality = '';

    #[Url(as: 'aberto')]
    public bool $openNow = false;

    #[Url(as: 'ate')]
    public string $maxPrice = '';

    #[Url(as: 'domicilio')]
    public bool $atHome = false;

    /** «lista» ou «mapa». */
    #[Url(as: 'ver', except: 'lista')]
    public string $view = 'lista';

    /** Pinos no mapa, no máximo (os mais bem avaliados primeiro). */
    public const MAP_LIMIT = 300;

    /** Só quem aceita reservas online. */
    #[Url(as: 'reserva')]
    public bool $bookable = false;

    public function updated(string $property): void
    {
        if (in_array($property, ['q', 'group', 'category', 'municipality', 'openNow', 'maxPrice', 'atHome', 'bookable'], true)) {
            $this->resetPage();
        }
    }

    /** Grupo (ex.: Comer e beber): mostra as suas categorias e filtra por todas elas. */
    public function setGroup(string $value): void
    {
        $this->group = $this->group === $value || ! isset(BusinessCategory::GROUPS[$value]) ? '' : $value;
        $this->category = '';
        $this->resetPage();
    }

    public function setCategory(string $value): void
    {
        $this->category = $this->category === $value ? '' : $value;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('q', 'group', 'category', 'municipality', 'openNow', 'maxPrice', 'atHome', 'bookable');
        $this->resetPage();
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return $this->q !== '' || $this->group !== '' || $this->category !== '' || $this->municipality !== ''
            || $this->openNow || $this->atHome || $this->bookable || $this->maxPrice !== '';
    }

    public function setView(string $value): void
    {
        $this->view = $value === 'mapa' ? 'mapa' : 'lista';
    }

    #[Computed]
    public function businesses()
    {
        return $this->filtered()
            ->withMin(['services as min_price' => fn (Builder $s) => $s->where('is_active', true)], 'price')
            ->withCount(['services as services_count' => fn (Builder $s) => $s->where('is_active', true)])
            ->withCount(['services as home_services_count' => fn (Builder $s) => $s->where('is_active', true)->atHome()])
            ->withCount(['services as onsite_services_count' => fn (Builder $s) => $s->where('is_active', true)->whereIn('location', [ServiceLocation::OnSite, ServiceLocation::Both])])
            ->withCount(['catalogItems as catalog_count' => fn (Builder $s) => $s->where('is_active', true)])
            ->with(['promotions' => fn ($p) => $p->live()->latest()])
            ->withMin(['unitTypes as min_stay_price' => fn (Builder $s) => $s->where('is_active', true)], 'price')
            ->withMin(['unitTypes as min_hour_price' => fn (Builder $s) => $s->where('is_active', true)], 'price_hour')
            ->withMin(['unitTypes as min_month_price' => fn (Builder $s) => $s->where('is_active', true)], 'price_month')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->with('workingHours')
            // Negócios com fotos primeiro: é o que os clientes procuram (e incentiva os donos).
            ->orderByRaw('case when logo_path is null and cover_path is null then 1 else 0 end')
            ->orderBy('name')
            ->paginate(self::PER_PAGE);
    }

    /** Os negócios dos filtros com o sítio marcado no mapa (só no modo «Mapa»). */
    #[Computed]
    public function mapPoints(): array
    {
        if ($this->view !== 'mapa') {
            return [];
        }

        $now = now();

        return $this->filtered()
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->where($this->hasPlace(...)) // só ao domicílio: não aparece no mapa
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->with('workingHours')
            ->orderByDesc('reviews_avg_rating')
            ->limit(self::MAP_LIMIT)
            ->get()
            ->map(fn (Business $b) => [
                'id' => $b->id,
                'lat' => (float) $b->latitude,
                'lng' => (float) $b->longitude,
                'name' => $b->name,
                'category' => $b->categoryLabel(),
                'place' => $b->locationLine(),
                'rating' => $b->reviews_count ? number_format((float) $b->reviews_avg_rating, 1, ',', '') : null,
                'reviews' => $b->reviews_count,
                'open' => $b->isOpenAt($now),
                'logo' => $b->logoUrl(),
                'url' => url($b->slug),
                'action' => $b->isContactOnly() || ($b->usesStays() && ! $b->takesStays()) || ($b->usesTables() && ! $b->takesReservations()) ? 'Ver e contactar' : ($b->usesStays() || $b->usesTables() ? 'Ver e reservar' : 'Ver e marcar'),
            ])->all();
    }

    /** Quantos dos negócios dos filtros não têm o sítio no mapa. */
    #[Computed]
    public function withoutPin(): int
    {
        return $this->view === 'mapa'
            ? $this->filtered()->where(fn (Builder $q) => $q->whereNull('latitude')->orWhereNull('longitude'))
                ->where($this->hasPlace(...)) // quem só vai a casa dos clientes não tem sítio para marcar
                ->count()
            : 0;
    }

    /** Tem espaço físico: não é um negócio de serviços só ao domicílio. */
    private function hasPlace(Builder $q): void
    {
        $q->where(fn (Builder $m) => $m->whereNotNull('mode')->where('mode', '!=', BusinessMode::Service))
            ->orWhereHas('services', fn (Builder $s) => $s->where('is_active', true)->whereIn('location', [ServiceLocation::OnSite, ServiceLocation::Both]));
    }

    /** A pesquisa e os filtros escolhidos (a lista e o mapa mostram os mesmos negócios). */
    private function filtered(): Builder
    {
        $term = trim($this->q);
        $now = CarbonImmutable::now();

        return Business::query()
            ->listed()
            ->when($term !== '', function (Builder $query) use ($term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $needle = Str::lower(Str::ascii($term));

                // Pesquisar "barbearia" (ou "marisqueira", "canalizador"…) também encontra os negócios dessa categoria.
                $categories = collect(BusinessCategory::listed())
                    ->filter(fn (BusinessCategory $c) => $c->matches($needle))
                    ->map->value->all();

                $query->where(fn (Builder $q) => $q
                    ->where('name', 'like', $like)
                    ->orWhere('category_other', 'like', $like)
                    ->orWhere('neighborhood', 'like', $like)
                    ->orWhereIn('category', $categories)
                    ->orWhereHas('services', fn (Builder $s) => $s->where('is_active', true)->where('name', 'like', $like))
                    ->orWhereHas('catalogItems', fn (Builder $s) => $s->where('is_active', true)->where('name', 'like', $like)));
            })
            ->when(BusinessCategory::tryFrom($this->category), fn (Builder $q, BusinessCategory $c) => $q->where('category', $c))
            ->when(! BusinessCategory::tryFrom($this->category) && isset(BusinessCategory::GROUPS[$this->group]),
                fn (Builder $q) => $q->whereIn('category', array_map(fn (BusinessCategory $c) => $c->value, BusinessCategory::inGroup($this->group))))
            ->when($this->bookable, fn (Builder $q) => $q->takingBookings())
            ->when(! $this->atHome && in_array($this->municipality, config('agendaja.municipalities'), true), fn (Builder $q) => $q->where('municipality', $this->municipality))
            ->when($this->openNow, fn (Builder $q) => $q->openAt($now))
            // Ao domicílio: com serviços ao domicílio e, se escolheu município, que o atenda (zonas vazias = todos).
            ->when($this->atHome, fn (Builder $q) => $q->whereHas('services', fn (Builder $s) => $s->where('is_active', true)->atHome())
                ->when($this->municipality !== '', fn (Builder $q) => $q->where(fn (Builder $z) => $z->whereNull('home_zones')->orWhereJsonContains('home_zones', $this->municipality))))
            ->when((int) $this->maxPrice > 0, fn (Builder $q) => $q->whereHas('services', fn (Builder $s) => $s->where('is_active', true)->where('price', '<=', (int) $this->maxPrice)));
    }

    /** "Hoje às 14:30", "Amanhã às 09:00" ou "sex, 12 dez às 09:00". */
    public function slotLabel(?CarbonImmutable $slot): ?string
    {
        if (! $slot) {
            return null;
        }

        $day = match (true) {
            $slot->isToday() => 'Hoje',
            $slot->isTomorrow() => 'Amanhã',
            default => $slot->translatedFormat('D, j M'),
        };

        return $day.' às '.$slot->format('H:i');
    }
}; ?>

<div class="mx-auto w-full max-w-5xl px-4 pb-16 pt-8 sm:px-6 sm:pt-12">
    <header class="mb-6 animate-fade-up">
        <h1 class="text-3xl font-extrabold tracking-tight text-zinc-900 sm:text-4xl dark:text-white">Explorar</h1>
        <p class="mt-1 text-zinc-600 dark:text-zinc-400">Onde comer, dormir, tratar da saúde, do carro ou da beleza: encontre perto de si e marque ou fale diretamente.</p>
    </header>

    {{-- Pesquisa e filtros --}}
    <section class="card mb-6 space-y-4 p-4 sm:p-5 animate-fade-up [animation-delay:60ms]" aria-label="Pesquisa">
        <flux:input wire:model.live.debounce.400ms="q" icon="magnifying-glass" placeholder="Negócio, serviço, prato ou bairro (ex.: corte, muamba, farmácia, Kilamba)" clearable aria-label="Pesquisar" />

        {{-- Grupos e, dentro do grupo escolhido, as categorias --}}
        <div class="-mx-1 flex gap-2 overflow-x-auto px-1 py-1 [scrollbar-width:none]">
            @foreach (BusinessCategory::GROUPS as $key => [$groupLabel, $groupIcon])
                @continue($key === 'outro')
                <button type="button" wire:click="setGroup('{{ $key }}')" aria-pressed="{{ $group === $key ? 'true' : 'false' }}"
                    @class([
                        'inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm font-medium transition active:scale-95',
                        'border-brand-600 bg-brand-600 text-white' => $group === $key,
                        'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' => $group !== $key,
                    ])>
                    <flux:icon :name="$groupIcon" variant="micro" />
                    {{ $groupLabel }}
                </button>
            @endforeach
        </div>

        @if (isset(BusinessCategory::GROUPS[$group]))
            <div class="-mx-1 flex gap-2 overflow-x-auto px-1 py-1 [scrollbar-width:none] animate-fade-in">
                @foreach (BusinessCategory::inGroup($group) as $cat)
                    <button type="button" wire:click="setCategory('{{ $cat->value }}')" aria-pressed="{{ $category === $cat->value ? 'true' : 'false' }}"
                        @class([
                            'inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1 text-sm transition active:scale-95',
                            'border-brand-600 bg-brand-50 font-semibold text-brand-800 dark:bg-brand-950/50 dark:text-brand-200' => $category === $cat->value,
                            'border-zinc-200 text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:text-zinc-400' => $category !== $cat->value,
                        ])>
                        <flux:icon :name="$cat->icon()" variant="micro" />
                        {{ $cat->label() }}
                    </button>
                @endforeach
            </div>
        @endif

        <div class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            <flux:select wire:model.live="municipality" :label="$atHome ? 'Atende em' : 'Município'" size="sm">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach (config('agendaja.municipalities') as $m)
                    <flux:select.option :value="$m">{{ $m }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="maxPrice" label="Preço" size="sm">
                <flux:select.option value="">Qualquer preço</flux:select.option>
                @foreach ($this::PRICES as $p)
                    <flux:select.option :value="$p">Serviços até {{ format_kz($p) }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="flex flex-wrap items-center gap-x-5 gap-y-3 sm:pb-1.5">
                <flux:switch wire:model.live="openNow" label="Aberto agora" align="left" />
                <flux:switch wire:model.live="bookable" label="Reserva online" align="left" />
                <flux:switch wire:model.live="atHome" label="Ao domicílio" align="left" />
            </div>
        </div>
    </section>

    {{-- Resultados --}}
    @php($results = $this->businesses)

    <div class="mb-3 flex flex-wrap items-center justify-between gap-3 text-sm text-zinc-500" aria-live="polite">
        <span>
            {{ $results->total() }} {{ $results->total() === 1 ? 'negócio' : 'negócios' }}
            <span wire:loading class="ml-1 text-brand-600">· a procurar…</span>
        </span>
        <div class="flex items-center gap-4">
            @if ($this->hasFilters)
                <button type="button" wire:click="clearFilters" class="font-medium text-brand-700 hover:underline dark:text-brand-300">Limpar filtros</button>
            @endif
            {{-- Lista ou mapa --}}
            <div class="inline-flex rounded-full bg-zinc-100 p-1 dark:bg-zinc-800" role="tablist" aria-label="Ver como">
                @foreach (['lista' => ['Lista', 'squares-2x2'], 'mapa' => ['Mapa', 'map']] as $key => [$label, $icon])
                    <button type="button" role="tab" wire:click="setView('{{ $key }}')" aria-selected="{{ $view === $key ? 'true' : 'false' }}" @class([
                        'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold transition',
                        'bg-white text-zinc-900 shadow-sm dark:bg-zinc-900 dark:text-white' => $view === $key,
                        'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => $view !== $key,
                    ])><flux:icon :name="$icon" variant="micro" /> {{ $label }}</button>
                @endforeach
            </div>
        </div>
    </div>

    @if ($view === 'mapa')
        {{-- Mapa: os mesmos negócios da lista, com o sítio marcado. O Leaflet só carrega aqui. --}}
        <div x-data="exploreMap()" class="animate-fade-in">
            <script type="application/json" x-ref="points">@json($this->mapPoints)</script>
            <div class="relative overflow-hidden rounded-2xl border border-zinc-200 dark:border-zinc-800">
                <div wire:ignore><div x-ref="map" class="h-[65vh] min-h-80 w-full bg-zinc-100 dark:bg-zinc-800"></div></div>
                <button type="button" x-on:click="nearMe()" x-bind:disabled="locating"
                    class="absolute bottom-4 left-1/2 z-[500] inline-flex -translate-x-1/2 items-center gap-2 rounded-full bg-white px-4 py-2.5 text-sm font-bold text-zinc-900 shadow-[var(--shadow-lift)] transition active:scale-95 dark:bg-zinc-900 dark:text-white">
                    <flux:icon.map-pin variant="mini" class="text-brand-600" />
                    <span x-text="locating ? 'A procurar…' : 'Perto de mim'"></span>
                </button>
            </div>
            <p x-show="error" x-text="error" x-cloak class="mt-2 text-sm text-red-600"></p>
            <p class="mt-2 text-sm text-zinc-500">
                @if (count($this->mapPoints) === 0)
                    Nenhum destes negócios marcou ainda o sítio no mapa. Veja-os na <button type="button" wire:click="setView('lista')" class="font-semibold text-brand-700 underline dark:text-brand-300">lista</button>.
                @else
                    Toque num pino para ver o negócio.
                    @if ($this->withoutPin)
                        {{ $this->withoutPin === 1 ? '1 negócio ainda não marcou' : $this->withoutPin.' negócios ainda não marcaram' }} o sítio: está{{ $this->withoutPin === 1 ? '' : 'ão' }} na <button type="button" wire:click="setView('lista')" class="font-semibold text-brand-700 underline dark:text-brand-300">lista</button>.
                    @endif
                @endif
            </p>
        </div>
    @elseif ($results->isEmpty())
        <div class="card px-6 py-14 text-center animate-fade-in">
            <flux:icon.magnifying-glass class="mx-auto size-10 text-zinc-300 dark:text-zinc-600" />
            <p class="mt-3 font-semibold">Nenhum negócio encontrado</p>
            <p class="mt-1 text-sm text-zinc-500">Experimente outra palavra ou tire alguns filtros.</p>
        </div>
    @else
        <div class="stagger grid gap-4 sm:grid-cols-2 lg:grid-cols-3" wire:loading.class="opacity-60">
            @foreach ($results as $biz)
                @php($open = $biz->isOpenAt(now()))
                @php($contact = $biz->isContactOnly())
                @php($tables = $biz->usesTables())
                @php($stays = $biz->usesStays())
                @php($slot = $contact ? null : $this->slotLabel($biz->nextFreeSlot()))
                <a href="{{ url($biz->slug) }}" wire:key="biz-{{ $biz->id }}" class="card card-interactive group flex flex-col overflow-hidden p-5">
                    @if ($biz->coverUrl())
                        <img src="{{ $biz->coverSmallUrl() }}" alt="" loading="lazy" decoding="async" class="-mx-5 -mt-5 mb-4 aspect-[5/2] w-[calc(100%+2.5rem)] max-w-none object-cover">
                    @endif
                    <div class="flex items-start gap-3">
                        <div class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-brand-600 text-xl font-extrabold text-white">
                            @if ($biz->logoUrl())
                                <img src="{{ $biz->logoUrl() }}" alt="" loading="lazy" class="size-full object-cover">
                            @else
                                {{ mb_strtoupper(mb_substr($biz->name, 0, 1)) }}
                            @endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <h2 class="truncate font-bold text-zinc-900 group-hover:text-brand-700 dark:text-white dark:group-hover:text-brand-300">{{ $biz->name }}</h2>
                            <p class="truncate text-sm text-zinc-500">
                                @if ($biz->reviews_count > 0)
                                    <span class="font-semibold text-zinc-700 dark:text-zinc-300"><flux:icon.star variant="micro" class="-mt-0.5 inline size-3.5 text-amber-400" /> {{ number_format((float) $biz->reviews_avg_rating, 1, ',', '') }}</span> ({{ $biz->reviews_count }}) ·
                                @endif
                                {{ $biz->categoryLabel() }}
                            </p>
                            <x-badges :business="$biz" :limit="2" size="sm" class="mt-1" />
                        </div>
                        <span @class([
                            'shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold',
                            'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' => $open,
                            'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400' => ! $open,
                        ])>{{ $open ? 'Aberto' : 'Fechado' }}</span>
                    </div>

                    <div class="mt-4 space-y-1.5 text-sm text-zinc-600 dark:text-zinc-400">
                        @if ($promo = $biz->promotions->first())
                            <p class="flex items-center gap-1.5 font-semibold text-pink-600 dark:text-pink-300"><flux:icon.gift variant="micro" class="shrink-0" /> <span class="truncate">{{ $promo->title() }}</span></p>
                        @endif
                        @if ($biz->isHomeOnly())
                            {{-- Sem espaço físico: vai a casa do cliente. --}}
                            <p class="flex items-center gap-1.5 font-medium text-brand-700 dark:text-brand-300"><flux:icon.home variant="micro" class="shrink-0" /> <span class="truncate">Só ao domicílio · vai até si</span></p>
                            <p class="flex items-center gap-1.5"><flux:icon.truck variant="micro" class="shrink-0 text-zinc-400" /> <span class="truncate">Atende em {{ $biz->homeZonesLine() }}{{ $biz->homeFee() > 0 ? ' · deslocação '.format_kz($biz->homeFee()) : ' · sem taxa' }}</span></p>
                        @else
                        <p class="flex items-center gap-1.5"><flux:icon.map-pin variant="micro" class="shrink-0 text-zinc-400" /> <span class="truncate">{{ $biz->locationLine() }}</span></p>
                        @endif
                        @if ($biz->home_services_count && ! $biz->isHomeOnly())
                            <p class="flex items-center gap-1.5 font-medium text-brand-700 dark:text-brand-300"><flux:icon.home variant="micro" class="shrink-0" />
                                Ao domicílio{{ $biz->homeFee() > 0 ? ' · deslocação '.format_kz($biz->homeFee()) : ' · sem taxa' }}
                            </p>
                        @endif
                        @if ($stays)
                            {{-- O preço "desde" do primeiro período ligado: dia/noite, senão hora, senão mês. --}}
                            @php($from = collect(['day' => $biz->min_stay_price, 'hour' => $biz->min_hour_price, 'month' => $biz->min_month_price])->only($biz->rentPeriods())->filter(fn ($p) => $p !== null))
                            @if ($from->isNotEmpty())
                                <p class="flex items-center gap-1.5"><flux:icon.key variant="micro" class="shrink-0 text-zinc-400" />
                                    Desde <strong class="text-brand-700 dark:text-brand-300">{{ format_kz($from->first()) }}</strong> por {{ $biz->periodWord($from->keys()->first()) }}
                                </p>
                            @endif
                        @elseif ($contact || $tables)
                            @if ($biz->catalog_count)
                                <p class="flex items-center gap-1.5"><flux:icon.queue-list variant="micro" class="shrink-0 text-zinc-400" />
                                    {{ $biz->catalogLabel() }} com {{ $biz->catalog_count }} {{ $biz->catalog_count === 1 ? 'artigo' : 'artigos' }}
                                </p>
                            @endif
                        @else
                            <p class="flex items-center gap-1.5"><flux:icon.tag variant="micro" class="shrink-0 text-zinc-400" />
                                {{ $biz->services_count }} {{ $biz->services_count === 1 ? 'serviço' : 'serviços' }} · desde <strong class="text-brand-700 dark:text-brand-300">{{ format_kz($biz->min_price) }}</strong>
                            </p>
                        @endif
                    </div>

                    <div class="mt-auto pt-4">
                        <div class="flex items-center justify-between rounded-lg bg-zinc-50 px-3 py-2 text-sm dark:bg-zinc-800/60">
                            @if ($stays && $biz->takesStays())
                                <span class="text-zinc-500">Escolha as datas</span>
                                <span class="inline-flex items-center gap-1 font-semibold text-brand-700 dark:text-brand-300"><flux:icon.key variant="micro" /> Ver {{ $biz->stayWords()['units'] }}</span>
                            @elseif ($stays)
                                <span class="text-zinc-500">Ver página e contactos</span>
                                <span class="inline-flex items-center gap-1 font-semibold text-emerald-700 dark:text-emerald-400"><flux:icon.chat-bubble-left-right variant="micro" /> Contactar</span>
                            @elseif ($tables && $biz->takesReservations())
                                <span class="text-zinc-500">{{ $slot ? ucfirst($biz->spotWord()).' livre: '.$slot : 'Sem mesas livres nos próximos dias' }}</span>
                                <span class="inline-flex items-center gap-1 font-semibold text-brand-700 dark:text-brand-300"><flux:icon.user-group variant="micro" /> Reservar {{ $biz->spotWord() }}</span>
                            @elseif ($contact || $tables)
                                <span class="text-zinc-500">{{ $biz->catalog_count ? 'Ver '.mb_strtolower($biz->catalogLabel()).' e contactos' : 'Ver página e contactos' }}</span>
                                <span class="inline-flex items-center gap-1 font-semibold text-emerald-700 dark:text-emerald-400"><flux:icon.chat-bubble-left-right variant="micro" /> Contactar</span>
                            @elseif ($slot)
                                <span class="text-zinc-500">Próxima vaga</span>
                                <span class="font-semibold text-zinc-900 dark:text-white">{{ $slot }}</span>
                            @else
                                <span class="text-zinc-500">Sem vagas nos próximos dias</span>
                            @endif
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-6">{{ $results->links() }}</div>
    @endif
</div>
