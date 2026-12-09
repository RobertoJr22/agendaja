@php($full = $full ?? false)
@php($reserving = $reserving ?? false)

@if ($step === 1)
    <flux:button variant="primary" wire:click="goToSchedule" :disabled="! $reserving && $chosen->isEmpty()" icon-trailing="arrow-right" @class(['w-full' => $full])>
        Continuar
    </flux:button>
@elseif ($step === 2)
    <flux:button variant="primary" wire:click="goToDetails" :disabled="$this->staying ? ! $this->chosenStay : ! $time" icon-trailing="arrow-right" @class(['w-full' => $full])>
        Continuar
    </flux:button>
@else
    <flux:button variant="primary" type="submit" form="booking-form" icon="check" @class(['w-full' => $full])>
        <span wire:loading.remove wire:target="confirm">{{ $reserving ? 'Confirmar reserva' : 'Confirmar marcação' }}</span>
        <span wire:loading wire:target="confirm">A confirmar…</span>
    </flux:button>
@endif
