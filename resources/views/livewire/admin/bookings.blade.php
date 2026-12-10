<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Complaint;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/** Marcações de todos os negócios (para apoio ao cliente) e reclamações (para ver quem não responde). Só leitura. */
new #[Layout('components.layouts.admin')] #[Title('Marcações · Administração')] class extends Component {
    use WithPagination;

    #[Url(as: 'ver', except: 'marcacoes')]
    public string $tab = 'marcacoes';   // marcacoes | reclamacoes

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'estado', except: '')]
    public string $status = '';

    /** Só um negócio (vem da lista «Negócios»). */
    #[Url(as: 'negocio', except: '')]
    public string $business = '';

    #[Url(as: 'periodo', except: '30')]
    public string $period = '30';   // 1 | 7 | 30 | 90 | todos (pela data da marcação)

    public function updated(string $name): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function chosenBusiness(): ?\App\Models\Business
    {
        return $this->business !== '' ? \App\Models\Business::query()->find((int) $this->business) : null;
    }

    /** Filtros comuns (negócio e período), sem o estado. */
    private function scoped(): Builder
    {
        return Booking::query()
            ->when($this->business !== '', fn (Builder $q) => $q->where('business_id', (int) $this->business))
            ->when($this->period === '1', fn (Builder $q) => $q->whereDate('starts_at', today()))
            ->when(in_array($this->period, ['7', '30', '90'], true), fn (Builder $q) => $q->where('starts_at', '>=', now()->subDays((int) $this->period)));
    }

    /** Quantas marcações em cada estado, com os mesmos filtros. */
    #[Computed]
    public function counts(): array
    {
        $raw = $this->scoped()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(BookingStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($raw[$s->value] ?? 0)])->all();
    }

    public function clearBusiness(): void
    {
        $this->business = '';
        $this->resetPage();
    }

    #[Computed]
    public function bookings()
    {
        $term = trim($this->search);

        return $this->scoped()
            ->with(['business', 'customer', 'items', 'staffMember'])
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('code', 'like', "%{$term}%")
                ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"))
                ->orWhereHas('business', fn (Builder $b) => $b->where('name', 'like', "%{$term}%"))))
            ->when($this->status !== '', fn (Builder $q) => $q->where('status', $this->status))
            ->latest()
            ->paginate(25);
    }

    #[Computed]
    public function complaints()
    {
        return Complaint::query()->with(['business', 'booking.customer'])
            ->when($this->business !== '', fn (Builder $q) => $q->where('business_id', (int) $this->business))
            ->orderByRaw("case when status = 'open' then 0 else 1 end")->latest()->limit(60)->get();
    }
}; ?>

<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight">Marcações e reclamações</h1>
        <p class="text-sm text-zinc-500">Para ajudar um cliente ou um negócio que contacte o suporte. Aqui só se consulta: as alterações faz o negócio.</p>
    </div>

    @if ($this->chosenBusiness)
        <div class="flex flex-wrap items-center gap-2 rounded-xl bg-brand-50 px-4 py-2.5 text-sm dark:bg-brand-950/50">
            <flux:icon.building-storefront variant="mini" class="text-brand-600" />
            Só de <strong>{{ $this->chosenBusiness->name }}</strong>
            <button type="button" wire:click="clearBusiness" class="ml-auto text-xs font-semibold text-brand-700 hover:underline dark:text-brand-300">Ver de todos os negócios</button>
        </div>
    @endif

    <div class="flex gap-1 rounded-xl bg-zinc-100 p-1 text-sm font-semibold dark:bg-zinc-800">
        @foreach (['marcacoes' => 'Marcações', 'reclamacoes' => 'Reclamações ('.$this->complaints->where('status.value', 'open')->count().' abertas)'] as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" @class([
                'flex-1 rounded-lg py-2 transition',
                'bg-white text-brand-700 shadow-sm dark:bg-zinc-900 dark:text-brand-300' => $tab === $key,
                'text-zinc-600 dark:text-zinc-400' => $tab !== $key,
            ])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'marcacoes')
        {{-- Totais por estado: toque para filtrar --}}
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
            @foreach (BookingStatus::cases() as $st)
                <button type="button" wire:key="st-{{ $st->value }}" wire:click="$set('status', '{{ $status === $st->value ? '' : $st->value }}')" @class([
                    'card p-3 text-left transition',
                    'ring-2 ring-brand-500' => $status === $st->value,
                ])>
                    <div class="text-xs text-zinc-500">{{ ['confirmed' => 'Confirmadas', 'completed' => 'Concluídas', 'cancelled' => 'Canceladas', 'no_show' => 'Faltas'][$st->value] }}</div>
                    <div class="text-2xl font-extrabold">{{ $this->counts[$st->value] }}</div>
                </button>
            @endforeach
        </div>

        <div class="flex flex-wrap gap-2">
            <div class="min-w-64 flex-1"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Código, nome ou telefone do cliente, ou negócio" /></div>
            <flux:select wire:model.live="period" class="max-w-44">
                <flux:select.option value="1">Hoje</flux:select.option>
                <flux:select.option value="7">Últimos 7 dias</flux:select.option>
                <flux:select.option value="30">Últimos 30 dias</flux:select.option>
                <flux:select.option value="90">Últimos 90 dias</flux:select.option>
                <flux:select.option value="todos">Desde sempre</flux:select.option>
            </flux:select>
            <flux:select wire:model.live="status" class="max-w-48">
                <flux:select.option value="">Todos os estados</flux:select.option>
                @foreach (BookingStatus::cases() as $st)
                    <flux:select.option :value="$st->value">{{ $st->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="card overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-zinc-100 text-xs text-zinc-500 dark:border-zinc-800">
                    <tr>
                        <th class="px-4 py-3 font-medium">Código</th>
                        <th class="px-4 py-3 font-medium">Quando</th>
                        <th class="px-4 py-3 font-medium">Negócio</th>
                        <th class="px-4 py-3 font-medium">Cliente</th>
                        <th class="px-4 py-3 font-medium">O quê</th>
                        <th class="px-4 py-3 text-right font-medium">Valor</th>
                        <th class="px-4 py-3 font-medium">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @forelse ($this->bookings as $b)
                        <tr wire:key="bk-{{ $b->id }}">
                            <td class="px-4 py-3 font-mono text-xs">{{ $b->code }}</td>
                            <td class="px-4 py-3">{{ $b->starts_at->format('d/m/Y H:i') }}<div class="text-xs text-zinc-500">feita {{ $b->created_at->diffForHumans(short: true) }}</div></td>
                            <td class="px-4 py-3"><button type="button" wire:click="$set('business', '{{ $b->business_id }}')" class="text-left hover:text-brand-600 hover:underline">{{ $b->business?->name }}</button></td>
                            <td class="px-4 py-3">{{ $b->customer?->name }}<div class="text-xs text-zinc-500">{{ $b->customer?->phone }}</div></td>
                            <td class="max-w-56 truncate px-4 py-3">{{ $b->summary() }}</td>
                            <td class="px-4 py-3 text-right">{{ format_kz($b->total_price) }}</td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" :color="match ($b->status) { BookingStatus::Confirmed => 'blue', BookingStatus::Completed => 'green', BookingStatus::Cancelled => 'zinc', default => 'red' }">{{ $b->status->label() }}</flux:badge>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-zinc-500">Nenhuma marcação encontrada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $this->bookings->links() }}
    @else
        <div class="card divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse ($this->complaints as $c)
                <div wire:key="cp-{{ $c->id }}" class="p-4 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:badge size="sm" :color="$c->isOpen() ? 'amber' : 'green'">{{ $c->status->label() }}</flux:badge>
                        <button type="button" wire:click="$set('business', '{{ $c->business_id }}')" class="font-semibold hover:text-brand-600 hover:underline">{{ $c->business?->name }}</button>
                        <span class="text-zinc-500">· {{ $c->booking?->customer?->name }} · {{ $c->created_at->format('d/m/Y') }}</span>
                        @if ($c->isOpen() && $c->created_at->lt(now()->subDays(3)))
                            <span class="text-xs font-semibold text-red-600">Sem resposta há {{ (int) $c->created_at->diffInDays(now()) }} dias</span>
                        @endif
                    </div>
                    <p class="mt-1 text-zinc-700 dark:text-zinc-300">«{{ $c->body }}»</p>
                    @if ($c->reply)<p class="mt-1 text-xs text-zinc-500">Resposta do negócio: {{ $c->reply }}</p>@endif
                </div>
            @empty
                <p class="p-10 text-center text-zinc-500">Sem reclamações.</p>
            @endforelse
        </div>
    @endif
</div>
