{{-- Resumo da reserva de mesa/lugar (ao lado, no computador). --}}
<h2 class="mb-4 font-bold">A sua reserva</h2>
<dl class="space-y-3 text-sm">
    <div class="flex items-center gap-2">
        <flux:icon.user-group variant="mini" class="text-zinc-400" />
        <dd class="font-semibold">{{ $party === 1 ? '1 pessoa' : $party.' pessoas' }}</dd>
    </div>
    <div class="flex items-center gap-2">
        <flux:icon.map-pin variant="mini" class="text-zinc-400" />
        <dd>{{ $this->chosenZone?->name ?? 'Qualquer zona' }}</dd>
    </div>
    <div class="flex items-center gap-2">
        <flux:icon.calendar-days variant="mini" class="text-zinc-400" />
        <dd>
            @if ($time)
                <span class="first-letter:uppercase">{{ \Carbon\CarbonImmutable::parse($date)->translatedFormat('l, j M') }}</span> às {{ $time }}
            @else
                <span class="text-zinc-500">Escolha o dia e a hora</span>
            @endif
        </dd>
    </div>
    <div class="flex items-center gap-2 text-zinc-500">
        <flux:icon.clock variant="mini" class="text-zinc-400" />
        <dd>A {{ $business->spotWord() }} fica reservada {{ format_duration($business->reservation_minutes) }}</dd>
    </div>
</dl>
@if ($rules = $this->chosenZone?->rulesLine())
    <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm font-medium text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">{{ $rules }}</p>
@endif
<p class="mt-4 border-t border-zinc-100 pt-4 text-sm text-zinc-500 dark:border-zinc-800">Sem pagamento agora: paga o que consumir, no local.</p>
<div class="mt-5 flex gap-2">
    @if ($step > 1)
        <flux:button variant="ghost" icon="arrow-left" wire:click="back">Voltar</flux:button>
    @endif
    <div class="flex-1">@include('livewire.booking.partials.next-button', ['chosen' => $this->chosen, 'reserving' => true, 'full' => true])</div>
</div>
