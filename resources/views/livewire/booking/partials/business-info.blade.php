@use('App\Models\WorkingHour')

{{-- Sobre o negócio: onde fica, horário e equipa (página pública, passo 1). --}}
@php
    $hours = $business->workingHours->sortBy('opens_at')->groupBy('weekday');
    $team = $business->isContactOnly() ? collect() : $business->staffMembers()->active()->ordered()->get();
    $mapsUrl = $business->googleMapsUrl();
    $today = now()->dayOfWeek;
@endphp

<section class="mt-8 grid gap-4 sm:grid-cols-2" aria-label="Sobre o negócio">
    {{-- Localização --}}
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
