@props(['title'])

<x-layouts.public :title="$title">
    <article class="mx-auto w-full max-w-2xl px-4 pb-12 pt-8 sm:pt-14">
        <a href="{{ route('home') }}" class="mb-6 inline-flex items-center gap-1 text-sm text-zinc-500 hover:text-brand-600">
            <flux:icon.arrow-left variant="micro" /> {{ config('app.name') }}
        </a>

        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $title }}</h1>
        <p class="mt-1 text-sm text-zinc-500">
            Última atualização: {{ \Carbon\Carbon::parse(config('agendaja.legal_updated_at'))->translatedFormat('j \d\e F \d\e Y') }}
        </p>

        <div class="card mt-6 space-y-6 p-5 text-sm leading-relaxed text-zinc-700 sm:p-7 dark:text-zinc-300
                    [&_h2]:mb-2 [&_h2]:text-base [&_h2]:font-bold [&_h2]:text-zinc-900 dark:[&_h2]:text-zinc-100
                    [&_ul]:list-disc [&_ul]:space-y-1 [&_ul]:pl-5 [&_a]:text-brand-700 [&_a]:underline dark:[&_a]:text-brand-300">
            {{ $slot }}
        </div>
    </article>
</x-layouts.public>
