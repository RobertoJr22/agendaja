<h2 class="mb-4 font-bold">Resumo</h2>

@if ($chosen->isEmpty())
    <p class="text-sm text-zinc-500">Escolha um ou mais serviços para ver o resumo.</p>
@else
    <ul class="mb-4 space-y-2 text-sm">
        @foreach ($chosen as $service)
            <li wire:key="sum-{{ $service->id }}" class="flex justify-between gap-3 animate-fade-in">
                <span>{{ $service->name }} <span class="text-zinc-400">· {{ format_duration($service->duration_minutes) }}</span></span>
                <span class="shrink-0 font-medium">{{ format_kz($service->price) }}</span>
            </li>
        @endforeach
    </ul>

    @if ($time)
        <div class="mb-4 flex items-center gap-2 rounded-xl bg-brand-50 p-3 text-sm font-medium text-brand-800 animate-fade-in dark:bg-brand-950/60 dark:text-brand-200">
            <flux:icon.calendar-days variant="mini" />
            {{ \Carbon\CarbonImmutable::parse($date)->translatedFormat('l, j \d\e F') }} às {{ $time }}
        </div>
    @endif

    <div class="flex items-end justify-between border-t border-zinc-100 pt-4 dark:border-zinc-800">
        <div>
            <div class="text-xs text-zinc-500">Total · {{ format_duration($duration) }}</div>
            <div class="text-2xl font-extrabold tracking-tight">{{ format_kz($total) }}</div>
        </div>
        <span class="text-xs text-zinc-500">Pago no local</span>
    </div>
@endif

<div class="mt-5 flex gap-2">
    @if ($step > 1)
        <flux:button variant="ghost" icon="arrow-left" wire:click="back">Voltar</flux:button>
    @endif
    <div class="flex-1">@include('livewire.booking.partials.next-button', ['full' => true, 'chosen' => $chosen])</div>
</div>
