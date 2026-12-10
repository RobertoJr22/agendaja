{{-- Selos ganhos por um negócio (App\Support\Badges). Uso: <x-badges :business="$b" :limit="1" size="sm" /> --}}
@props(['business', 'limit' => null, 'size' => 'md'])

@php($earned = \App\Support\Badges::for($business))
@php($earned = $limit ? array_slice($earned, 0, $limit) : $earned)

@if ($earned)
    <span {{ $attributes->class('inline-flex flex-wrap gap-1.5') }}>
        @foreach ($earned as $badge)
            <span title="{{ $badge['hint'] }}" @class([
                'inline-flex items-center gap-1 rounded-full font-semibold',
                'bg-amber-400/15 text-amber-700 ring-1 ring-amber-400/40 dark:text-amber-300' => $badge['key'] === 'top',
                'bg-brand-50 text-brand-700 ring-1 ring-brand-200 dark:bg-brand-950 dark:text-brand-300 dark:ring-brand-800' => $badge['key'] !== 'top',
                'px-2.5 py-0.5 text-xs' => $size === 'md',
                'px-2 py-px text-[11px]' => $size === 'sm',
            ])><flux:icon :name="$badge['icon']" variant="micro" class="size-3.5" /> {{ $badge['label'] }}</span>
        @endforeach
    </span>
@endif
