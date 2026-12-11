<flux:menu class="w-[220px]">
    <flux:menu.radio.group>
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-brand-100 font-semibold text-brand-800 dark:bg-brand-900 dark:text-brand-100">
                {{ auth()->user()->initials() }}
            </span>
            <div class="grid flex-1 leading-tight">
                <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                <span class="truncate text-xs text-zinc-500">{{ auth()->user()->email }}</span>
            </div>
        </div>
    </flux:menu.radio.group>

    <flux:menu.separator />

    <flux:menu.item :href="route('settings.profile')" icon="cog" wire:navigate>Definições da conta</flux:menu.item>
    <flux:menu.item :href="route('notifications.index')" icon="bell" wire:navigate>Notificações</flux:menu.item>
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
