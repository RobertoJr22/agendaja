<?php

use App\Models\Promotion;
use App\Support\Promotions;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/** Ofertas para o cliente: primeiro as dos negócios que segue ou onde já marcou, depois outras. */
new #[Layout('components.layouts.client'), Title('Ofertas')] class extends Component {
    /** @return list<int> */
    #[Computed]
    public function myBusinessIds(): array
    {
        $user = auth()->user();

        return $user->favorites()->whereNull('service_id')->pluck('business_id')
            ->merge($user->bookings()->distinct()->pluck('business_id'))
            ->unique()->values()->all();
    }

    private function query(): Builder
    {
        return Promotion::query()->live()->with('business', 'type')
            ->whereHas('business', fn (Builder $q) => $q->listed());
    }

    #[Computed]
    public function mine()
    {
        return $this->query()->whereIn('business_id', $this->myBusinessIds)->latest('approved_at')->get();
    }

    #[Computed]
    public function others()
    {
        return $this->query()->whereNotIn('business_id', $this->myBusinessIds)->latest('approved_at')->limit(30)->get();
    }

    /** Está dentro dos dias da oferta de aniversário? */
    public function birthdayNow(Promotion $p): bool
    {
        return $p->mechanic() === 'birthday' && Promotions::inBirthdayWindow(auth()->user(), now(), $p->valid_days ?: 7);
    }
}; ?>

<div class="space-y-6">
    <div>
        <h1 class="mb-1 text-2xl font-extrabold tracking-tight">Ofertas</h1>
        <p class="text-sm text-zinc-500">Ao marcar pelo AgendaJá, a oferta fica apontada na marcação e o negócio aplica-a quando pagar.</p>
    </div>

    @if (! auth()->user()->birthday)
        <a href="{{ route('settings.profile') }}" wire:navigate class="card flex items-center gap-3 p-4 transition hover:ring-brand-300">
            <span class="text-2xl">🎂</span>
            <span class="min-w-0 flex-1 text-sm"><strong>Diga-nos quando faz anos</strong><br><span class="text-zinc-500">Há negócios com ofertas de aniversário. Só pedimos o dia e o mês.</span></span>
            <flux:icon.chevron-right class="size-4 text-zinc-400" />
        </a>
    @endif

    @foreach ([['Dos seus negócios', $this->mine], ['Descobrir', $this->others]] as [$heading, $list])
        @if ($list->isNotEmpty())
            <section class="space-y-3">
                <flux:heading size="lg">{{ $heading }}</flux:heading>
                @foreach ($list as $p)
                    <a href="{{ url($p->business->slug) }}" wire:navigate class="card flex gap-3 overflow-hidden p-3 transition hover:ring-brand-300" wire:key="offer-{{ $p->id }}">
                        @if ($p->imageUrl())
                            <img src="{{ $p->imageUrl() }}" alt="" class="size-20 shrink-0 rounded-lg object-cover" loading="lazy">
                        @else
                            <div class="flex size-20 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-950/40 dark:text-brand-300"><flux:icon :name="$p->type->icon()" class="size-8" /></div>
                        @endif
                        <div class="min-w-0 flex-1">
                            <div class="text-xs font-semibold text-zinc-500">{{ $p->business->name }}</div>
                            <div class="font-bold leading-snug">{{ $p->title() }}</div>
                            @if ($p->text)<p class="mt-0.5 line-clamp-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $p->text }}</p>@endif
                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                                <flux:badge size="sm" :color="$this->birthdayNow($p) ? 'pink' : 'amber'" icon="gift">{{ $this->birthdayNow($p) ? 'Vale agora para si' : $p->whenLine() }}</flux:badge>
                                @if ($p->conditions)<span class="text-zinc-500">{{ $p->conditions }}</span>@endif
                            </div>
                        </div>
                    </a>
                @endforeach
            </section>
        @endif
    @endforeach

    @if ($this->mine->isEmpty() && $this->others->isEmpty())
        <div class="card p-8 text-center">
            <div class="text-4xl">🎁</div>
            <flux:heading size="lg" class="mt-2">Ainda não há ofertas</flux:heading>
            <flux:text class="mt-1">Siga os seus negócios preferidos: avisamos quando tiverem uma promoção.</flux:text>
            <flux:button class="mt-3" variant="primary" icon="magnifying-glass" :href="route('explore')" wire:navigate>Explorar</flux:button>
        </div>
    @endif
</div>
