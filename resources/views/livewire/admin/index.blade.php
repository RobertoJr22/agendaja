<?php

use App\Enums\AccountType;
use App\Enums\BookingStatus;
use App\Enums\BusinessMode;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Complaint;
use App\Models\Deal;
use App\Models\Post;
use App\Models\PostSave;
use App\Models\QueueEntry;
use App\Models\Review;
use App\Models\User;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/** Resumo da plataforma: contas, negócios, marcações, envolvimento e o que precisa de atenção. */
new #[Layout('components.layouts.admin')] #[Title('Administração')] class extends Component {
    #[Computed]
    public function stats(): array
    {
        $week = now()->subDays(7);
        $month = now()->subDays(30);
        $bookings30 = Booking::query()->where('created_at', '>=', $month);
        $done30 = (clone $bookings30)->whereIn('status', [BookingStatus::Completed, BookingStatus::NoShow])->count();

        return [
            'clients' => User::query()->where('account_type', AccountType::Client)->count(),
            'clientsWeek' => User::query()->where('account_type', AccountType::Client)->where('created_at', '>=', $week)->count(),
            'owners' => User::query()->where('account_type', AccountType::Business)->count(),
            'businesses' => Business::query()->count(),
            'businessesWeek' => Business::query()->where('created_at', '>=', $week)->count(),
            'listed' => Business::query()->listed()->count(),
            'suspended' => Business::query()->whereNotNull('suspended_at')->count(),
            'blocked' => User::query()->whereNotNull('blocked_at')->count(),
            'bookingsToday' => Booking::query()->whereDate('starts_at', today())->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])->count(),
            'bookingsWeek' => Booking::query()->where('created_at', '>=', $week)->count(),
            'bookings30' => (clone $bookings30)->count(),
            'cancelled30' => (clone $bookings30)->where('status', BookingStatus::Cancelled)->count(),
            'noShowRate' => $done30 ? round((clone $bookings30)->where('status', BookingStatus::NoShow)->count() / $done30 * 100) : 0,
            'value30' => (float) Booking::query()->where('status', BookingStatus::Completed)->where('starts_at', '>=', $month)->sum('total_price'),
            'reviews30' => Review::query()->where('created_at', '>=', $month)->count(),
            'rating30' => (float) Review::query()->where('created_at', '>=', $month)->avg('rating'),
            'posts30' => Post::query()->where('created_at', '>=', $month)->count(),
            'saves30' => PostSave::query()->where('created_at', '>=', $month)->count(),
            'deals' => Deal::query()->active()->count(),
            'queueToday' => QueueEntry::query()->where('created_at', '>=', today())->count(),
            'toModerate' => Post::query()->where('reports_count', '>', 0)->whereNull('moderated_at')->count(),
            'openComplaints' => Complaint::query()->open()->count(),
            'newReports' => \App\Models\ProblemReport::query()->where('status', 'new')->count(),
            'urgentReports' => \App\Models\ProblemReport::query()->whereIn('status', ['new', 'reviewing'])->whereIn('category', ['safety', 'fraud'])->count(),
        ];
    }

    /** Marcações criadas por dia, nos últimos 14 dias. */
    #[Computed]
    public function perDay(): array
    {
        $counts = Booking::query()->where('created_at', '>=', today()->subDays(13))->get(['created_at'])
            ->countBy(fn ($b) => $b->created_at->toDateString());

        return collect(range(13, 0))->map(fn ($i) => today()->subDays($i))
            ->map(fn ($d) => ['day' => $d, 'count' => $counts[$d->toDateString()] ?? 0])->all();
    }

    #[Computed]
    public function byMode(): array
    {
        $counts = Business::query()->selectRaw('mode, count(*) as total')->groupBy('mode')->pluck('total', 'mode');

        return collect(BusinessMode::cases())->mapWithKeys(fn ($m) => [$m->label() => (int) ($counts[$m->value] ?? 0) + ($m === BusinessMode::Service ? (int) ($counts[''] ?? 0) : 0)])->all();
    }

    #[Computed]
    public function byMunicipality()
    {
        return Business::query()->whereNotNull('municipality')->selectRaw('municipality, count(*) as total')
            ->groupBy('municipality')->orderByDesc('total')->limit(8)->pluck('total', 'municipality');
    }

    #[Computed]
    public function latest()
    {
        return Business::query()->with('owner')->withCount('bookings')->latest()->limit(8)->get();
    }
}; ?>

@php($s = $this->stats)

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight">Resumo</h1>
        <p class="text-sm text-zinc-500">Como está o AgendaJá hoje.</p>
    </div>

    {{-- Cópia de segurança: avisa se a última tem mais de 2 dias (ou nunca houve) --}}
    @php($lastBackup = ($b = \Illuminate\Support\Facades\Cache::get('backup:last')) ? \Illuminate\Support\Carbon::parse($b) : null)
    <div @class([
        'flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm',
        'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200' => $lastBackup && $lastBackup->gt(now()->subDays(2)),
        'bg-red-50 text-red-800 dark:bg-red-950/40 dark:text-red-200' => ! $lastBackup || $lastBackup->lte(now()->subDays(2)),
    ])>
        <flux:icon.circle-stack variant="mini" />
        {{ $lastBackup ? 'Última cópia de segurança: '.$lastBackup->diffForHumans().'.' : 'Ainda não há cópia de segurança. Confirme que o agendador está a correr (backup:run às 03:00).' }}
    </div>

    {{-- Precisa de atenção --}}
    @if ($s['toModerate'] || $s['openComplaints'] || $s['newReports'] || $s['urgentReports'])
        <div class="flex flex-wrap gap-3">
            @if ($s['urgentReports'])
                <a href="{{ route('admin.reports') }}" wire:navigate class="flex items-center gap-2 rounded-xl bg-red-600 px-4 py-3 text-sm font-semibold text-white">
                    <flux:icon.exclamation-triangle variant="mini" /> {{ $s['urgentReports'] }} {{ $s['urgentReports'] === 1 ? 'reporte grave' : 'reportes graves' }} (perigo ou burla)
                </a>
            @endif
            @if ($s['newReports'])
                <a href="{{ route('admin.reports') }}" wire:navigate class="flex items-center gap-2 rounded-xl bg-blue-50 px-4 py-3 text-sm font-semibold text-blue-800 ring-1 ring-blue-200 dark:bg-blue-950/40 dark:text-blue-200 dark:ring-blue-900">
                    <flux:icon.inbox variant="mini" /> {{ $s['newReports'] }} {{ $s['newReports'] === 1 ? 'reporte novo' : 'reportes novos' }}
                </a>
            @endif
            @if ($s['toModerate'])
                <a href="{{ route('admin.moderation') }}" wire:navigate class="flex items-center gap-2 rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-800 ring-1 ring-red-200 dark:bg-red-950/40 dark:text-red-200 dark:ring-red-900">
                    <flux:icon.flag variant="mini" /> {{ $s['toModerate'] }} {{ $s['toModerate'] === 1 ? 'publicação denunciada' : 'publicações denunciadas' }} para rever
                </a>
            @endif
            @if ($s['openComplaints'])
                <a href="{{ route('admin.bookings', ['ver' => 'reclamacoes']) }}" wire:navigate class="flex items-center gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-200 dark:ring-amber-900">
                    <flux:icon.chat-bubble-left-ellipsis variant="mini" /> {{ $s['openComplaints'] }} {{ $s['openComplaints'] === 1 ? 'reclamação aberta' : 'reclamações abertas' }}
                </a>
            @endif
        </div>
    @endif

    {{-- Números principais --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([
            ['Clientes', number_format($s['clients'], 0, ',', '.'), '+'.$s['clientsWeek'].' esta semana', 'users'],
            ['Negócios', number_format($s['businesses'], 0, ',', '.'), $s['listed'].' visíveis · +'.$s['businessesWeek'].' esta semana', 'building-storefront'],
            ['Marcações (30 dias)', number_format($s['bookings30'], 0, ',', '.'), $s['bookingsToday'].' hoje · '.$s['bookingsWeek'].' esta semana', 'calendar-days'],
            ['Faturado nos negócios (30 dias)', format_kz($s['value30']), 'marcações concluídas', 'banknotes'],
        ] as [$label, $value, $sub, $icon])
            <div class="card p-4">
                <div class="flex items-center justify-between text-xs font-medium text-zinc-500">{{ $label }} <flux:icon :name="$icon" variant="micro" /></div>
                <div class="mt-2 text-2xl font-extrabold tracking-tight">{{ $value }}</div>
                <div class="mt-0.5 text-xs text-zinc-500">{{ $sub }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- Marcações por dia --}}
        <div class="card p-5 lg:col-span-2">
            <h2 class="font-bold">Marcações criadas por dia</h2>
            <p class="text-xs text-zinc-500">Últimos 14 dias</p>
            @php($max = max(1, collect($this->perDay)->max('count')))
            <div class="mt-4 flex h-40 items-end gap-1.5">
                @foreach ($this->perDay as $d)
                    <div class="flex flex-1 flex-col items-center gap-1" title="{{ $d['day']->translatedFormat('j M') }}: {{ $d['count'] }}">
                        <span class="text-[10px] text-zinc-500">{{ $d['count'] ?: '' }}</span>
                        <div class="w-full rounded-t bg-brand-500" style="height: {{ max(2, round($d['count'] / $max * 120)) }}px"></div>
                        <span class="text-[10px] text-zinc-400">{{ $d['day']->format('j') }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Saúde --}}
        <div class="card space-y-3 p-5 text-sm">
            <h2 class="font-bold">Qualidade (30 dias)</h2>
            <div class="flex justify-between"><span class="text-zinc-500">Canceladas</span><span class="font-semibold">{{ $s['cancelled30'] }}</span></div>
            <div class="flex justify-between"><span class="text-zinc-500">Faltas</span><span class="font-semibold">{{ $s['noShowRate'] }}%</span></div>
            <div class="flex justify-between"><span class="text-zinc-500">Avaliações</span><span class="font-semibold">{{ $s['reviews30'] }}{{ $s['reviews30'] ? ' · ★ '.number_format($s['rating30'], 1, ',', '') : '' }}</span></div>
            <div class="flex justify-between"><span class="text-zinc-500">Publicações na Vitrine</span><span class="font-semibold">{{ $s['posts30'] }}</span></div>
            <div class="flex justify-between"><span class="text-zinc-500">Guardados</span><span class="font-semibold">{{ $s['saves30'] }}</span></div>
            <div class="flex justify-between"><span class="text-zinc-500">Novidades ativas</span><span class="font-semibold">{{ $s['deals'] }}</span></div>
            <div class="flex justify-between"><span class="text-zinc-500">Pessoas na fila hoje</span><span class="font-semibold">{{ $s['queueToday'] }}</span></div>
            <div class="flex justify-between border-t border-zinc-100 pt-3 dark:border-zinc-800"><span class="text-zinc-500">Negócios suspensos</span><span class="font-semibold">{{ $s['suspended'] }}</span></div>
            <div class="flex justify-between"><span class="text-zinc-500">Contas bloqueadas</span><span class="font-semibold">{{ $s['blocked'] }}</span></div>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="card p-5 text-sm">
            <h2 class="mb-3 font-bold">Negócios por modelo</h2>
            @foreach ($this->byMode as $label => $count)
                <div class="flex justify-between py-1"><span class="text-zinc-500">{{ $label }}</span><span class="font-semibold">{{ $count }}</span></div>
            @endforeach
        </div>
        <div class="card p-5 text-sm">
            <h2 class="mb-3 font-bold">Municípios com mais negócios</h2>
            @forelse ($this->byMunicipality as $name => $count)
                <div class="flex justify-between py-1"><span class="text-zinc-500">{{ $name }}</span><span class="font-semibold">{{ $count }}</span></div>
            @empty
                <p class="text-zinc-500">Ainda sem dados.</p>
            @endforelse
        </div>
        <div class="card p-5 text-sm">
            <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">Últimos negócios</h2><a href="{{ route('admin.businesses') }}" wire:navigate class="text-xs text-brand-600 hover:underline">Ver todos</a></div>
            @foreach ($this->latest as $b)
                <div wire:key="nb-{{ $b->id }}" class="flex justify-between gap-2 py-1">
                    <span class="truncate">{{ $b->name }}</span>
                    <span class="shrink-0 text-zinc-500">{{ $b->created_at->diffForHumans(short: true) }}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>
