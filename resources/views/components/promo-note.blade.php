@props(['booking'])
{{-- A promoção que valeu nesta marcação (o dono aplica a oferta ao receber). --}}
@if ($booking->promotion_id && ($promo = $booking->promotion))
    <div {{ $attributes->class('flex items-start gap-2 rounded-lg bg-pink-500/10 px-3 py-2 text-sm text-pink-800 dark:text-pink-200') }}>
        <flux:icon.gift variant="micro" class="mt-0.5 shrink-0" />
        <span><strong>Oferta:</strong> {{ $promo->offer }}{{ $promo->conditions ? ' · '.$promo->conditions : '' }}</span>
    </div>
@endif
