<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-950">
        <div class="pointer-events-none fixed inset-x-0 top-0 h-96 bg-gradient-to-b from-brand-100/80 via-brand-50/30 to-transparent dark:from-brand-950/70 dark:via-brand-950/20"></div>

        <main class="relative">
            {{ $slot }}
        </main>

        <footer class="relative py-8 text-center text-xs text-zinc-400">
            Marcações por <a href="{{ route('home') }}" class="font-semibold text-zinc-500 hover:text-brand-600">Agenda<span class="text-brand-600">Já</span></a>
            <span class="mx-1.5">·</span><a href="{{ route('legal.terms') }}" class="hover:text-brand-600">Termos</a>
            <span class="mx-1.5">·</span><a href="{{ route('legal.privacy') }}" class="hover:text-brand-600">Privacidade</a>
        </footer>

        @fluxScripts
    </body>
</html>
