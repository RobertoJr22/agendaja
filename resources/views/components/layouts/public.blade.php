<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-950">
        <div class="pointer-events-none fixed inset-x-0 top-0 h-96 bg-gradient-to-b from-brand-100/80 via-brand-50/30 to-transparent dark:from-brand-950/70 dark:via-brand-950/20"></div>

        {{-- Barra de conta: entrar, ou ir para a área de cada tipo de conta --}}
        <nav class="relative mx-auto flex max-w-5xl items-center justify-between gap-2 px-4 pt-4 sm:px-6">
            <a href="{{ route('home') }}" class="min-w-0 shrink opacity-80 transition hover:opacity-100"><x-app-logo /></a>
            <div class="flex shrink-0 items-center gap-1 text-sm sm:gap-2">
                <flux:button size="sm" variant="ghost" icon="photo" :href="route('feed')" class="max-sm:!px-2">
                    <span class="max-sm:sr-only">Vitrine</span>
                </flux:button>
                <flux:button size="sm" variant="ghost" icon="magnifying-glass" :href="route('explore')" class="max-sm:!px-2">
                    <span class="max-sm:sr-only">Explorar</span>
                </flux:button>
                @auth
                    <livewire:notifications.bell />
                    <flux:button size="sm" variant="ghost" icon="{{ auth()->user()->isClient() ? 'calendar-days' : 'home' }}" :href="route(auth()->user()->homeRoute())" class="max-sm:!px-2">
                        <span class="max-sm:sr-only">{{ auth()->user()->isClient() ? 'As minhas marcações' : 'Painel' }}</span>
                    </flux:button>
                @else
                    <flux:button size="sm" variant="ghost" :href="route('login')">Entrar</flux:button>
                    <flux:button size="sm" :href="route('register')" class="max-sm:hidden">Criar conta</flux:button>
                @endauth
            </div>
        </nav>

        <main class="relative">
            {{ $slot }}
        </main>

        <footer class="relative py-8 text-center text-xs text-zinc-400">
            Marcações por <a href="{{ route('home') }}" class="font-semibold text-zinc-500 hover:text-brand-600">Agenda<span class="text-brand-600">Já</span></a>
            <span class="mx-1.5">·</span><a href="{{ route('legal.terms') }}" class="hover:text-brand-600">Termos</a>
            <span class="mx-1.5">·</span><a href="{{ route('report') }}" class="hover:text-brand-600">Reportar um problema</a>
            <span class="mx-1.5">·</span><a href="{{ route('legal.privacy') }}" class="hover:text-brand-600">Privacidade</a>
        </footer>

        @fluxScripts
    </body>
</html>
