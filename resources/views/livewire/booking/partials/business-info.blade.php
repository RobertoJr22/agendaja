@use('App\Models\WorkingHour')

{{-- Sobre o negócio: onde fica, horário e equipa (página pública, passo 1). --}}
@php
    $hours = $business->workingHours->sortBy('opens_at')->groupBy('weekday');
    $team = $business->isContactOnly() ? collect() : $business->staffMembers()->active()->ordered()->get();
    $mapsUrl = $business->googleMapsUrl();
    $today = now()->dayOfWeek;
@endphp

<section class="mt-8 grid gap-4 sm:grid-cols-2" aria-label="Sobre o negócio">
    {{-- Localização (ou, sem espaço físico, onde vai atender) --}}
    @if ($business->isHomeOnly())
    <div class="card space-y-2 p-5 sm:col-span-2">
        <h2 class="flex items-center gap-2 font-bold"><flux:icon.home variant="mini" class="text-brand-600" /> Só ao domicílio</h2>
        <p class="text-sm text-zinc-600 dark:text-zinc-400">Não tem espaço para receber clientes: <strong class="text-zinc-800 dark:text-zinc-200">vai até si</strong>, à morada que indicar ao marcar.</p>
        <p class="text-sm text-zinc-600 dark:text-zinc-400">Atende em: {{ $business->homeZonesLine() }}.{{ $business->homeFee() > 0 ? ' Deslocação: '.format_kz($business->homeFee()).'.' : ' Sem taxa de deslocação.' }}</p>
    </div>
    @else
    <div class="card space-y-3 p-5 sm:col-span-2">
        <h2 class="flex items-center gap-2 font-bold"><flux:icon.map-pin variant="mini" class="text-brand-600" /> Onde fica</h2>

        <div class="text-sm text-zinc-600 dark:text-zinc-400">
            @if ($business->address)<p class="font-medium text-zinc-800 dark:text-zinc-200">{{ $business->address }}</p>@endif
            @if ($business->locationLine())<p>{{ $business->locationLine() }}, Luanda</p>@endif
            @if ($business->landmark)<p class="mt-1">Referência: {{ $business->landmark }}</p>@endif
            @if (! $business->address && ! $business->locationLine())<p>O negócio ainda não indicou a morada. Pode ligar para {{ $business->phone }}.</p>@endif
        </div>

        @if ($business->hasPin())
            <x-map :lat="$business->latitude" :lng="$business->longitude" />
        @endif

        @if ($mapsUrl)
            <flux:button size="sm" icon="arrow-top-right-on-square" :href="$mapsUrl" target="_blank" rel="noopener">Abrir no Google Maps</flux:button>
        @endif
    </div>
    @endif

    {{-- Horário --}}
    <div @class(['card p-5', 'sm:col-span-2' => $team->isEmpty()])>
        <h2 class="mb-3 flex items-center gap-2 font-bold"><flux:icon.clock variant="mini" class="text-brand-600" /> Horário</h2>
        <dl class="space-y-1 text-sm">
            @foreach ([1, 2, 3, 4, 5, 6, 0] as $day)
                <div @class(['flex justify-between gap-3 rounded-md px-2 py-0.5', 'bg-brand-50 font-semibold dark:bg-brand-950/40' => $day === $today])>
                    <dt>{{ WorkingHour::WEEKDAYS[$day] }}</dt>
                    <dd class="text-right {{ isset($hours[$day]) ? '' : 'text-zinc-400' }}">
                        {{ isset($hours[$day]) ? $hours[$day]->map(fn ($h) => substr($h->opens_at, 0, 5).'–'.substr($h->closes_at, 0, 5))->implode(', ') : 'Fechado' }}
                    </dd>
                </div>
            @endforeach
        </dl>
    </div>

    {{-- Equipa --}}
    @if ($team->isNotEmpty())
    <div class="card p-5">
        <h2 class="mb-3 flex items-center gap-2 font-bold"><flux:icon.user-group variant="mini" class="text-brand-600" /> Equipa</h2>
        <ul class="space-y-2">
            @foreach ($team as $member)
                <li class="flex items-center gap-2 text-sm">
                    <span class="flex size-8 items-center justify-center rounded-full text-xs font-bold text-white {{ $member->colorClasses('dot') }}">
                        {{ mb_strtoupper(mb_substr($member->name, 0, 1)) }}
                    </span>
                    {{ $member->name }}
                </li>
            @endforeach
        </ul>
    </div>
    @endif
</section>

{{-- Trabalhos publicados no feed --}}
@php($works = $business->posts()->whereNull('hidden_at')->with('photos')->latest()->limit(6)->get())
@if ($works->isNotEmpty())
    <section class="card mt-4 p-5" aria-label="Trabalhos">
        <div class="flex items-center justify-between gap-3">
            <h2 class="flex items-center gap-2 font-bold"><flux:icon.photo variant="mini" class="text-brand-600" /> Trabalhos</h2>
            <a href="{{ route('feed', ['negocio' => $business->slug]) }}" class="text-sm font-semibold text-brand-700 hover:underline dark:text-brand-300">Ver todos</a>
        </div>
        <div class="mt-3 grid grid-cols-3 gap-2">
            @foreach ($works as $work)
                @if ($photo = $work->photos->first())
                    <a href="{{ route('feed', ['negocio' => $business->slug, 'trabalho' => $work->id]) }}" wire:key="work-{{ $work->id }}" class="aspect-square overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-800">
                        <img src="{{ $photo->smallUrl() }}" alt="{{ $work->caption ?: 'Trabalho' }}" loading="lazy" decoding="async" class="size-full object-cover transition hover:scale-105">
                    </a>
                @endif
            @endforeach
        </div>
    </section>
@endif

{{-- Avaliações: só de clientes atendidos (HandleReview) --}}
@php($rating = $business->rating())
@if ($rating['count'] > 0)
    @php($latest = $business->reviews()->with('customer')->latest()->limit(6)->get())
    <section class="card mt-4 p-5" aria-label="Avaliações">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="flex items-center gap-2 font-bold"><flux:icon.star variant="mini" class="text-amber-400" /> Avaliações</h2>
            <div class="flex items-center gap-2 text-sm">
                <span class="text-2xl font-extrabold">{{ number_format($rating['avg'], 1, ',', '') }}</span>
                <x-stars :rating="$rating['avg']" />
                <span class="text-zinc-500">({{ $rating['count'] }})</span>
            </div>
        </div>
        <p class="mt-1 text-xs text-zinc-500">Só avalia quem foi atendido.</p>
        <ul class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($latest as $review)
                <li wire:key="rev-{{ $review->id }}" class="py-3 first:pt-0 last:pb-0">
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <span class="font-semibold">{{ $review->authorName() }}</span>
                        <span class="flex items-center gap-2 text-xs text-zinc-500"><x-stars :rating="$review->rating" size="size-3.5" /> {{ $review->created_at->translatedFormat('j M Y') }}</span>
                    </div>
                    @if ($review->comment)
                        <p class="mt-1 whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">{{ $review->comment }}</p>
                    @endif
                    @if ($review->reply)
                        <div class="mt-2 rounded-lg bg-zinc-50 px-3 py-2 text-sm dark:bg-zinc-800/50">
                            <span class="text-xs font-semibold text-zinc-500">Resposta do negócio:</span> {{ $review->reply }}
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif

{{-- Reportar este negócio à equipa do AgendaJá --}}
<div class="mt-6 text-center">
    <a href="{{ route('report', ['negocio' => $business->slug]) }}" class="inline-flex items-center gap-1 text-xs text-zinc-400 hover:text-red-600"><flux:icon.flag variant="micro" /> Reportar este negócio</a>
</div>
