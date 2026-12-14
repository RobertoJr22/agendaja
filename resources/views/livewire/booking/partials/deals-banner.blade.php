{{-- Novidades de 24 h na página do negócio: vagas de última hora e novidades (PublishDeal). --}}
@php($activeDeals = $business->deals()->active()->with(['service', 'staffMember'])->orderBy('expires_at')->get())

@if ($this->deal)
    {{-- Veio de uma vaga: diz se o desconto já está aplicado --}}
    @php($d = $this->deal)
    <div class="mt-6 flex gap-3 rounded-2xl border border-amber-400/50 bg-amber-400/10 p-4 text-sm animate-fade-in">
        <flux:icon.bolt variant="mini" class="mt-0.5 shrink-0 text-amber-500" />
        <div>
            <div class="font-semibold">Vaga de última hora: {{ $d->service?->name }}, {{ mb_strtolower((string) $d->whenLine()) }}{{ $d->staffMember ? ', com '.$d->staffMember->name : '' }}</div>
            @if ($d->discount_percent)
                <div class="mt-0.5 text-zinc-600 dark:text-zinc-300">
                    {{ $this->dealDiscount > 0 ? 'Desconto de '.$d->discount_percent.'% aplicado: −'.format_kz($this->dealDiscount).'.' : 'O desconto de '.$d->discount_percent.'% vale só para esta hora e este serviço.' }}
                </div>
            @endif
        </div>
    </div>
@elseif ($activeDeals->isNotEmpty())
    <div class="-mx-4 mt-5 flex snap-x gap-3 overflow-x-auto px-4 py-1 [scrollbar-width:none] sm:-mx-1 sm:px-1" aria-label="Novidades">
        @foreach ($activeDeals as $d)
            <a href="{{ $d->url() }}" wire:key="deal-{{ $d->id }}" class="card flex w-72 shrink-0 snap-start gap-3 p-3 ring-1 ring-amber-400/40 transition hover:ring-amber-400">
                @if ($d->photoUrl())
                    <img src="{{ $d->photoUrl() }}" alt="" class="size-16 shrink-0 rounded-xl object-cover">
                @else
                    <span class="flex size-16 shrink-0 items-center justify-center rounded-xl bg-amber-400/15 text-amber-500"><flux:icon :name="$d->isSlot() ? 'bolt' : 'megaphone'" /></span>
                @endif
                <span class="min-w-0 text-sm">
                    <span class="block font-semibold">{{ $d->headline() }}</span>
                    @if ($d->isSlot())
                        <span class="block truncate text-zinc-500">{{ $d->service?->name }}{{ $d->staffMember ? ' · '.$d->staffMember->name : '' }}</span>
                        <span class="block font-semibold text-brand-700 dark:text-brand-300">
                            @if ($d->discount_percent)<span class="mr-1 text-xs font-normal text-zinc-400 line-through">{{ format_kz($d->service?->price) }}</span>@endif{{ format_kz($d->dealPrice()) }}
                        </span>
                    @else
                        <span class="block text-xs text-zinc-500">Acaba {{ $d->expires_at->diffForHumans() }}</span>
                    @endif
                </span>
            </a>
        @endforeach
    </div>
@endif
