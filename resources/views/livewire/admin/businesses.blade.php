<?php

use App\Models\AdminLog;
use App\Models\Business;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/** Todos os negócios: procurar, ver e suspender ou reativar. */
new #[Layout('components.layouts.admin')] #[Title('Negócios · Administração')] class extends Component {
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'ver', except: 'todos')]
    public string $filter = 'todos';   // todos | visiveis | suspensos | novos | incompletos

    public ?int $suspendingId = null;
    public string $reason = '';

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'filter'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function businesses()
    {
        $term = trim($this->search);

        return Business::query()
            ->with('owner')
            ->withCount(['bookings', 'reviews', 'posts', 'complaints', 'complaints as open_complaints_count' => fn (Builder $q) => $q->where('status', 'open'),
                'bookings as cancelled_count' => fn (Builder $q) => $q->where('status', 'cancelled'),
                'bookings as no_show_count' => fn (Builder $q) => $q->where('status', 'no_show'),
                'notices', 'notices as unread_notices_count' => fn (Builder $q) => $q->whereNull('read_at')])
            ->withAvg('reviews', 'rating')
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$term}%")->orWhere('slug', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")
                ->orWhereHas('owner', fn (Builder $o) => $o->where('email', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"))))
            ->when($this->filter === 'visiveis', fn (Builder $q) => $q->listed())
            ->when($this->filter === 'suspensos', fn (Builder $q) => $q->whereNotNull('suspended_at'))
            ->when($this->filter === 'novos', fn (Builder $q) => $q->where('created_at', '>=', now()->subDays(7)))
            ->when($this->filter === 'incompletos', fn (Builder $q) => $q->whereNull('suspended_at')->where(fn (Builder $w) => $w->whereNull('category')->orWhereNull('municipality')))
            ->latest()
            ->paginate(20);
    }

    public function openSuspend(int $id): void
    {
        $this->suspendingId = $id;
        $this->reason = '';
        $this->resetValidation();
        Flux::modal('suspend')->show();
    }

    public function suspend(): void
    {
        $this->validate(['reason' => 'required|string|max:200'], ['reason.required' => 'Escreva o motivo (o dono vai vê-lo).']);
        $business = Business::query()->findOrFail($this->suspendingId);
        $business->forceFill(['suspended_at' => now(), 'suspended_reason' => $this->reason])->save();
        AdminLog::record('suspendeu negócio', $business->name.' (/'.$business->slug.')', $this->reason);
        \App\Support\Alerts::businessSuspended($business);
        Flux::modal('suspend')->close();
        unset($this->businesses);
    }

    #[\Livewire\Attributes\On('notice-sent')]
    public function refreshAfterNotice(): void
    {
        unset($this->businesses);
    }

    public function restore(int $id): void
    {
        $business = Business::query()->findOrFail($id);
        $business->forceFill(['suspended_at' => null, 'suspended_reason' => null])->save();
        AdminLog::record('reativou negócio', $business->name.' (/'.$business->slug.')');
        \App\Support\Alerts::businessRestored($business);
        unset($this->businesses);
    }
}; ?>

<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight">Negócios</h1>
            <p class="text-sm text-zinc-500">Suspender tira o negócio do Explorar, dos Trabalhos e da página pública. O dono vê o motivo no painel.</p>
        </div>
    </div>

    <div class="flex flex-wrap gap-2">
        <div class="min-w-64 flex-1"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Nome, link, telefone ou email do dono" /></div>
        <flux:select wire:model.live="filter" class="max-w-48">
            <flux:select.option value="todos">Todos</flux:select.option>
            <flux:select.option value="visiveis">Visíveis no Explorar</flux:select.option>
            <flux:select.option value="novos">Novos (7 dias)</flux:select.option>
            <flux:select.option value="incompletos">Por completar</flux:select.option>
            <flux:select.option value="suspensos">Suspensos</flux:select.option>
        </flux:select>
    </div>

    <div class="card overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-zinc-100 text-xs text-zinc-500 dark:border-zinc-800">
                <tr>
                    <th class="px-4 py-3 font-medium">Negócio</th>
                    <th class="px-4 py-3 font-medium">Dono</th>
                    <th class="px-4 py-3 font-medium">Tipo</th>
                    <th class="px-4 py-3 text-right font-medium">Marcações</th>
                    <th class="px-4 py-3 text-right font-medium">Avaliação</th>
                    <th class="px-4 py-3 text-right font-medium">Reclamações</th>
                    <th class="px-4 py-3 font-medium">Entrou</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($this->businesses as $b)
                    <tr wire:key="b-{{ $b->id }}" @class(['bg-red-50/60 dark:bg-red-950/20' => $b->suspended_at])>
                        <td class="px-4 py-3">
                            <a href="{{ url($b->slug) }}" target="_blank" class="font-semibold hover:text-brand-600">{{ $b->name }}</a>
                            <div class="text-xs text-zinc-500">/{{ $b->slug }}{{ $b->municipality ? ' · '.$b->municipality : '' }}</div>
                            @if ($b->suspended_at)
                                <div class="mt-1 text-xs font-semibold text-red-700 dark:text-red-300">Suspenso: {{ $b->suspended_reason }}</div>
                            @endif
                            @if ($b->notices_count)
                                <div class="mt-1 text-xs text-amber-700 dark:text-amber-300">{{ $b->notices_count }} {{ $b->notices_count === 1 ? 'aviso' : 'avisos' }}{{ $b->unread_notices_count ? ' ('.$b->unread_notices_count.' por ler)' : '' }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div>{{ $b->owner?->name }}</div>
                            <div class="text-xs text-zinc-500">{{ $b->owner?->email ?? $b->owner?->phone }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div>{{ $b->categoryLabel() ?? '—' }}</div>
                            <div class="text-xs text-zinc-500">{{ $b->businessMode()->label() }}</div>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.bookings', ['negocio' => $b->id, 'periodo' => 'todos']) }}" wire:navigate class="font-semibold hover:text-brand-600 hover:underline">{{ $b->bookings_count }}</a>
                            @if ($b->cancelled_count || $b->no_show_count)
                                <div class="text-xs text-zinc-500">{{ $b->cancelled_count }} canc. · {{ $b->no_show_count }} faltas</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">{{ $b->reviews_count ? '★ '.number_format((float) $b->reviews_avg_rating, 1, ',', '').' ('.$b->reviews_count.')' : '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            @if ($b->complaints_count)
                                <a href="{{ route('admin.bookings', ['ver' => 'reclamacoes', 'negocio' => $b->id]) }}" wire:navigate @class(['font-semibold hover:underline', 'text-red-600' => $b->open_complaints_count])>
                                    {{ $b->complaints_count }}{{ $b->open_complaints_count ? ' ('.$b->open_complaints_count.' abertas)' : '' }}
                                </a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3 text-zinc-500">{{ $b->created_at->format('d/m/Y') }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <flux:button size="sm" variant="ghost" icon="megaphone" wire:click="$dispatch('notice-business', { businessId: {{ $b->id }} })">Avisar</flux:button>
                            @if ($b->suspended_at)
                                <flux:button size="sm" wire:click="restore({{ $b->id }})" wire:confirm="Reativar {{ $b->name }}?">Reativar</flux:button>
                            @else
                                <flux:button size="sm" variant="ghost" class="!text-red-600" wire:click="openSuspend({{ $b->id }})">Suspender</flux:button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-zinc-500">Nenhum negócio encontrado.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $this->businesses->links() }}

    <livewire:admin.notice-business />

    <flux:modal name="suspend" class="w-full max-w-md">
        <form wire:submit="suspend" class="space-y-5">
            <flux:heading size="lg">Suspender negócio</flux:heading>
            <flux:text>Sai do Explorar, dos Trabalhos e a página deixa de abrir. As marcações já feitas mantêm-se. Pode reativar quando quiser.</flux:text>
            <flux:input wire:model="reason" label="Motivo (o dono vê)" maxlength="200" placeholder="Ex.: Fotos que não são do negócio" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Suspender</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
