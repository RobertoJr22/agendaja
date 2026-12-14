@php($business = auth()->user()->business)
@php($inQueue = $business && $business->queue_open ? ($business->queueEntries()->active()->where('status', 'waiting')->count() ?: null) : null)
@php($openComplaints = $business?->complaints()->open()->count() ?: null)
@php($unreadNotice = $business?->notices()->unread()->first())
@php($unreadNotices = $unreadNotice ? $business->notices()->unread()->count() : null)
@php($newReviews = $business && ! $business->isContactOnly() ? ($business->reviews()->whereNull('reply')->where('created_at', '>=', now()->subDays(14))->count() ?: null) : null)
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-950">
        <flux:sidebar sticky stashable class="border-r border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ route('dashboard') }}" class="mr-5 flex items-center space-x-2" wire:navigate>
                <x-app-logo />
            </a>

            @if ($business)
                <div class="rounded-xl bg-brand-50 px-3 py-2.5 dark:bg-brand-950/60">
                    <div class="truncate text-sm font-semibold text-brand-900 dark:text-brand-100">{{ $business->name }}</div>
                    <a href="{{ url($business->slug) }}" target="_blank" class="mt-0.5 inline-flex max-w-full items-center gap-1 truncate text-xs text-brand-700 hover:underline dark:text-brand-300">
                        /{{ $business->slug }} <flux:icon.arrow-top-right-on-square variant="micro" class="size-3 shrink-0" />
                    </a>
                </div>
            @endif

            <flux:navlist variant="outline">
                <flux:navlist.group class="grid">
                    <flux:navlist.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>Painel</flux:navlist.item>
                    @if ($business?->isContactOnly())
                        <flux:navlist.item icon="queue-list" :href="route('catalog.index')" :current="request()->routeIs('catalog.*')" wire:navigate>{{ $business->catalogLabel() }}</flux:navlist.item>
                    @elseif ($business?->usesTables())
                        <flux:navlist.item icon="calendar-days" :href="route('reservations.index')" :current="request()->routeIs('reservations.*')" wire:navigate>Reservas</flux:navlist.item>
                        <flux:navlist.item icon="squares-2x2" :href="route('spots.index')" :current="request()->routeIs('spots.*')" wire:navigate>{{ ucfirst($business->spotWord(plural: true)) }}</flux:navlist.item>
                        <flux:navlist.item icon="queue-list" :href="route('catalog.index')" :current="request()->routeIs('catalog.*')" wire:navigate>{{ $business->catalogLabel() }}</flux:navlist.item>
                        <flux:navlist.item icon="users" :href="route('customers.index')" :current="request()->routeIs('customers.*')" wire:navigate>Clientes</flux:navlist.item>
                    @elseif ($business?->usesStays())
                        <flux:navlist.item icon="calendar-days" :href="route('stays.index')" :current="request()->routeIs('stays.*')" wire:navigate>Reservas</flux:navlist.item>
                        <flux:navlist.item icon="key" :href="route('units.index')" :current="request()->routeIs('units.*')" wire:navigate>{{ ucfirst($business->stayWords()['units']) }}</flux:navlist.item>
                        <flux:navlist.item icon="users" :href="route('customers.index')" :current="request()->routeIs('customers.*')" wire:navigate>Clientes</flux:navlist.item>
                    @else
                        <flux:navlist.item icon="calendar-days" :href="route('bookings.index')" :current="request()->routeIs('bookings.*')" wire:navigate>Marcações</flux:navlist.item>
                        <flux:navlist.item icon="users" :href="route('queue.index')" :current="request()->routeIs('queue.*')" :badge="$inQueue" wire:navigate>Fila{{ $business?->queue_open ? ' · aberta' : '' }}</flux:navlist.item>
                        <flux:navlist.item icon="scissors" :href="route('services.index')" :current="request()->routeIs('services.*')" wire:navigate>Serviços</flux:navlist.item>
                        <flux:navlist.item icon="user-group" :href="route('team.index')" :current="request()->routeIs('team.*')" wire:navigate>Equipa</flux:navlist.item>
                        <flux:navlist.item icon="users" :href="route('customers.index')" :current="request()->routeIs('customers.*')" wire:navigate>Clientes</flux:navlist.item>
                        <flux:navlist.item icon="chat-bubble-left-ellipsis" :href="route('complaints.index')" :current="request()->routeIs('complaints.*')" :badge="$openComplaints" badge:color="amber" wire:navigate>Reclamações</flux:navlist.item>
                    @endif
                    @if ($business)
                        <flux:navlist.item icon="photo" :href="route('posts.index')" :current="request()->routeIs('posts.*')" wire:navigate>Trabalhos</flux:navlist.item>
                        <flux:navlist.item icon="bolt" :href="route('deals.index')" :current="request()->routeIs('deals.*')" wire:navigate>Novidades</flux:navlist.item>
                    @endif
                    @if ($business && ! $business->isContactOnly())
                        <flux:navlist.item icon="gift" :href="route('promotions.index')" :current="request()->routeIs('promotions.*')" wire:navigate>Promoções</flux:navlist.item>
                    @endif
                    @if ($business && ! $business->isContactOnly())
                        <flux:navlist.item icon="star" :href="route('reviews.index')" :current="request()->routeIs('reviews.*')" :badge="$newReviews" wire:navigate>Avaliações</flux:navlist.item>
                    @endif
                    <flux:navlist.item icon="clock" :href="route('schedule.index')" :current="request()->routeIs('schedule.*')" wire:navigate>Horários</flux:navlist.item>
                    <flux:navlist.item icon="megaphone" :href="route('notices.index')" :current="request()->routeIs('notices.*')" :badge="$unreadNotices" badge:color="red" wire:navigate>Avisos do AgendaJá</flux:navlist.item>
                    <flux:navlist.item icon="building-storefront" :href="route('business.settings')" :current="request()->routeIs('business.settings')" wire:navigate>Negócio</flux:navlist.item>
                </flux:navlist.group>
            </flux:navlist>

            <flux:spacer />

            <!-- Definições da conta (perfil, segurança, notificações, aparência, privacidade) -->
            <flux:navlist>
                <flux:navlist.item icon="cog-6-tooth" :href="route('settings.profile')" :current="request()->routeIs('settings.*')" wire:navigate>Definições</flux:navlist.item>
            </flux:navlist>

            <!-- Notificações (computador) -->
            <div class="hidden items-center gap-2 lg:flex">
                <livewire:notifications.bell place="sidebar" />
                <a href="{{ route('notifications.index') }}" wire:navigate class="text-sm text-zinc-600 hover:text-brand-600 dark:text-zinc-300">Notificações</a>
            </div>

            <!-- Menu do utilizador (computador) -->
            <flux:dropdown position="bottom" align="start">
                <flux:profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevrons-up-down"
                />
                <x-user-menu />
            </flux:dropdown>
        </flux:sidebar>

        <!-- Cabeçalho (telemóvel) -->
        <flux:header class="border-b border-zinc-200 bg-white lg:hidden dark:border-zinc-800 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <a href="{{ route('dashboard') }}" class="ml-2" wire:navigate>
                <x-app-logo />
            </a>

            <flux:spacer />

            <livewire:notifications.bell />

            <flux:dropdown position="top" align="end">
                <flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" />
                <x-user-menu />
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        <flux:toast />

        @fluxScripts
    </body>
</html>
