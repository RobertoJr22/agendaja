<?php

use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.client'), Title('Favoritos')] class extends Component {
    #[Computed]
    public function businesses()
    {
        return auth()->user()->favorites()->whereNull('service_id')->with('business')->latest()->get()->pluck('business')->filter();
    }

    /** Trabalhos guardados no feed («As minhas ideias»). */
    #[Computed]
    public function ideas()
    {
        return \App\Models\Post::query()->visible()
            ->whereIn('id', auth()->user()->postSaves()->select('post_id'))
            ->with(['photos', 'business'])
            ->latest()
            ->get();
    }

    #[Computed]
    public function services()
    {
        return auth()->user()->favorites()->whereNotNull('service_id')
            ->with(['business', 'service'])
            ->latest()
            ->get()
            ->filter(fn ($f) => $f->service?->is_active);
    }

    public function remove(int $businessId, ?int $serviceId = null): void
    {
        auth()->user()->favorites()->where('business_id', $businessId)->where('service_id', $serviceId)->delete();
        unset($this->businesses, $this->services);
    }
}; ?>

<div>
    <h1 class="mb-1 text-2xl font-extrabold tracking-tight">Favoritos</h1>
    <p class="mb-6 text-sm text-zinc-500">Os negócios que segue, os serviços e os trabalhos que guardou.</p>

    @if ($this->ideas->isNotEmpty())
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500">As minhas ideias</h2>
        <div class="mb-8 grid grid-cols-3 gap-2 sm:grid-cols-4">
            @foreach ($this->ideas as $idea)
                @if ($photo = $idea->photos->first())
                    <a href="{{ route('feed', ['trabalho' => $idea->id]) }}" wire:key="idea-{{ $idea->id }}" class="group relative aspect-square overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-800">
                        <img src="{{ $photo->smallUrl() }}" alt="" loading="lazy" decoding="async" class="size-full object-cover transition group-hover:scale-105">
                        <span class="absolute inset-x-0 bottom-0 truncate bg-gradient-to-t from-black/70 px-2 pb-1.5 pt-4 text-xs font-semibold text-white">{{ $idea->business->name }}</span>
                    </a>
                @endif
            @endforeach
        </div>
    @endif

    @if ($this->businesses->isEmpty() && $this->services->isEmpty() && $this->ideas->isEmpty())
        <div class="card flex flex-col items-center px-6 py-14 text-center animate-fade-up">
            <div class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-rose-50 text-rose-500 dark:bg-rose-950/40">
                <flux:icon.heart class="size-7" />
            </div>
            <flux:heading size="lg">Ainda sem favoritos</flux:heading>
            <flux:text class="mt-1 max-w-sm">Guarde os negócios e serviços de que mais gosta para marcar de novo com um toque.</flux:text>
            <flux:button class="mt-5" variant="primary" icon="magnifying-glass" :href="route('explore')">Explorar serviços</flux:button>
        </div>
    @endif

    @if ($this->businesses->isNotEmpty())
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500">Negócios que segue</h2>
        <div class="mb-8 grid gap-3 sm:grid-cols-2">
            @foreach ($this->businesses as $business)
                <div wire:key="fb-{{ $business->id }}" class="card flex items-center gap-3 p-4">
                    <a href="{{ route('booking.public', $business) }}" class="flex min-w-0 flex-1 items-center gap-3">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-600 text-lg font-extrabold text-white">{{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}</span>
                        <span class="min-w-0">
                            <span class="block truncate font-semibold">{{ $business->name }}</span>
                            @if ($business->address)<span class="block truncate text-xs text-zinc-500">{{ $business->address }}</span>@endif
                        </span>
                    </a>
                    <button type="button" wire:click="remove({{ $business->id }})" aria-label="Remover dos favoritos" class="rounded-full p-1.5 hover:bg-rose-50 dark:hover:bg-rose-950/40">
                        <flux:icon.heart variant="solid" class="size-5 text-rose-500" />
                    </button>
                </div>
            @endforeach
        </div>
    @endif

    @if ($this->services->isNotEmpty())
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500">Serviços</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach ($this->services as $fav)
                <div wire:key="fs-{{ $fav->id }}" class="card flex flex-col p-4">
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold">{{ $fav->service->name }}</div>
                            <div class="truncate text-xs text-zinc-500">{{ $fav->business->name }}</div>
                        </div>
                        <button type="button" wire:click="remove({{ $fav->business_id }}, {{ $fav->service_id }})" aria-label="Remover dos favoritos" class="rounded-full p-1.5 hover:bg-rose-50 dark:hover:bg-rose-950/40">
                            <flux:icon.heart variant="solid" class="size-5 text-rose-500" />
                        </button>
                    </div>
                    <div class="mt-3 flex items-center justify-between text-sm">
                        <span class="text-zinc-500">{{ format_duration($fav->service->duration_minutes) }} · <span class="font-bold text-brand-700 dark:text-brand-300">{{ format_kz($fav->service->price) }}</span></span>
                        <flux:button size="sm" variant="primary" :href="route('booking.public', $fav->business).'?servicos='.$fav->service_id">Marcar</flux:button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
