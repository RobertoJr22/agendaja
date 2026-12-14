<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-950">
        @php($toModerate = \App\Models\Post::query()->where('reports_count', '>', 0)->whereNull('moderated_at')->count())
        @php($newReports = \App\Models\ProblemReport::query()->where('status', 'new')->count())
        @php($toReview = \App\Models\Promotion::query()->where('status', 'pending')->count())

        {{-- Cabeçalho da administração --}}
        <header class="relative z-40 border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
                <a href="{{ route('admin.index') }}" wire:navigate><x-app-logo /></a>
                <flux:badge color="red" size="sm">Administração</flux:badge>
                <flux:spacer />
                <a href="{{ route('home') }}" class="text-sm text-zinc-500 hover:text-brand-600">Ver o site</a>
                <livewire:notifications.bell />
                <flux:dropdown position="bottom" align="end">
                    <flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" />
                    <flux:menu class="w-[220px]">
                        <div class="px-2 py-1.5 text-sm">
                            <div class="truncate font-semibold">{{ auth()->user()->name }}</div>
                            <div class="truncate text-xs text-zinc-500">{{ auth()->user()->email }}</div>
                        </div>
                        <flux:menu.separator />
                        <flux:menu.item :href="auth()->user()->isClient() ? route('client.home') : route('dashboard')" icon="arrow-uturn-left" wire:navigate>A minha conta</flux:menu.item>
                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">Sair</flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            </div>

            <nav class="mx-auto flex max-w-6xl gap-1 overflow-x-auto px-4 [scrollbar-width:none]" aria-label="Administração">
                @foreach ([
                    ['admin.index', 'Resumo', 'chart-bar', null],
                    ['admin.reports', 'Reportes', 'inbox', $newReports ?: null],
                    ['admin.businesses', 'Negócios', 'building-storefront', null],
                    ['admin.users', 'Utilizadores', 'users', null],
                    ['admin.moderation', 'Moderação', 'flag', $toModerate ?: null],
                    ['admin.promotions', 'Promoções', 'gift', $toReview ?: null],
                    ['admin.bookings', 'Marcações', 'calendar-days', null],
                    ['admin.funnel', 'Funil', 'funnel', null],
                    ['admin.log', 'Registo', 'clipboard-document-list', null],
                ] as [$route, $label, $icon, $badge])
                    <a href="{{ route($route) }}" wire:navigate @class([
                        'inline-flex shrink-0 items-center gap-1.5 border-b-2 px-3 pb-2.5 pt-1 text-sm font-semibold transition',
                        'border-brand-600 text-brand-700 dark:text-brand-300' => request()->routeIs($route),
                        'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => ! request()->routeIs($route),
                    ])>
                        <flux:icon :name="$icon" variant="micro" /> {{ $label }}
                        @if ($badge)<span class="rounded-full bg-red-600 px-1.5 text-[11px] text-white">{{ $badge }}</span>@endif
                    </a>
                @endforeach
            </nav>
        </header>

        <main class="mx-auto w-full max-w-6xl px-4 pb-16 pt-6">
            {{ $slot }}
        </main>

        <flux:toast />

        @fluxScripts
    </body>
</html>
