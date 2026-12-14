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
        @if (($people ?? 1) > 1)
            <li class="flex justify-between gap-3 animate-fade-in">
                <span class="inline-flex items-center gap-1"><flux:icon.user-group variant="micro" /> Para {{ $people }} pessoas</span>
                <span class="shrink-0 font-medium">× {{ $people }}</span>
            </li>
        @endif
        @if (($travelFee ?? 0) > 0)
            <li class="flex justify-between gap-3 animate-fade-in">
                <span>Deslocação</span>
                <span class="shrink-0 font-medium">{{ format_kz($travelFee) }}</span>
            </li>
        @endif
        @if (($dealDiscount ?? 0) > 0)
            <li class="flex justify-between gap-3 text-amber-600 animate-fade-in dark:text-amber-400">
                <span class="inline-flex items-center gap-1"><flux:icon.bolt variant="micro" /> Desconto da vaga</span>
                <span class="shrink-0 font-medium">−{{ format_kz($dealDiscount) }}</span>
            </li>
        @endif
        @if ($promo ?? null)
            <li class="flex justify-between gap-3 text-pink-600 animate-fade-in dark:text-pink-300">
                <span class="inline-flex min-w-0 items-center gap-1"><flux:icon.gift variant="micro" class="shrink-0" /> <span class="truncate">{{ $promo['promotion']->title() }}</span></span>
                <span class="shrink-0 font-medium">{{ $promo['discount'] > 0 ? '−'.format_kz($promo['discount']) : 'Oferta' }}</span>
            </li>
        @endif
    </ul>

    @if ($isHome ?? false)
        <div class="mb-2 flex items-center gap-2 text-sm animate-fade-in">
            <span class="flex size-6 items-center justify-center rounded-full bg-brand-50 text-brand-600 dark:bg-brand-950"><flux:icon.home variant="micro" class="size-3.5" /></span>
            <span>Ao domicílio</span>
        </div>
    @endif

    @if ($showStaff ?? false)
        <div class="mb-2 flex items-center gap-2 text-sm animate-fade-in">
            @if ($staff)
                <span class="flex size-6 items-center justify-center rounded-full text-[10px] font-bold text-white {{ $staff->colorClasses() }}">{{ $staff->initials() }}</span>
                <span>Com <strong>{{ $staff->name }}</strong></span>
            @else
                <span class="flex size-6 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800"><flux:icon.sparkles variant="micro" class="size-3.5" /></span>
                <span class="text-zinc-600 dark:text-zinc-400">Qualquer profissional disponível</span>
            @endif
        </div>
    @endif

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
