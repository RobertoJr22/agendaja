{{-- Resumo da estadia (ao lado, no computador). --}}
@php($w = $business->stayWords())
<h2 class="mb-4 font-bold">A sua reserva</h2>
<dl class="space-y-3 text-sm">
    <div class="flex items-center gap-2">
        <flux:icon.calendar-days variant="mini" class="text-zinc-400" />
        <dd>
            @if ($this->stayRange)
                {{ \Carbon\CarbonImmutable::parse($stayIn)->translatedFormat('j M') }} – {{ \Carbon\CarbonImmutable::parse($stayOut)->translatedFormat('j M') }}
                <span class="text-zinc-500">· {{ $this->stayRange[2] }} {{ $this->stayRange[2] === 1 ? $w['per'] : $w['pers'] }}</span>
            @else
                <span class="text-zinc-500">Escolha as datas</span>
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
        <span class="text-sm text-zinc-500">{{ $this->stayRange[2] }} × {{ format_kz($this->chosenStay['type']->price) }}</span>
        <span class="text-xl font-extrabold">{{ format_kz($this->chosenStay['total']) }}</span>
    </div>
@endif
<p class="mt-4 border-t border-zinc-100 pt-4 text-sm text-zinc-500 dark:border-zinc-800">Sem pagamento agora: paga no local.</p>
<div class="mt-5 flex gap-2">
    @if ($step > 1)
        <flux:button variant="ghost" icon="arrow-left" wire:click="back">Voltar</flux:button>
    @endif
    <div class="flex-1">@include('livewire.booking.partials.next-button', ['chosen' => $this->chosen, 'reserving' => true, 'full' => true])</div>
</div>
