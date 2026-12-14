<?php

use App\Actions\CreateBooking;
use App\Actions\PublishDeal;
use App\Models\Deal;
use App\Services\Availability;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/** Novidades de 24 h: o dono publica vagas de última hora (com desconto) e novidades curtas. */
new #[Title('Novidades')] class extends Component {
    use WithFileUploads;

    public string $dealService = '';
    public string $dealStaff = '';
    public string $dealDay = 'today';     // today | tomorrow
    public string $dealTime = '';
    public string $dealDiscount = '';
    public string $dealText = '';
    public $dealPhoto = null;
    public bool $autoDeals = true;

    public function mount(): void
    {
        $this->autoDeals = (bool) $this->business->auto_deals;
    }

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    /** Vagas só para negócios com serviços marcados à hora. */
    #[Computed]
    public function canSlot(): bool
    {
        $b = $this->business;

        return ! ($b->usesStays() || $b->usesTables() || $b->isContactOnly());
    }

    #[Computed]
    public function active()
    {
        return $this->business->deals()->active()->with(['service', 'staffMember'])->orderBy('expires_at')->get();
    }

    #[Computed]
    public function past()
    {
        return $this->business->deals()->where(fn ($q) => $q->where('expires_at', '<=', now())->orWhereNotNull('taken_at'))
            ->with('service')->latest()->limit(10)->get();
    }

    #[Computed]
    public function services()
    {
        return $this->business->services()->active()->orderBy('name')->get();
    }

    #[Computed]
    public function staffList()
    {
        return $this->dealService === '' ? collect() : $this->business->eligibleStaff([(int) $this->dealService]);
    }

    /** As horas livres do dia escolhido, para o serviço (e o profissional) escolhidos. */
    #[Computed]
    public function freeTimes(): array
    {
        $service = $this->services->firstWhere('id', (int) $this->dealService);

        if (! $service) {
            return [];
        }

        try {
            $staff = CreateBooking::candidateStaff($this->business, [$service->id], $this->dealStaff !== '' ? (int) $this->dealStaff : null);
        } catch (\Illuminate\Validation\ValidationException) {
            return [];
        }

        $day = $this->dealDay === 'tomorrow' ? CarbonImmutable::tomorrow() : CarbonImmutable::today();

        return (new Availability($this->business))->slotsFor($day, (int) $service->duration_minutes, null, $staff)
            ->filter(fn (CarbonImmutable $t) => $t->isAfter(now()->addMinutes(30)))
            ->map(fn (CarbonImmutable $t) => $t->format('H:i'))->values()->all();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['dealService', 'dealStaff', 'dealDay'], true)) {
            $this->dealTime = '';
            unset($this->freeTimes, $this->staffList);
        }
    }

    public function updatedAutoDeals(): void
    {
        $this->business->update(['auto_deals' => $this->autoDeals]);
    }

    public function openSlot(): void
    {
        $this->reset(['dealService', 'dealStaff', 'dealTime', 'dealDiscount', 'dealText']);
        $this->dealDay = 'today';
        $this->resetValidation();
        Flux::modal('new-slot')->show();
    }

    public function openNews(): void
    {
        $this->reset(['dealText', 'dealPhoto']);
        $this->resetValidation();
        Flux::modal('new-news')->show();
    }

    public function publishSlot(PublishDeal $action): void
    {
        $this->validate(['dealService' => 'required', 'dealTime' => 'required|date_format:H:i', 'dealText' => ['nullable', 'string', 'max:140', new \App\Rules\CleanContent]],
            ['dealService.required' => 'Escolha o serviço.', 'dealTime.required' => 'Escolha a hora.']);

        $day = $this->dealDay === 'tomorrow' ? CarbonImmutable::tomorrow() : CarbonImmutable::today();

        $action->slot($this->business, (int) $this->dealService, CarbonImmutable::parse($day->toDateString().' '.$this->dealTime),
            $this->dealStaff !== '' ? (int) $this->dealStaff : null, $this->dealDiscount !== '' ? (int) $this->dealDiscount : null, $this->dealText);

        Flux::modal('new-slot')->close();
        unset($this->active);
    }

    public function publishNews(PublishDeal $action): void
    {
        $this->validate(['dealText' => ['required', 'string', 'max:140', new \App\Rules\CleanContent], 'dealPhoto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240'],
            ['dealText.required' => 'Escreva a novidade.'], ['dealPhoto' => 'foto']);

        $action->news($this->business, $this->dealText, $this->dealPhoto);

        Flux::modal('new-news')->close();
        $this->reset(['dealText', 'dealPhoto']);
        unset($this->active);
    }

    /** Terminar antes do tempo. */
    public function end(int $id): void
    {
        $this->business->deals()->findOrFail($id)->forceFill(['expires_at' => now()])->save();
        unset($this->active, $this->past);
    }
}; ?>

<div class="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-wrap items-end justify-between gap-4 animate-fade-up">
        <div>
            <flux:heading size="xl" class="!font-extrabold">Novidades</flux:heading>
            <flux:text class="mt-1 max-w-xl">Duram 24 horas e aparecem no topo da «Vitrine» e na sua página. Uma vaga de última hora enche um buraco na agenda; quem o segue recebe um email.</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($this->canSlot)
                <flux:button variant="primary" icon="bolt" wire:click="openSlot">Publicar vaga</flux:button>
            @endif
            <flux:button icon="megaphone" wire:click="openNews">Publicar novidade</flux:button>
        </div>
    </div>

    <flux:error name="deal" />

    @if ($this->canSlot)
        <div class="card p-4">
            <flux:switch wire:model.live="autoDeals" label="Publicar a vaga sozinha quando alguém cancela" description="Se uma marcação das próximas 24 horas for cancelada, a hora livre vai para quem o segue, sem desconto." />
        </div>
    @endif

    <div class="space-y-3">
        <flux:heading size="lg">Ativas agora</flux:heading>
        @forelse ($this->active as $deal)
            <div wire:key="deal-{{ $deal->id }}" class="card flex items-center gap-3 p-4">
                @if ($deal->photoUrl())
                    <img src="{{ $deal->photoUrl() }}" alt="" class="size-12 shrink-0 rounded-xl object-cover">
                @else
                    <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-amber-400/15 text-amber-500"><flux:icon :name="$deal->isSlot() ? 'bolt' : 'megaphone'" /></span>
                @endif
                <div class="min-w-0 flex-1 text-sm">
                    <div class="font-semibold">{{ $deal->headline() }} @if ($deal->is_auto)<flux:badge size="sm" class="ml-1">Automática</flux:badge>@endif</div>
                    <div class="truncate text-zinc-500">
                        @if ($deal->isSlot()){{ $deal->service?->name }}{{ $deal->staffMember ? ' · '.$deal->staffMember->name : '' }} · {{ format_kz($deal->dealPrice()) }} · @endif
                        acaba {{ $deal->expires_at->diffForHumans() }}
                    </div>
                </div>
                <flux:button size="sm" variant="ghost" wire:click="end({{ $deal->id }})" wire:confirm="Terminar esta novidade agora?">Terminar</flux:button>
            </div>
        @empty
            <div class="card px-6 py-10 text-center">
                <flux:icon.bolt class="mx-auto mb-3 size-8 text-amber-400" />
                <flux:text>Sem novidades ativas. Tem um buraco na agenda hoje? Publique uma vaga com desconto.</flux:text>
            </div>
        @endforelse
    </div>

    @if ($this->past->isNotEmpty())
        <div class="space-y-2">
            <flux:heading size="lg">Últimas</flux:heading>
            @foreach ($this->past as $deal)
                <div wire:key="past-{{ $deal->id }}" class="flex items-center justify-between gap-3 border-b border-zinc-100 py-2 text-sm dark:border-zinc-800">
                    <span class="truncate">{{ $deal->headline() }}{{ $deal->service ? ' · '.$deal->service->name : '' }}</span>
                    @if ($deal->taken_at)
                        <flux:badge size="sm" color="green">Marcada</flux:badge>
                    @else
                        <span class="text-zinc-400">Terminou</span>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <flux:modal name="new-slot" class="w-full max-w-lg">
        <form wire:submit="publishSlot" class="space-y-5">
            <flux:heading size="lg">Vaga de última hora</flux:heading>

            <flux:select wire:model.live="dealService" label="Serviço">
                <flux:select.option value="">Escolha…</flux:select.option>
                @foreach ($this->services as $service)
                    <flux:select.option :value="$service->id">{{ $service->name }} · {{ format_kz($service->price) }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($this->staffList->count() > 1)
                <flux:select wire:model.live="dealStaff" label="Com quem?">
                    <flux:select.option value="">Qualquer profissional</flux:select.option>
                    @foreach ($this->staffList as $member)
                        <flux:select.option :value="$member->id">{{ $member->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:radio.group wire:model.live="dealDay" label="Dia" variant="segmented">
                <flux:radio value="today" label="Hoje" />
                <flux:radio value="tomorrow" label="Amanhã" />
            </flux:radio.group>

            @if ($dealService !== '')
                <div>
                    <flux:label>Hora livre</flux:label>
                    @if ($this->freeTimes === [])
                        <flux:text class="mt-2">Não há horas livres neste dia.</flux:text>
                    @else
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ($this->freeTimes as $t)
                                <button type="button" wire:key="t-{{ $t }}" wire:click="$set('dealTime', '{{ $t }}')" aria-pressed="{{ $dealTime === $t ? 'true' : 'false' }}"
                                    class="rounded-lg border px-3 py-1.5 text-sm font-medium {{ $dealTime === $t ? 'border-brand-500 bg-brand-500 text-white' : 'border-zinc-200 hover:border-brand-400 dark:border-zinc-700' }}">{{ $t }}</button>
                            @endforeach
                        </div>
                    @endif
                    <flux:error name="dealTime" />
                </div>
            @endif

            <flux:select wire:model="dealDiscount" label="Desconto (opcional)">
                <flux:select.option value="">Sem desconto</flux:select.option>
                @foreach (Deal::DISCOUNTS as $p)
                    <flux:select.option :value="$p">−{{ $p }}%</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="dealText" label="Nota (opcional)" maxlength="140" placeholder="Ex.: A Joana ficou livre!" />
            <flux:error name="deal" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="bolt">Publicar vaga</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="new-news" class="w-full max-w-lg">
        <form wire:submit="publishNews" class="space-y-5">
            <flux:heading size="lg">Novidade de 24 horas</flux:heading>
            <flux:textarea wire:model="dealText" label="O que há de novo?" maxlength="140" rows="2" placeholder="Ex.: Hoje há calulu de peixe · Quarto duplo livre esta noite" />
            <flux:input type="file" wire:model="dealPhoto" label="Foto (opcional)" accept="image/*" />
            <flux:error name="deal" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Publicar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
