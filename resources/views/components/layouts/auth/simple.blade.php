<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-950">
        <div class="pointer-events-none fixed inset-x-0 top-0 h-80 bg-gradient-to-b from-brand-100/70 to-transparent dark:from-brand-950/60"></div>

        <div class="relative flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-6 animate-fade-up">
                <a href="{{ route('home') }}" class="mx-auto" wire:navigate>
                    <x-app-logo class="scale-110" />
                </a>
                <div class="card flex flex-col gap-6 p-6 sm:p-8">
                    {{ $slot }}
                </div>
            </div>
        </div>
        @fluxScripts
    </body>
</html>
