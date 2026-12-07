<?php

use App\Enums\BusinessCategory;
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
    use WithPagination;

    public const PER_PAGE = 12;

    /** Preços para o filtro "Até". */
    public const PRICES = [5000, 10000, 20000, 50000];

    #[Url]
    public string $q = '';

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

    public function updated(string $property): void
    {
        if (in_array($property, ['q', 'category', 'municipality', 'openNow', 'maxPrice', 'atHome'], true)) {
            $this->resetPage();
        }
    }

    public function setCategory(string $value): void
    {
        $this->category = $this->category === $value ? '' : $value;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('q', 'category', 'municipality', 'openNow', 'maxPrice', 'atHome');
        $this->resetPage();
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return $this->q !== '' || $this->category !== '' || $this->municipality !== '' || $this->openNow || $this->atHome || $this->maxPrice !== '';
    }

    #[Computed]
    public function businesses()
    {
        $term = trim($this->q);
        $now = CarbonImmutable::now();

        return Business::query()
            ->listed()
            ->when($term !== '', function (Builder $query) use ($term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $needle = Str::lower(Str::ascii($term));

                // Pesquisar "barbearia" também encontra os negócios dessa categoria.
                $categories = collect(BusinessCategory::listed())
                    ->filter(fn (BusinessCategory $c) => str_contains(Str::lower(Str::ascii($c->label())), $needle))
                    ->map->value->all();

                $query->where(fn (Builder $q) => $q
                    ->where('name', 'like', $like)
                    ->orWhere('category_other', 'like', $like)
                    ->orWhere('neighborhood', 'like', $like)
                    ->orWhereIn('category', $categories)
                    ->orWhereHas('services', fn (Builder $s) => $s->where('is_active', true)->where('name', 'like', $like)));
            })
            ->when(BusinessCategory::tryFrom($this->category), fn (Builder $q, BusinessCategory $c) => $q->where('category', $c))
            ->when(! $this->atHome && in_array($this->municipality, config('agendaja.municipalities'), true), fn (Builder $q) => $q->where('municipality', $this->municipality))
            ->when($this->openNow, fn (Builder $q) => $q->openAt($now))
            // Ao domicílio: com serviços ao domicílio e, se escolheu município, que o atenda (zonas vazias = todos).
            ->when($this->atHome, fn (Builder $q) => $q->whereHas('services', fn (Builder $s) => $s->where('is_active', true)->atHome())
                ->when($this->municipality !== '', fn (Builder $q) => $q->where(fn (Builder $z) => $z->whereNull('home_zones')->orWhereJsonContains('home_zones', $this->municipality))))
            ->when((int) $this->maxPrice > 0, fn (Builder $q) => $q->whereHas('services', fn (Builder $s) => $s->where('is_active', true)->where('price', '<=', (int) $this->maxPrice)))
            ->withMin(['services as min_price' => fn (Builder $s) => $s->where('is_active', true)], 'price')
            ->withCount(['services as services_count' => fn (Builder $s) => $s->where('is_active', true)])
            ->withCount(['services as home_services_count' => fn (Builder $s) => $s->where('is_active', true)->atHome()])
            ->with('workingHours')
            ->orderBy('name')
            ->paginate(self::PER_PAGE);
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
        <p class="mt-1 text-zinc-600 dark:text-zinc-400">Encontre um serviço perto de si e marque em poucos toques.</p>
    </header>

    {{-- Pesquisa e filtros --}}
    <section class="card mb-6 space-y-4 p-4 sm:p-5 animate-fade-up [animation-delay:60ms]" aria-label="Pesquisa">
        <flux:input wire:model.live.debounce.400ms="q" icon="magnifying-glass" placeholder="Negócio, serviço ou bairro (ex.: corte, tranças, Kilamba)" clearable aria-label="Pesquisar" />

        <div class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1 [scrollbar-width:none]">
            @foreach (BusinessCategory::listed() as $cat)
                <button type="button" wire:click="setCategory('{{ $cat->value }}')" aria-pressed="{{ $category === $cat->value ? 'true' : 'false' }}"
                    @class([
                        'inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm font-medium transition active:scale-95',
                        'border-brand-600 bg-brand-600 text-white' => $category === $cat->value,
                        'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' => $category !== $cat->value,
                    ])>
                    <flux:icon :name="$cat->icon()" variant="micro" />
                    {{ $cat->label() }}
                </button>
            @endforeach
        </div>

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
                <flux:switch wire:model.live="atHome" label="Ao domicílio" align="left" />
            </div>
        </div>
    </section>

    {{-- Resultados --}}
    @php($results = $this->businesses)

    <div class="mb-3 flex items-center justify-between text-sm text-zinc-500" aria-live="polite">
        <span>
            {{ $results->total() }} {{ $results->total() === 1 ? 'negócio' : 'negócios' }}
            <span wire:loading class="ml-1 text-brand-600">· a procurar…</span>
        </span>
        @if ($this->hasFilters)
            <button type="button" wire:click="clearFilters" class="font-medium text-brand-700 hover:underline dark:text-brand-300">Limpar filtros</button>
        @endif
    </div>

    @if ($results->isEmpty())
        <div class="card px-6 py-14 text-center animate-fade-in">
            <flux:icon.magnifying-glass class="mx-auto size-10 text-zinc-300 dark:text-zinc-600" />
            <p class="mt-3 font-semibold">Nenhum negócio encontrado</p>
            <p class="mt-1 text-sm text-zinc-500">Experimente outra palavra ou tire alguns filtros.</p>
        </div>
    @else
        <div class="stagger grid gap-4 sm:grid-cols-2 lg:grid-cols-3" wire:loading.class="opacity-60">
            @foreach ($results as $biz)
                @php($open = $biz->isOpenAt(now()))
                @php($slot = $this->slotLabel($biz->nextFreeSlot()))
                <a href="{{ url($biz->slug) }}" wire:key="biz-{{ $biz->id }}" class="card card-interactive group flex flex-col overflow-hidden p-5">
                    @if ($biz->coverUrl())
                        <img src="{{ $biz->coverUrl() }}" alt="" loading="lazy" class="-mx-5 -mt-5 mb-4 aspect-[5/2] w-[calc(100%+2.5rem)] max-w-none object-cover">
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
                            <p class="truncate text-sm text-zinc-500">{{ $biz->categoryLabel() }}</p>
                        </div>
                        <span @class([
                            'shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold',
                            'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' => $open,
                            'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400' => ! $open,
                        ])>{{ $open ? 'Aberto' : 'Fechado' }}</span>
                    </div>

                    <div class="mt-4 space-y-1.5 text-sm text-zinc-600 dark:text-zinc-400">
                        <p class="flex items-center gap-1.5"><flux:icon.map-pin variant="micro" class="shrink-0 text-zinc-400" /> <span class="truncate">{{ $biz->locationLine() }}</span></p>
                        @if ($biz->home_services_count)
                            <p class="flex items-center gap-1.5 font-medium text-brand-700 dark:text-brand-300"><flux:icon.home variant="micro" class="shrink-0" />
                                Ao domicílio{{ $biz->homeFee() > 0 ? ' · deslocação '.format_kz($biz->homeFee()) : ' · sem taxa' }}
                            </p>
                        @endif
                        <p class="flex items-center gap-1.5"><flux:icon.tag variant="micro" class="shrink-0 text-zinc-400" />
                            {{ $biz->services_count }} {{ $biz->services_count === 1 ? 'serviço' : 'serviços' }} · desde <strong class="text-brand-700 dark:text-brand-300">{{ format_kz($biz->min_price) }}</strong>
                        </p>
                    </div>

                    <div class="mt-auto pt-4">
                        <div class="flex items-center justify-between rounded-lg bg-zinc-50 px-3 py-2 text-sm dark:bg-zinc-800/60">
                            @if ($slot)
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
