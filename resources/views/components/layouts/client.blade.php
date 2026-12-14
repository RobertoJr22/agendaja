<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-950">
        <div class="pointer-events-none fixed inset-x-0 top-0 h-80 bg-gradient-to-b from-brand-100/70 via-brand-50/20 to-transparent dark:from-brand-950/60 dark:via-brand-950/10"></div>

        {{-- Cabeçalho da área do cliente --}}
        <header class="relative z-40 border-b border-zinc-200/70 bg-white/70 backdrop-blur-lg dark:border-zinc-800/70 dark:bg-zinc-900/70">
            <div class="mx-auto flex max-w-3xl items-center gap-3 px-4 py-3">
                <a href="{{ route('home') }}" wire:navigate><x-app-logo /></a>
                <flux:spacer />
                <livewire:notifications.bell />
                <flux:dropdown position="bottom" align="end">
                    <flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" />
                    <flux:menu class="w-[220px]">
                        <div class="px-2 py-1.5 text-sm">
                            <div class="truncate font-semibold">{{ auth()->user()->name }}</div>
                            <div class="truncate text-xs text-zinc-500">{{ auth()->user()->contactLine() }}</div>
                        </div>
                        <flux:menu.separator />
                        <flux:menu.item :href="route('client.home')" icon="calendar-days" wire:navigate>As minhas marcações</flux:menu.item>
                        <flux:menu.item :href="route('client.favorites')" icon="heart" wire:navigate>Favoritos</flux:menu.item>
                        <flux:menu.item :href="route('client.offers')" icon="gift" wire:navigate>Ofertas</flux:menu.item>
                        <flux:menu.item :href="route('notifications.index')" icon="bell" wire:navigate>Notificações</flux:menu.item>
                        <flux:menu.item :href="route('settings.profile')" icon="cog-6-tooth" wire:navigate>Definições</flux:menu.item>
                        <flux:menu.item :href="route('report')" icon="flag">Reportar um problema</flux:menu.item>
                        @if (auth()->user()->is_admin)
                            <flux:menu.item :href="route('admin.index')" icon="shield-check" wire:navigate>Administração</flux:menu.item>
                        @endif
                        <flux:menu.separator />
                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">Sair</flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            </div>

            {{-- Separadores --}}
            <nav class="mx-auto flex max-w-3xl gap-1 overflow-x-auto px-4" aria-label="Área do cliente">
                @foreach ([
                    ['feed', 'Trabalhos', 'photo'],
                    ['explore', 'Explorar', 'magnifying-glass'],
                    ['client.home', 'Marcações', 'calendar-days'],
                    ['client.favorites', 'Favoritos', 'heart'],
                    ['settings.profile', 'Perfil', 'user-circle'],
                ] as [$route, $label, $icon])
                    <a href="{{ route($route) }}" wire:navigate @class([
                        'inline-flex shrink-0 items-center gap-1.5 border-b-2 px-3 pb-2.5 pt-1 text-sm font-semibold transition',
                        'border-brand-600 text-brand-700 dark:text-brand-300' => request()->routeIs($route === 'settings.profile' ? 'settings.*' : $route),
                        'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => ! request()->routeIs($route === 'settings.profile' ? 'settings.*' : $route),
                    ])>
                        <flux:icon :name="$icon" variant="micro" /> {{ $label }}
                    </a>
                @endforeach
            </nav>
        </header>

        <main class="relative mx-auto w-full max-w-3xl px-4 pb-16 pt-6">
            @unless (! auth()->user()->email || auth()->user()->hasVerifiedEmail())
                <div class="mb-5 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100">
                    <flux:icon.envelope variant="mini" class="mt-0.5 shrink-0" />
                    <span class="flex-1">Confirme o seu email ({{ auth()->user()->email }}) com o link que lhe enviámos. As marcações antigas feitas com este email passam para a sua conta.</span>
                    <a href="{{ route('verification.notice') }}" class="shrink-0 font-semibold underline" wire:navigate>Reenviar</a>
                </div>
            @endunless

            {{ $slot }}
        </main>

        <footer class="relative pb-8 text-center text-xs text-zinc-400">
            <a href="{{ route('legal.terms') }}" class="hover:text-brand-600">Termos</a>
            <span class="mx-1.5">·</span><a href="{{ route('legal.privacy') }}" class="hover:text-brand-600">Privacidade</a>
            <span class="mx-1.5">·</span><a href="{{ route('report') }}" class="hover:text-brand-600">Reportar um problema</a>
        </footer>

        <flux:toast />

        @fluxScripts
    </body>
</html>
