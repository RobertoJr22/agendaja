{{-- Detalhes de uma estadia (página do link privado e cartões da área do cliente). --}}
@php($w = $booking->business->stayWords())
<div class="mt-4 rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/50">
    <div class="flex items-center gap-2 font-semibold">
        <flux:icon.key variant="mini" class="text-brand-600" />
        {{ $booking->summary() }}
    </div>
    <div class="mt-2 grid grid-cols-2 gap-2 text-zinc-600 dark:text-zinc-400">
        <div>
            <div class="text-xs text-zinc-500">{{ $w['in'] }}</div>
            <div class="font-medium first-letter:uppercase">{{ $booking->starts_at->translatedFormat('D, j M') }}, {{ $booking->starts_at->format('H:i') }}</div>
        </div>
        <div>
            <div class="text-xs text-zinc-500">{{ $w['out'] }}</div>
            <div class="font-medium first-letter:uppercase">{{ $booking->ends_at->translatedFormat('D, j M') }}, {{ $booking->ends_at->format('H:i') }}</div>
        </div>
    </div>
    <div class="mt-3 flex justify-between border-t border-zinc-200 pt-3 font-bold dark:border-zinc-700">
        <span>Total <span class="text-xs font-normal text-zinc-500">(pago no local)</span></span>
        <span>{{ format_kz($booking->total_price) }}</span>
    </div>
</div>
