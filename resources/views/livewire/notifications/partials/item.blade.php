{{-- Uma notificação (sininho e página Notificações). Tocar abre a página certa e marca como lida. --}}
<a href="{{ route('notifications.open', $n) }}" wire:key="n-{{ $n->id }}" @class([
    'flex gap-3 border-b border-zinc-100 px-4 py-3 text-sm transition last:border-0 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800/50',
    'bg-brand-50/60 dark:bg-brand-950/30' => ! $n->read_at,
])>
    <span @class([
        'flex size-9 shrink-0 items-center justify-center rounded-full',
        'bg-red-100 text-red-600 dark:bg-red-950 dark:text-red-300' => in_array($n->icon, ['exclamation-triangle', 'no-symbol', 'x-circle'], true),
        'bg-brand-100 text-brand-700 dark:bg-brand-950 dark:text-brand-300' => ! in_array($n->icon, ['exclamation-triangle', 'no-symbol', 'x-circle'], true),
    ])>
        <flux:icon :name="$n->icon ?: 'bell'" variant="mini" />
    </span>
    <span class="min-w-0 flex-1">
        <span class="block font-semibold leading-snug">{{ $n->title }}</span>
        <span class="mt-0.5 line-clamp-2 block text-zinc-600 dark:text-zinc-400">{{ $n->body }}</span>
        <span class="mt-1 block text-xs text-zinc-400">{{ $n->created_at->diffForHumans() }}</span>
    </span>
    @unless ($n->read_at)
        <span class="mt-1.5 size-2 shrink-0 rounded-full bg-brand-600" aria-label="Por ler"></span>
    @endunless
</a>
