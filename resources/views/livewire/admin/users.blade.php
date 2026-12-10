<?php

use App\Enums\AccountType;
use App\Models\AdminLog;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/** Todas as contas: procurar e bloquear ou desbloquear. */
new #[Layout('components.layouts.admin')] #[Title('Utilizadores · Administração')] class extends Component {
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'ver', except: 'todos')]
    public string $filter = 'todos';   // todos | clientes | empresas | bloqueados | admins

    public ?int $blockingId = null;
    public string $reason = '';

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'filter'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function users()
    {
        $term = trim($this->search);

        return User::query()
            ->with('business')
            ->withCount('bookings')
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")))
            ->when($this->filter === 'clientes', fn (Builder $q) => $q->where('account_type', AccountType::Client))
            ->when($this->filter === 'empresas', fn (Builder $q) => $q->where('account_type', AccountType::Business))
            ->when($this->filter === 'bloqueados', fn (Builder $q) => $q->whereNotNull('blocked_at'))
            ->when($this->filter === 'admins', fn (Builder $q) => $q->where('is_admin', true))
            ->latest()
            ->paginate(25);
    }

    public function openBlock(int $id): void
    {
        $this->blockingId = $id;
        $this->reason = '';
        $this->resetValidation();
        Flux::modal('block')->show();
    }

    public function block(): void
    {
        $this->validate(['reason' => 'required|string|max:200'], ['reason.required' => 'Escreva o motivo.']);
        $user = User::query()->findOrFail($this->blockingId);

        if ($user->is_admin || $user->is(auth()->user())) {
            $this->addError('reason', 'Não é possível bloquear um administrador.');

            return;
        }

        $user->forceFill(['blocked_at' => now(), 'blocked_reason' => $this->reason])->save();

        // Fecha as sessões abertas noutros aparelhos (de qualquer forma, o middleware LogoutBlockedUsers tira-o no próximo clique).
        if (config('session.driver') === 'database') {
            \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        AdminLog::record('bloqueou conta', $user->name.' ('.($user->email ?? $user->phone).')', $this->reason);
        Flux::modal('block')->close();
        unset($this->users);
    }

    public function unblock(int $id): void
    {
        $user = User::query()->findOrFail($id);
        $user->forceFill(['blocked_at' => null, 'blocked_reason' => null])->save();
        AdminLog::record('desbloqueou conta', $user->name.' ('.($user->email ?? $user->phone).')');
        unset($this->users);
    }
}; ?>

<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight">Utilizadores</h1>
        <p class="text-sm text-zinc-500">Uma conta bloqueada não consegue entrar (email, telefone ou Google) e sai logo de onde estiver.</p>
    </div>

    <div class="flex flex-wrap gap-2">
        <div class="min-w-64 flex-1"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Nome, email ou telefone" /></div>
        <flux:select wire:model.live="filter" class="max-w-48">
            <flux:select.option value="todos">Todas as contas</flux:select.option>
            <flux:select.option value="clientes">Clientes</flux:select.option>
            <flux:select.option value="empresas">Empresas</flux:select.option>
            <flux:select.option value="bloqueados">Bloqueadas</flux:select.option>
            <flux:select.option value="admins">Administradores</flux:select.option>
        </flux:select>
    </div>

    <div class="card overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-zinc-100 text-xs text-zinc-500 dark:border-zinc-800">
                <tr>
                    <th class="px-4 py-3 font-medium">Nome</th>
                    <th class="px-4 py-3 font-medium">Contacto</th>
                    <th class="px-4 py-3 font-medium">Conta</th>
                    <th class="px-4 py-3 text-right font-medium">Marcações</th>
                    <th class="px-4 py-3 font-medium">Criada</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($this->users as $u)
                    <tr wire:key="u-{{ $u->id }}" @class(['bg-red-50/60 dark:bg-red-950/20' => $u->blocked_at])>
                        <td class="px-4 py-3">
                            <div class="font-semibold">{{ $u->name }} @if ($u->is_admin)<flux:badge size="sm" color="red" class="ml-1">Admin</flux:badge>@endif</div>
                            @if ($u->blocked_at)
                                <div class="text-xs font-semibold text-red-700 dark:text-red-300">Bloqueada: {{ $u->blocked_reason }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div>{{ $u->email ?? '—' }}</div>
                            <div class="text-xs text-zinc-500">{{ $u->phone }}</div>
                        </td>
                        <td class="px-4 py-3">
                            {{ $u->isClient() ? 'Cliente' : 'Empresa' }}
                            @if ($u->business)
                                <div class="text-xs text-zinc-500">{{ $u->business->name }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">{{ $u->isClient() ? $u->bookings_count : '—' }}</td>
                        <td class="px-4 py-3 text-zinc-500">{{ $u->created_at->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 text-right">
                            @if ($u->blocked_at)
                                <flux:button size="sm" wire:click="unblock({{ $u->id }})" wire:confirm="Desbloquear {{ $u->name }}?">Desbloquear</flux:button>
                            @elseif (! $u->is_admin)
                                <flux:button size="sm" variant="ghost" class="!text-red-600" wire:click="openBlock({{ $u->id }})">Bloquear</flux:button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-zinc-500">Nenhuma conta encontrada.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $this->users->links() }}

    <flux:modal name="block" class="w-full max-w-md">
        <form wire:submit="block" class="space-y-5">
            <flux:heading size="lg">Bloquear conta</flux:heading>
            <flux:text>A pessoa deixa de conseguir entrar. Se for uma conta Empresa, suspenda também o negócio em «Negócios».</flux:text>
            <flux:input wire:model="reason" label="Motivo (fica no registo)" maxlength="200" placeholder="Ex.: Marcações falsas repetidas" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Bloquear</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
