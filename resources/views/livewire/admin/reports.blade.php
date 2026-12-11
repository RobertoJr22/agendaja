<?php

use App\Models\AdminLog;
use App\Models\ProblemReport;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/** Reportes enviados em «Reportar um problema»: ler, pôr em análise, resolver ou arquivar. */
new #[Layout('components.layouts.admin')] #[Title('Reportes · Administração')] class extends Component {
    use WithPagination;

    #[Url(as: 'estado', except: 'abertos')]
    public string $status = 'abertos';   // abertos | resolved | dismissed | todos

    #[Url(as: 'assunto', except: '')]
    public string $category = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function reports()
    {
        return ProblemReport::query()
            ->with(['user', 'business', 'handler'])
            ->when($this->status === 'abertos', fn (Builder $q) => $q->whereIn('status', ['new', 'reviewing']))
            ->when(in_array($this->status, ['resolved', 'dismissed'], true), fn (Builder $q) => $q->where('status', $this->status))
            ->when($this->category !== '', fn (Builder $q) => $q->where('category', $this->category))
            // Primeiro os graves (perigo, burla), depois os novos.
            ->orderByRaw("case when category in ('safety', 'fraud') and status in ('new', 'reviewing') then 0 else 1 end")
            ->orderByRaw("case when status = 'new' then 0 when status = 'reviewing' then 1 else 2 end")
            ->latest()
            ->paginate(20);
    }

    #[\Livewire\Attributes\On('notice-sent')]
    public function refreshAfterNotice(): void
    {
        unset($this->reports);
    }

    public function setStatus(int $id, string $status): void
    {
        abort_unless(array_key_exists($status, ProblemReport::STATUSES), 404);

        $report = ProblemReport::query()->findOrFail($id);
        $report->forceFill(['status' => $status, 'handled_by' => auth()->id(), 'handled_at' => now()])->save();
        AdminLog::record('reporte: '.mb_strtolower(ProblemReport::STATUSES[$status]), '#'.$report->id.' · '.$report->categoryLabel());

        \App\Support\Inbox::add($report->user, [
            'category' => 'agendaja',
            'icon' => 'flag',
            'title' => 'O seu reporte: '.ProblemReport::STATUSES[$status],
            'body' => $report->categoryLabel().' · enviado a '.$report->created_at->format('d/m/Y').'. Obrigado por nos ajudar.',
            'url' => route('report'),
        ]);
        unset($this->reports);
    }
}; ?>

<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight">Reportes</h1>
        <p class="text-sm text-zinc-500">O que clientes, negócios e visitantes reportaram em «Reportar um problema». Quem reportou só vê o estado (Recebido, Em análise, Resolvido, Arquivado).</p>
    </div>

    <div class="flex flex-wrap gap-2">
        <flux:select wire:model.live="status" class="max-w-48">
            <flux:select.option value="abertos">Por tratar</flux:select.option>
            <flux:select.option value="resolved">Resolvidos</flux:select.option>
            <flux:select.option value="dismissed">Arquivados</flux:select.option>
            <flux:select.option value="todos">Todos</flux:select.option>
        </flux:select>
        <flux:select wire:model.live="category" class="max-w-80">
            <flux:select.option value="">Todos os assuntos</flux:select.option>
            @foreach (ProblemReport::CATEGORIES + ProblemReport::BUSINESS_CATEGORIES as $key => [$label])
                <flux:select.option :value="$key">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="space-y-3">
        @forelse ($this->reports as $r)
            <div wire:key="pr-{{ $r->id }}" @class(['card p-4 text-sm', 'ring-2 ring-red-400' => $r->isUrgent() && in_array($r->status, ['new', 'reviewing'], true)])>
                <div class="flex flex-wrap items-center gap-2">
                    <flux:badge size="sm" :color="match ($r->status) { 'resolved' => 'green', 'reviewing' => 'amber', 'dismissed' => 'zinc', default => 'blue' }">{{ $r->statusLabel() }}</flux:badge>
                    <span @class(['font-semibold', 'text-red-600' => $r->isUrgent()])>{{ $r->categoryLabel() }}</span>
                    <span class="text-zinc-500">· #{{ $r->id }} · {{ $r->created_at->format('d/m/Y H:i') }} ({{ $r->created_at->diffForHumans() }})</span>
                </div>

                <p class="mt-2 whitespace-pre-line text-zinc-800 dark:text-zinc-200">{{ $r->body }}</p>

                <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-500">
                    <span><strong>Quem:</strong>
                        @if ($r->user)
                            <a href="{{ route('admin.users', ['q' => $r->user->email ?? $r->user->phone]) }}" wire:navigate class="hover:text-brand-600 hover:underline">{{ $r->user->name }}</a>
                            ({{ $r->role === 'business' ? 'negócio' : 'cliente' }}{{ $r->user->email ? ', '.$r->user->email : ($r->user->phone ? ', '.$r->user->phone : '') }})
                        @else
                            Visitante sem conta
                        @endif
                    </span>
                    @if ($r->business)
                        <span><strong>Negócio:</strong> <a href="{{ route('admin.businesses', ['q' => $r->business->slug]) }}" wire:navigate class="hover:text-brand-600 hover:underline">{{ $r->business->name }}</a></span>
                    @endif
                    @if ($r->booking_code)
                        <span><strong>Marcação:</strong> <a href="{{ route('admin.bookings', ['q' => $r->booking_code, 'periodo' => 'todos']) }}" wire:navigate class="font-mono hover:text-brand-600 hover:underline">{{ $r->booking_code }}</a></span>
                    @endif
                    @if ($r->screenshot_path)
                        <a href="{{ route('admin.reports.image', $r) }}" target="_blank" class="font-semibold text-brand-600 hover:underline">Ver imagem</a>
                    @endif
                    @if ($r->handler)
                        <span>Tratado por {{ $r->handler->name }} {{ $r->handled_at?->diffForHumans() }}</span>
                    @endif
                </div>

                <div class="mt-3 flex flex-wrap gap-2">
                    @if ($r->business)
                        <flux:button size="sm" icon="megaphone" wire:click="$dispatch('notice-business', { businessId: {{ $r->business_id }}, reportId: {{ $r->id }} })">Avisar o negócio</flux:button>
                    @endif
                    @if ($r->status !== 'reviewing')
                        <flux:button size="sm" wire:click="setStatus({{ $r->id }}, 'reviewing')">Em análise</flux:button>
                    @endif
                    @if ($r->status !== 'resolved')
                        <flux:button size="sm" variant="primary" wire:click="setStatus({{ $r->id }}, 'resolved')">Resolvido</flux:button>
                    @endif
                    @if ($r->status !== 'dismissed')
                        <flux:button size="sm" variant="ghost" wire:click="setStatus({{ $r->id }}, 'dismissed')">Arquivar</flux:button>
                    @endif
                </div>
            </div>
        @empty
            <div class="card px-6 py-12 text-center text-zinc-500">Nada por tratar. 🎉</div>
        @endforelse
    </div>

    {{ $this->reports->links() }}

    <livewire:admin.notice-business />
</div>
