<?php

use App\Models\AdminLog;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/** O que os administradores fizeram: suspensões, bloqueios e moderação. */
new #[Layout('components.layouts.admin')] #[Title('Registo · Administração')] class extends Component {
    use WithPagination;

    #[Computed]
    public function logs()
    {
        return AdminLog::query()->with('user')->latest()->paginate(40);
    }
}; ?>

<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight">Registo</h1>
        <p class="text-sm text-zinc-500">Tudo o que se faz no painel fica aqui: quem, o quê e quando.</p>
    </div>

    <div class="card divide-y divide-zinc-100 dark:divide-zinc-800">
        @forelse ($this->logs as $log)
            <div wire:key="log-{{ $log->id }}" class="flex flex-wrap items-baseline gap-x-2 p-4 text-sm">
                <span class="text-zinc-500">{{ $log->created_at->format('d/m/Y H:i') }}</span>
                <span class="font-semibold">{{ $log->user?->name ?? '—' }}</span>
                <span>{{ $log->action }}:</span>
                <span class="font-medium">{{ $log->subject }}</span>
                @if ($log->note)<span class="w-full text-xs text-zinc-500">«{{ $log->note }}»</span>@endif
            </div>
        @empty
            <p class="p-10 text-center text-zinc-500">Ainda nada registado.</p>
        @endforelse
    </div>

    {{ $this->logs->links() }}
</div>
