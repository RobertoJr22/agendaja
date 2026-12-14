{{-- Resumo da estadia (ao lado, no computador). --}}
@php($w = $business->stayWords())
<h2 class="mb-4 font-bold">A sua reserva</h2>
<dl class="space-y-3 text-sm">
    <div class="flex items-center gap-2">
        <flux:icon.calendar-days variant="mini" class="text-zinc-400" />
        <dd>
            @if ($this->stayQuote)
                <span class="first-letter:uppercase">{{ $this->stayLabel }}</span>
                <span class="text-zinc-500">· {{ $this->stayAmount }}</span>
            @else
                <span class="text-zinc-500">Escolha {{ $rentPeriod === 'day' ? 'as datas' : 'quando' }}</span>
            @endif
        </dd>
    </div>
    <div class="flex items-center gap-2">
        <flux:icon.user-group variant="mini" class="text-zinc-400" />
        <dd>{{ $guests === 1 ? '1 pessoa' : $guests.' pessoas' }}</dd>
    </div>
    <div class="flex items-center gap-2">
        <flux:icon.key variant="mini" class="text-zinc-400" />
        <dd>{{ $this->chosenStay['type']->name ?? 'Escolha '.($w['unit'] === 'viatura' ? 'a ' : 'o ').$w['unit'] }}</dd>
    </div>
</dl>
@if ($this->chosenStay)
    <div class="mt-4 flex items-end justify-between border-t border-zinc-100 pt-4 dark:border-zinc-800">
        <span class="text-sm text-zinc-500">{{ $this->stayQuote['qty'] }} × {{ format_kz($this->chosenStay['type']->priceFor($rentPeriod)) }}</span>
        <span class="text-xl font-extrabold">{{ format_kz($this->chosenStay['total'] - ($this->promo['discount'] ?? 0)) }}</span>
    </div>
    @if ($promo = $this->promo)
        <div class="mt-2 flex justify-between gap-3 text-sm text-pink-600 dark:text-pink-300">
            <span class="inline-flex min-w-0 items-center gap-1"><flux:icon.gift variant="micro" class="shrink-0" /> <span class="truncate">{{ $promo['promotion']->title() }}</span></span>
            <span class="shrink-0 font-medium">{{ $promo['discount'] > 0 ? '−'.format_kz($promo['discount']) : 'Oferta' }}</span>
        </div>
    @endif
@endif
<p class="mt-4 border-t border-zinc-100 pt-4 text-sm text-zinc-500 dark:border-zinc-800">Sem pagamento agora: paga no local, {{ $w['unit'] === 'viatura' ? 'no levantamento' : 'à chegada' }}.</p>
<div class="mt-5 flex gap-2">
    @if ($step > 1)
        <flux:button variant="ghost" icon="arrow-left" wire:click="back">Voltar</flux:button>
    @endif
    <div class="flex-1">@include('livewire.booking.partials.next-button', ['chosen' => $this->chosen, 'reserving' => true, 'full' => true])</div>
</div>
