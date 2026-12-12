@props(['heading' => '', 'subheading' => ''])
{{-- Definições (/definicoes): menu à esquerda (no telemóvel, em cima) e a página escolhida. --}}
@php
    $user = auth()->user();
    $groups = [
        'A sua conta' => [
            ['settings.profile', 'Perfil', 'user-circle'],
            ['settings.security', 'Segurança', 'lock-closed'],
            ['settings.notifications', 'Notificações', 'bell'],
            ['settings.appearance', 'Aparência', 'swatch'],
            ['settings.privacy', 'Privacidade e dados', 'shield-check'],
        ],
    ];

    if (! $user->isClient() && $user->business) {
        $groups['O seu negócio'] = [
            ['business.settings', 'Dados, regras e sinal', 'building-storefront'],
            ['schedule.index', 'Horários', 'clock'],
        ];
    }
@endphp

<div class="mx-auto w-full max-w-4xl">
    <div class="mb-6">
        <h1 class="text-2xl font-extrabold tracking-tight">Definições</h1>
    </div>

    <div class="flex items-start gap-8 max-md:flex-col">
        <nav class="w-full shrink-0 md:sticky md:top-6 md:w-56" aria-label="Definições">
            {{-- Telemóvel: separadores que deslizam --}}
            <div class="-mx-4 flex gap-1 overflow-x-auto px-4 pb-1 md:hidden">
                @foreach (collect($groups)->flatten(1) as [$route, $label, $icon])
                    <a href="{{ route($route) }}" wire:navigate @class([
                        'inline-flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold transition',
                        'bg-brand-600 text-white' => request()->routeIs($route),
                        'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' => ! request()->routeIs($route),
                    ])><flux:icon :name="$icon" variant="micro" /> {{ $label }}</a>
                @endforeach
            </div>

            {{-- Computador: menu ao lado --}}
            <div class="hidden space-y-5 md:block">
                @foreach ($groups as $title => $items)
                    <div>
                        <div class="mb-1 px-3 text-xs font-semibold uppercase tracking-wide text-zinc-400">{{ $title }}</div>
                        @foreach ($items as [$route, $label, $icon])
                            <a href="{{ route($route) }}" wire:navigate @class([
                                'flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition',
                                'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300' => request()->routeIs($route),
                                'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' => ! request()->routeIs($route),
                            ])><flux:icon :name="$icon" variant="mini" class="shrink-0" /> {{ $label }}</a>
                        @endforeach
                    </div>
                @endforeach

                <div class="space-y-1 border-t border-zinc-200 pt-4 text-sm dark:border-zinc-800">
                    <a href="{{ route('report') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-1.5 text-zinc-500 hover:text-brand-600"><flux:icon.flag variant="mini" /> Reportar um problema</a>
                    <a href="{{ route('legal.terms') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-1.5 text-zinc-500 hover:text-brand-600"><flux:icon.document-text variant="mini" /> Termos</a>
                    <a href="{{ route('legal.privacy') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-1.5 text-zinc-500 hover:text-brand-600"><flux:icon.eye-slash variant="mini" /> Política de privacidade</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-1.5 text-zinc-500 hover:text-red-600"><flux:icon.arrow-right-start-on-rectangle variant="mini" /> Sair</button>
                    </form>
                </div>
            </div>
        </nav>

        <div class="w-full min-w-0 flex-1 space-y-6">
            @if ($heading)
                <div>
                    <h2 class="text-lg font-bold">{{ $heading }}</h2>
                    @if ($subheading)<p class="text-sm text-zinc-500">{{ $subheading }}</p>@endif
                </div>
            @endif

            {{ $slot }}

            {{-- Telemóvel: ajuda e sair no fim --}}
            <div class="flex flex-wrap gap-x-4 gap-y-2 border-t border-zinc-200 pt-4 text-sm md:hidden dark:border-zinc-800">
                <a href="{{ route('report') }}" class="text-zinc-500">Reportar um problema</a>
                <a href="{{ route('legal.terms') }}" class="text-zinc-500">Termos</a>
                <a href="{{ route('legal.privacy') }}" class="text-zinc-500">Privacidade</a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="text-zinc-500">Sair</button></form>
            </div>
        </div>
    </div>
</div>
