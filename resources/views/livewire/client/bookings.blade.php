<?php

use App\Actions\ClaimBookings;
use App\Enums\BookingStatus;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.client'), Title('As minhas marcações')] class extends Component {
    #[Url(except: 'proximas')]
    public string $tab = 'proximas';

    /** Marcação acabada de fazer (vem da página de marcação). */
    #[Url(as: 'nova')]
    public ?int $newId = null;

    /** Marcação a abrir (vem dos links dos emails e SMS: /marcacao/{token} com sessão iniciada). */
    #[Url(as: 'ver')]
    public ?int $openId = null;

    // "Adicionar marcação" feita antes de ter conta
    public bool $claiming = false;
    public string $claimCode = '';
    public string $claimPhone = '';

    #[Computed]
    public function upcoming()
    {
        return auth()->user()->bookings()
            ->with(['business', 'customer', 'items', 'staffMember', 'complaint', 'review', 'promotion'])
            ->where('status', BookingStatus::Confirmed)
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->get();
    }

    #[Computed]
    public function history()
    {
        return auth()->user()->bookings()
            ->with(['business', 'customer', 'items', 'staffMember', 'complaint', 'review', 'promotion'])
            ->where(fn ($q) => $q->where('status', '!=', BookingStatus::Confirmed)->orWhere('ends_at', '<', now()))
            ->latest('starts_at')
            ->limit(50)
            ->get();
    }

    #[On('booking-changed')]
    /** Avisos «Avisa-me se abrir vaga» ainda à espera. */
    #[Computed]
    public function waits()
    {
        return auth()->user()->waitlistEntries()->waiting()->with('business')->orderBy('date')->get();
    }

    public function removeWait(int $id): void
    {
        auth()->user()->waitlistEntries()->whereKey($id)->delete();
        unset($this->waits);
    }

    public function refreshLists(): void
    {
        unset($this->upcoming, $this->history);
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'historico' ? 'historico' : 'proximas';
        $this->newId = null;
    }

    public function claim(ClaimBookings $action): void
    {
        $this->validate([
            'claimCode' => ['required', 'string', 'max:12'],
            'claimPhone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'],
        ], [], ['claimCode' => 'código', 'claimPhone' => 'telefone']);

        $count = $action->byCode(auth()->user(), $this->claimCode, $this->claimPhone);

        $this->reset(['claiming', 'claimCode', 'claimPhone']);
        $this->refreshLists();

        Flux::toast(
            text: $count ? "Passámos {$count} ".($count === 1 ? 'marcação' : 'marcações').' para a sua conta.' : 'Essa marcação já estava na sua conta.',
            heading: 'Marcação adicionada',
            variant: 'success',
        );
    }
}; ?>

<div>
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight">Olá, {{ str(auth()->user()->name)->before(' ') }}</h1>
            <p class="text-sm text-zinc-500">As suas marcações, todas num só sítio.</p>
        </div>
    </div>

    {{-- Senhas na fila virtual, hoje --}}
    @foreach (\App\Models\QueueEntry::query()->active()->where('user_id', auth()->id())->with('business')->get() as $ticket)
        <a href="{{ route('queue.show', $ticket->token) }}" wire:key="ticket-{{ $ticket->id }}" class="mb-4 flex items-center gap-3 rounded-2xl bg-brand-600 p-4 text-white">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-white/15 text-lg font-extrabold">{{ $ticket->number }}</span>
            <span class="flex-1 text-sm"><span class="block font-semibold">Na fila em {{ $ticket->business->name }}</span><span class="text-white/80">{{ $ticket->isCalled() ? 'É a sua vez!' : 'Toque para ver quantos faltam.' }}</span></span>
            <flux:icon.chevron-right />
        </a>
    @endforeach

    @if ($this->waits->isNotEmpty())
        <section class="card mb-5 p-4 animate-fade-up" aria-label="Avisos de vaga">
            <h2 class="mb-2 flex items-center gap-2 text-sm font-semibold"><flux:icon.bell-alert variant="mini" class="text-brand-600" /> À espera de vaga</h2>
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($this->waits as $wait)
                    <li wire:key="wait-{{ $wait->id }}" class="flex items-center gap-3 py-2 text-sm">
                        <a href="{{ $wait->bookingUrl() }}" class="min-w-0 flex-1">
                            <span class="block truncate font-medium">{{ $wait->business->name }} · {{ $wait->what() }}</span>
                            <span class="text-zinc-500 first-letter:uppercase">{{ $wait->date->translatedFormat('D, j \d\e F') }}{{ $wait->period !== 'any' ? ' · '.mb_strtolower($wait->periodLabel()) : '' }}</span>
                        </a>
                        <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeWait({{ $wait->id }})" aria-label="Apagar aviso" />
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="mb-5 grid grid-cols-2 gap-1 rounded-xl bg-zinc-200/60 p-1 text-sm font-semibold dark:bg-zinc-800" role="tablist">
        @foreach (['proximas' => ['Próximas', $this->upcoming->count()], 'historico' => ['Histórico', $this->history->count()]] as $key => [$label, $count])
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="setTab('{{ $key }}')" @class([
                'flex items-center justify-center gap-1.5 rounded-lg py-2 transition',
                'bg-white text-zinc-900 shadow-sm dark:bg-zinc-900 dark:text-white' => $tab === $key,
                'text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300' => $tab !== $key,
            ])>
                {{ $label }} <span class="rounded-full bg-zinc-100 px-1.5 text-xs dark:bg-zinc-800">{{ $count }}</span>
            </button>
        @endforeach
    </div>

    @php($list = $tab === 'historico' ? $this->history : $this->upcoming)

    @if ($list->isEmpty())
        <div class="card flex flex-col items-center px-6 py-14 text-center animate-fade-up">
            <div class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                <flux:icon.calendar-days class="size-7" />
            </div>
            <flux:heading size="lg">{{ $tab === 'historico' ? 'Ainda sem histórico' : 'Sem marcações por vir' }}</flux:heading>
            <flux:text class="mt-1 max-w-sm">
                {{ $tab === 'historico' ? 'As marcações passadas aparecem aqui, com a opção de marcar de novo.' : 'Quando marcar um serviço, a marcação aparece aqui e pode geri-la sem links.' }}
            </flux:text>
            <flux:button class="mt-5" variant="primary" icon="magnifying-glass" :href="route('explore')">Explorar serviços</flux:button>
            @if (auth()->user()->favorites()->exists())
                <flux:button class="mt-2" variant="ghost" icon="heart" :href="route('client.favorites')" wire:navigate>Ver os favoritos</flux:button>
            @endif
        </div>
    @else
        <div class="space-y-3">
            @foreach ($list as $booking)
                <livewire:client.booking-card :booking="$booking" :open="in_array($booking->id, [$newId, $openId], true)" :is-new="$booking->id === $newId" :key="'bc-'.$booking->id" />
            @endforeach
        </div>
    @endif

    {{-- Marcações feitas antes de ter conta --}}
    <section class="mt-8 rounded-2xl border border-dashed border-zinc-300 p-5 dark:border-zinc-700">
        @unless ($claiming)
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold">Falta alguma marcação?</h2>
                    <p class="text-sm text-zinc-500">Se marcou antes de ter conta, adicione-a com o código e o telefone.</p>
                </div>
                <flux:button size="sm" icon="plus" wire:click="$set('claiming', true)">Adicionar marcação</flux:button>
            </div>
        @else
            <form wire:submit="claim" class="space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="font-semibold">Adicionar marcação</h2>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('claiming', false)" aria-label="Fechar" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="claimCode" label="Código da marcação" placeholder="AJ-4821" />
                    <flux:input wire:model="claimPhone" label="Telefone usado na marcação" type="tel" placeholder="923 000 000" />
                </div>
                <flux:error name="claimCode" />
                <p class="text-xs text-zinc-500">As outras marcações feitas com esse telefone no mesmo negócio também passam para a sua conta.</p>
                <flux:button type="submit" variant="primary">Adicionar</flux:button>
            </form>
        @endunless
    </section>
</div>
