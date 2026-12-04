<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-950">
        <div class="pointer-events-none fixed inset-x-0 top-0 -z-0 h-72 bg-gradient-to-b from-brand-100/70 to-transparent dark:from-brand-950/60"></div>

        <header class="relative mx-auto flex max-w-5xl items-center justify-between px-4 py-5 sm:px-6">
            <x-app-logo />
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:button type="submit" variant="ghost" size="sm" icon="arrow-right-start-on-rectangle">Sair</flux:button>
            </form>
        </header>

        <main class="relative px-4 pb-16 pt-4 sm:px-6 sm:pt-10">
            {{ $slot }}
        </main>

        @fluxScripts
    </body>
</html>
