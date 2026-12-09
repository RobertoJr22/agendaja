{{-- Detalhes de uma reserva de mesa/lugar (página do link privado e cartões da área do cliente). --}}
<div class="mt-4 rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/50">
    <div class="flex items-center gap-2 font-semibold">
        <flux:icon.user-group variant="mini" class="text-brand-600" />
        {{ $booking->summary() }}
    </div>
    <div class="mt-1 text-zinc-500">Das {{ $booking->starts_at->format('H:i') }} às {{ $booking->ends_at->format('H:i') }}</div>
    @if ($rules = $booking->zone?->rulesLine())
        <div class="mt-2 font-medium text-amber-700 dark:text-amber-400">{{ $rules }}</div>
    @endif
    <div class="mt-2 text-zinc-500">Paga o que consumir, no local.</div>
</div>
