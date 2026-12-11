<?php

use App\Models\Business;
use App\Models\FunnelEvent;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Funil da marcação: quantas visitas chegam a cada passo e onde mais desistem.
 * Sem dados pessoais (App\Support\Funnel). Não conta donos nem administradores.
 */
new #[Layout('components.layouts.admin')] #[Title('Funil · Administração')] class extends Component {
    #[Url(as: 'periodo', except: '30')]
    public string $period = '30';   // 7 | 30 | 90 | 180

    #[Url(as: 'modelo', except: '')]
    public string $model = '';      // '' | service | table | stay

    #[Url(as: 'negocio', except: '')]
    public string $business = '';

    private function scoped(): Builder
    {
        $days = in_array($this->period, ['7', '30', '90', '180'], true) ? (int) $this->period : 30;

        return FunnelEvent::query()
            ->where('day', '>=', today()->subDays($days - 1)->toDateString())
            ->when(isset(FunnelEvent::MODELS[$this->model]), fn (Builder $q) => $q->where('model', $this->model))
            ->when($this->business !== '', fn (Builder $q) => $q->where('business_id', (int) $this->business));
    }

    #[Computed]
    public function chosenBusiness(): ?Business
    {
        return $this->business !== '' ? Business::query()->find((int) $this->business) : null;
    }

    /** Quantas visitas chegaram a cada passo. */
    #[Computed]
    public function counts(): array
    {
        $raw = $this->scoped()->selectRaw('step, count(*) as total')->groupBy('step')->pluck('total', 'step');

        return collect([...FunnelEvent::STEPS, ...FunnelEvent::CODE_STEPS])
            ->mapWithKeys(fn ($s) => [$s => (int) ($raw[$s] ?? 0)])->all();
    }

    /** Os passos com a percentagem (do total que abriu) e quantos se perderam desde o passo anterior. */
    #[Computed]
    public function rows(): array
    {
        $opened = max(1, $this->counts['opened']);

        // Sem filtro de tipo mas com um só tipo de negócio nos dados: usa as palavras desse tipo.
        $models = $this->model !== '' ? collect([$this->model]) : $this->scoped()->whereNotNull('model')->distinct()->pluck('model');
        $labelModel = $models->count() === 1 ? $models->first() : null;
        $prev = null;
        $rows = [];

        foreach (FunnelEvent::STEPS as $step) {
            $n = $this->counts[$step];
            $rows[] = [
                'step' => $step,
                'label' => FunnelEvent::label($step, $labelModel),
                'count' => $n,
                'pct' => round($n / $opened * 100),
                'lost' => $prev === null ? null : max(0, $prev - $n),
                'lostPct' => $prev ? round(max(0, $prev - $n) / $prev * 100) : null,
            ];
            $prev = $n;
        }

        return $rows;
    }

    /** O passo onde se perde mais gente (em percentagem), com pelo menos 5 visitas antes. */
    #[Computed]
    public function worst(): ?array
    {
        $rows = $this->rows;
        $worst = null;

        foreach ($rows as $i => $row) {
            if ($i === 0 || $rows[$i - 1]['count'] < 5) {
                continue;
            }

            if (! $worst || $row['lostPct'] > $worst['lostPct']) {
                $worst = $row + ['from' => $rows[$i - 1]['label']];
            }
        }

        return $worst && $worst['lostPct'] > 0 ? $worst : null;
    }

    /** Negócios com mais visitas e quantas acabaram em marcação. */
    #[Computed]
    public function businesses()
    {
        $stats = $this->scoped()
            ->whereNotNull('business_id')
            ->whereIn('step', ['opened', 'booked'])
            ->selectRaw("business_id, sum(case when step = 'opened' then 1 else 0 end) as visits, sum(case when step = 'booked' then 1 else 0 end) as booked")
            ->groupBy('business_id')
            ->orderByDesc('visits')
            ->limit(15)
            ->get();

        $names = Business::query()->whereIn('id', $stats->pluck('business_id'))->pluck('name', 'id');

        return $stats->map(fn ($s) => [
            'id' => $s->business_id,
            'name' => $names[$s->business_id] ?? '—',
            'visits' => (int) $s->visits,
            'booked' => (int) $s->booked,
            'pct' => $s->visits ? round($s->booked / $s->visits * 100) : 0,
        ]);
    }

    public function clearBusiness(): void
    {
        $this->business = '';
    }
}; ?>

<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight">Funil da marcação</h1>
        <p class="text-sm text-zinc-500">Quantas pessoas chegam a cada passo e onde desistem. Não guarda quem é a pessoa, e não conta os donos nem os administradores.</p>
    </div>

    @if ($this->chosenBusiness)
        <div class="flex flex-wrap items-center gap-2 rounded-xl bg-brand-50 px-4 py-2.5 text-sm dark:bg-brand-950/50">
            <flux:icon.building-storefront variant="mini" class="text-brand-600" />
            Só de <strong>{{ $this->chosenBusiness->name }}</strong>
            <button type="button" wire:click="clearBusiness" class="ml-auto text-xs font-semibold text-brand-700 hover:underline dark:text-brand-300">Ver de todos os negócios</button>
        </div>
    @endif

    <div class="flex flex-wrap gap-2">
        <flux:select wire:model.live="period" class="max-w-48">
            <flux:select.option value="7">Últimos 7 dias</flux:select.option>
            <flux:select.option value="30">Últimos 30 dias</flux:select.option>
            <flux:select.option value="90">Últimos 90 dias</flux:select.option>
            <flux:select.option value="180">Últimos 180 dias</flux:select.option>
        </flux:select>
        <flux:select wire:model.live="model" class="max-w-56">
            <flux:select.option value="">Todos os tipos de negócio</flux:select.option>
            @foreach (FunnelEvent::MODELS as $key => $label)
                <flux:select.option :value="$key">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($this->counts['opened'] === 0)
        <div class="card p-10 text-center text-sm text-zinc-500">
            <flux:icon.funnel class="mx-auto mb-2 size-8 text-zinc-300" />
            Ainda não há visitas neste período. Os números aparecem quando os clientes abrirem a página de marcação.
        </div>
    @else
        @if ($this->worst)
            <div class="flex gap-3 rounded-2xl border border-amber-300/60 bg-amber-50 p-4 text-sm dark:border-amber-500/30 dark:bg-amber-950/30">
                <flux:icon.exclamation-triangle variant="mini" class="mt-0.5 shrink-0 text-amber-600" />
                <p>
                    <strong>Onde mais desistem:</strong> entre «{{ $this->worst['from'] }}» e «{{ $this->worst['label'] }}».
                    Perdem-se {{ $this->worst['lostPct'] }}% ({{ $this->worst['lost'] }} {{ $this->worst['lost'] === 1 ? 'visita' : 'visitas' }}).
                </p>
            </div>
        @endif

        <div class="card space-y-4 p-5">
            @foreach ($this->rows as $row)
                <div wire:key="f-{{ $row['step'] }}">
                    @if ($row['lost'])
                        <div class="mb-2 pl-1 text-xs text-red-600">↓ desistiram {{ $row['lost'] }} ({{ $row['lostPct'] }}%)</div>
                    @endif
                    <div class="flex items-baseline justify-between gap-3 text-sm">
                        <span class="font-semibold">{{ $row['label'] }}</span>
                        <span class="shrink-0 tabular-nums"><strong>{{ $row['count'] }}</strong> <span class="text-zinc-500">· {{ $row['pct'] }}%</span></span>
                    </div>
                    <div class="mt-1.5 h-3 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800" role="img" aria-label="{{ $row['label'] }}: {{ $row['pct'] }}%">
                        <div @class(['h-full rounded-full', 'bg-green-600' => $row['step'] === 'booked', 'bg-brand-600' => $row['step'] !== 'booked']) style="width: {{ max($row['count'] ? 1 : 0, $row['pct']) }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <div class="card p-5 text-sm">
                <h2 class="font-bold">Código por SMS</h2>
                <p class="mt-1 text-xs text-zinc-500">Quem marca sem conta recebe um código no telemóvel.</p>
                <dl class="mt-3 space-y-1.5">
                    <div class="flex justify-between"><dt>{{ FunnelEvent::label('code_sent') }}</dt><dd class="font-semibold tabular-nums">{{ $this->counts['code_sent'] }}</dd></div>
                    <div class="flex justify-between"><dt>{{ FunnelEvent::label('code_ok') }}</dt><dd class="font-semibold tabular-nums">{{ $this->counts['code_ok'] }}</dd></div>
                </dl>
                @if ($this->counts['code_sent'] >= 5)
                    @php($codePct = round($this->counts['code_ok'] / $this->counts['code_sent'] * 100))
                    <p @class(['mt-3 text-xs font-semibold', 'text-red-600' => $codePct < 70, 'text-green-700' => $codePct >= 70])>
                        {{ $codePct }}% chegam ao fim.@if ($codePct < 70) Pode haver SMS que não chegam.@endif
                    </p>
                @endif
            </div>

            <div class="card overflow-x-auto md:col-span-2">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-zinc-100 text-xs text-zinc-500 dark:border-zinc-800">
                        <tr>
                            <th class="px-4 py-3 font-medium">Negócio</th>
                            <th class="px-4 py-3 text-right font-medium">Visitas</th>
                            <th class="px-4 py-3 text-right font-medium">Marcaram</th>
                            <th class="px-4 py-3 text-right font-medium">%</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->businesses as $b)
                            <tr wire:key="fb-{{ $b['id'] }}">
                                <td class="px-4 py-2.5"><button type="button" wire:click="$set('business', '{{ $b['id'] }}')" class="text-left hover:text-brand-600 hover:underline">{{ $b['name'] }}</button></td>
                                <td class="px-4 py-2.5 text-right tabular-nums">{{ $b['visits'] }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums">{{ $b['booked'] }}</td>
                                <td @class(['px-4 py-2.5 text-right font-semibold tabular-nums', 'text-red-600' => $b['visits'] >= 10 && $b['pct'] < 10])>{{ $b['pct'] }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
