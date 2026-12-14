<?php

use App\Enums\BookingStatus;
use App\Models\Customer;
use App\Support\Loyalty;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Title('Clientes')] class extends Component {
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $filter = 'all';

    public ?int $selectedId = null;

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function customers()
    {
        $term = trim($this->search);
        $digits = preg_replace('/\D/', '', $term);

        return $this->business->customers()
            ->withCount([
                'bookings',
                'bookings as completed_count' => fn ($q) => $q->where('status', BookingStatus::Completed),
            ])
            ->withMax('bookings', 'starts_at')
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term, $digits) {
                $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%");
                if (strlen($digits) >= 3) {
                    $q->orWhere('phone', 'like', '%'.substr($digits, -9).'%');
                }
            }))
            ->when($this->filter === 'blocked', fn ($q) => $q->where('is_blocked', true))
            ->when($this->filter === 'no_shows', fn ($q) => $q->where('no_show_count', '>', 0))
            ->orderByDesc('is_blocked')
            ->orderByDesc('bookings_max_starts_at')
            ->paginate(15);
    }

    #[Computed]
    public function counts(): array
    {
        $query = $this->business->customers();

        return [
            'all' => (clone $query)->count(),
            'blocked' => (clone $query)->where('is_blocked', true)->count(),
            'no_shows' => (clone $query)->where('no_show_count', '>', 0)->count(),
        ];
    }

    #[Computed]
    public function selected(): ?Customer
    {
        if (! $this->selectedId) {
            return null;
        }

        return $this->findCustomer($this->selectedId)
            ->load(['bookings' => fn ($q) => $q->with('items')->latest('starts_at')->limit(10)]);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, ['all', 'blocked', 'no_shows'], true) ? $filter : 'all';
        $this->resetPage();
    }

    public function show(int $id): void
    {
        $this->selectedId = $this->findCustomer($id)->id;
        unset($this->selected);
        Flux::modal('customer-detail')->show();
    }

    /** Desbloquear dá uma nova oportunidade: as faltas voltam a zero. */
    public function unblock(int $id): void
    {
        $this->findCustomer($id)->update(['is_blocked' => false, 'no_show_count' => 0]);
        $this->refresh();
    }

    public function block(int $id): void
    {
        $this->findCustomer($id)->update(['is_blocked' => true]);
        $this->refresh();
    }

    /** Cartão de fidelidade: o dono deu o prémio e o cartão recomeça. */
    public function redeem(int $id): void
    {
        Loyalty::redeem($this->business, $this->findCustomer($id));
        $this->refresh();
    }

    private function refresh(): void
    {
        unset($this->customers, $this->counts, $this->selected);
    }

    /** Só encontra clientes do próprio negócio. */
    private function findCustomer(int $id): Customer
    {
        return $this->business->customers()->findOrFail($id);
    }
}; ?>

@php
    $filters = ['all' => 'Todos', 'no_shows' => 'Com faltas', 'blocked' => 'Bloqueados'];
    $statusStyles = [
        'confirmed' => 'bg-brand-50 text-brand-700 dark:bg-brand-950/60 dark:text-brand-300',
        'completed' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
        'cancelled' => 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400',
        'no_show' => 'bg-red-50 text-red-600 dark:bg-red-950/50 dark:text-red-300',
    ];
    $threshold = $this->business->no_show_block_threshold;
@endphp

<div class="mx-auto w-full max-w-5xl">
    <x-page-header title="Clientes" subtitle="Quem já marcou consigo, faltas e bloqueios.">
        <flux:button icon="arrow-down-tray" :href="route('export.customers')">
            <span class="max-sm:sr-only">Exportar para Excel</span>
        </flux:button>
    </x-page-header>

    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center animate-fade-up">
        <div class="sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Nome, telefone ou email" clearable />
        </div>

        <div class="flex flex-wrap gap-1.5">
            @foreach ($filters as $key => $label)
                <button type="button" wire:click="setFilter('{{ $key }}')" @class([
                    'inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-medium transition',
                    'bg-brand-600 text-white shadow-sm' => $filter === $key,
                    'bg-white text-zinc-600 ring-1 ring-zinc-200 hover:bg-zinc-50 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-zinc-700' => $filter !== $key,
                ])>
                    {{ $label }}
                    <span @class(['rounded-full px-1.5 text-xs', 'bg-white/20' => $filter === $key, 'bg-zinc-100 dark:bg-zinc-800' => $filter !== $key])>{{ $this->counts[$key] }}</span>
                </button>
            @endforeach
        </div>
    </div>

    @if ($this->customers->isEmpty())
        <div class="card flex flex-col items-center px-6 py-16 text-center animate-fade-up">
            <div class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                <flux:icon.users class="size-7" />
            </div>
            @if ($search !== '' || $filter !== 'all')
                <flux:heading size="lg">Nenhum cliente encontrado</flux:heading>
                <flux:text class="mt-1 max-w-sm">Experimente outra pesquisa ou outro filtro.</flux:text>
            @else
                <flux:heading size="lg">Ainda não tem clientes</flux:heading>
                <flux:text class="mt-1 max-w-sm">Os clientes aparecem aqui quando fazem a primeira marcação, online ou ao balcão.</flux:text>
            @endif
        </div>
    @else
        <div class="card overflow-hidden animate-fade-up">
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($this->customers as $customer)
                    @php
                        $last = $customer->bookings_max_starts_at ? \Illuminate\Support\Carbon::parse($customer->bookings_max_starts_at) : null;
                    @endphp
                    <li wire:key="customer-{{ $customer->id }}" class="flex flex-col gap-3 p-4 transition hover:bg-zinc-50/70 sm:flex-row sm:items-center dark:hover:bg-zinc-800/40">
                        <button type="button" wire:click="show({{ $customer->id }})" class="flex min-w-0 flex-1 items-center gap-3 text-left">
                            <span @class([
                                'flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                                'bg-red-50 text-red-600 dark:bg-red-950/50 dark:text-red-300' => $customer->is_blocked,
                                'bg-brand-50 text-brand-700 dark:bg-brand-950/60 dark:text-brand-300' => ! $customer->is_blocked,
                            ])>{{ $customer->initials() }}</span>
                            <span class="min-w-0">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="truncate font-semibold">{{ $customer->name }}</span>
                                    @if ($customer->is_blocked)
                                        <span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-600 dark:bg-red-950/50 dark:text-red-300">Bloqueado online</span>
                                    @endif
                                    @if (Loyalty::card($this->business, $customer)['ready'] ?? false)
                                        <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-950/50 dark:text-amber-300">🎁 Tem direito ao prémio</span>
                                    @endif
                                </span>
                                <span class="block truncate text-sm text-zinc-500">{{ $customer->phone }}@if ($customer->email) · {{ $customer->email }}@endif</span>
                            </span>
                        </button>

                        <div class="flex items-center gap-4 text-sm sm:justify-end">
                            <div class="text-center">
                                <div class="font-bold">{{ $customer->bookings_count }}</div>
                                <div class="text-xs text-zinc-500">marcações</div>
                            </div>
                            <div class="text-center">
                                <div @class(['font-bold', 'text-red-600 dark:text-red-400' => $customer->no_show_count > 0])>{{ $customer->no_show_count }}/{{ $threshold }}</div>
                                <div class="text-xs text-zinc-500">faltas</div>
                            </div>
                            <div class="hidden w-24 text-center md:block">
                                <div class="font-medium">{{ $last ? $last->translatedFormat('j M Y') : '—' }}</div>
                                <div class="text-xs text-zinc-500">última</div>
                            </div>

                            <div class="ml-auto flex gap-1 sm:ml-2">
                                <flux:button size="sm" variant="ghost" icon="chat-bubble-left-right" href="https://wa.me/{{ whatsapp_number($customer->phone) }}" target="_blank" aria-label="WhatsApp" />
                                @if ($customer->is_blocked)
                                    <flux:button size="sm" icon="lock-open" wire:click="unblock({{ $customer->id }})">Desbloquear</flux:button>
                                @else
                                    <flux:button size="sm" variant="ghost" icon="eye" wire:click="show({{ $customer->id }})" aria-label="Ver detalhes" />
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="mt-4">{{ $this->customers->links() }}</div>
    @endif

    {{-- Detalhe do cliente --}}
    <flux:modal name="customer-detail" class="w-full max-w-lg">
        @if ($customer = $this->selected)
            <div class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ $customer->name }}</flux:heading>
                    <flux:text class="mt-1">{{ $customer->phone }}@if ($customer->email) · {{ $customer->email }}@endif</flux:text>
                </div>

                @php $tables = $this->business->usesTables(); @endphp
                <div @class(['grid gap-2 text-center', 'grid-cols-3' => ! $tables, 'grid-cols-2' => $tables])>
                    <div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-800/60">
                        <div class="text-lg font-bold">{{ $customer->bookings()->count() }}</div>
                        <div class="text-xs text-zinc-500">{{ $tables ? 'reservas' : 'marcações' }}</div>
                    </div>
                    @unless ($tables)
                    <div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-800/60">
                        <div class="text-lg font-bold">{{ format_kz($customer->bookings()->whereNotNull('paid_at')->sum('amount_paid')) }}</div>
                        <div class="text-xs text-zinc-500">pago</div>
                    </div>
                    @endunless
                    <div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-800/60">
                        <div @class(['text-lg font-bold', 'text-red-600' => $customer->no_show_count > 0])>{{ $customer->no_show_count }}/{{ $threshold }}</div>
                        <div class="text-xs text-zinc-500">faltas</div>
                    </div>
                </div>

                @if ($card = Loyalty::card($this->business, $customer))
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-zinc-200 p-3 text-sm dark:border-zinc-700">
                        <div>
                            <div class="font-semibold">🎁 Cartão de fidelidade: {{ $card['stamps'] }}/{{ $card['every'] }}</div>
                            <div class="text-xs text-zinc-500">{{ $card['ready'] ? 'Tem direito a: '.$card['reward'] : 'Prémio: '.$card['reward'] }}</div>
                        </div>
                        @if ($card['ready'])
                            <flux:button size="sm" variant="primary" wire:click="redeem({{ $customer->id }})" wire:confirm="Confirma que deu o prémio? O cartão recomeça.">Prémio oferecido</flux:button>
                        @endif
                    </div>
                @endif

                @if ($customer->is_blocked)
                    <flux:callout icon="lock-closed" color="red">
                        <flux:callout.heading>{{ $tables ? 'Não pode reservar online' : 'Não pode marcar online' }}</flux:callout.heading>
                        <flux:callout.text>Ao desbloquear, as faltas voltam a zero. Pode sempre {{ $tables ? 'reservar-lhe' : 'marcá-lo' }} ao balcão.</flux:callout.text>
                    </flux:callout>
                @endif

                <div>
                    <flux:heading class="mb-2">{{ $tables ? 'Últimas reservas' : 'Últimas marcações' }}</flux:heading>
                    <ul class="max-h-64 space-y-2 overflow-y-auto">
                        @forelse ($customer->bookings as $booking)
                            <li class="flex items-center gap-3 rounded-xl border border-zinc-100 px-3 py-2 text-sm dark:border-zinc-800">
                                <div class="min-w-0 flex-1">
                                    <div class="font-medium">{{ $booking->starts_at->translatedFormat('j M Y, H:i') }}</div>
                                    <div class="truncate text-xs text-zinc-500">{{ $booking->summary() }} · {{ $booking->code }}</div>
                                </div>
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $statusStyles[$booking->status->value] }}">{{ $booking->status->label() }}</span>
                            </li>
                        @empty
                            <li class="text-sm text-zinc-500">Sem marcações.</li>
                        @endforelse
                    </ul>
                </div>

                <div class="flex flex-wrap justify-end gap-2">
                    @if ($customer->is_blocked)
                        <flux:button variant="primary" icon="lock-open" wire:click="unblock({{ $customer->id }})">Desbloquear</flux:button>
                    @else
                        <flux:button variant="ghost" icon="lock-closed" wire:click="block({{ $customer->id }})">Bloquear marcações online</flux:button>
                    @endif
                    <flux:modal.close>
                        <flux:button>Fechar</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
