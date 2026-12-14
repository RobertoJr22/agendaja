@props(['booking'])
{{-- A promoção que valeu nesta marcação (o desconto já está no total). --}}
@if ($booking->promotion_id && ($promo = $booking->promotion))
    <div {{ $attributes->class('flex items-start gap-2 rounded-lg bg-pink-500/10 px-3 py-2 text-sm text-pink-800 dark:text-pink-200') }}>
        <flux:icon.gift variant="micro" class="mt-0.5 shrink-0" />
        <span><strong>{{ $promo->title() }}</strong>{{ $booking->promo_discount > 0 ? ' · −'.format_kz($booking->promo_discount).' no total' : '' }}{{ $promo->conditions ? ' · '.$promo->conditions : '' }}</span>
    </div>
@endif
