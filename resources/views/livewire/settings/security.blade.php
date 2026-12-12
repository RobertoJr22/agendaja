<?php

use App\Livewire\Concerns\UsesAccountLayout;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/** Definições › Segurança: palavra-passe, formas de entrar e sessões noutros aparelhos. */
new #[Title('Segurança · Definições')] class extends Component {
    use UsesAccountLayout;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function savePassword(): void
    {
        // Contas só com telefone ainda não têm palavra-passe: criam uma, sem pedir a atual.
        $this->validate([
            'current_password' => Auth::user()->password ? ['required', 'string', 'current_password'] : ['nullable'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ], [], ['current_password' => 'palavra-passe atual', 'password' => 'nova palavra-passe']);

        Auth::user()->update(['password' => Hash::make($this->password)]);
        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(text: 'Palavra-passe guardada.', variant: 'success');
    }

    /** Sessões abertas noutros aparelhos (as sessões ficam na base de dados). */
    #[Computed]
    public function otherSessions(): int
    {
        return config('session.driver') === 'database'
            ? DB::table(config('session.table', 'sessions'))->where('user_id', Auth::id())->where('id', '!=', session()->getId())->count()
            : 0;
    }

    public function logoutOthers(): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', Auth::id())->where('id', '!=', session()->getId())->delete();
        }

        // Quem guardou a sessão («Lembrar-me») também tem de entrar outra vez.
        Auth::user()->forceFill(['remember_token' => \Illuminate\Support\Str::random(60)])->save();

        unset($this->otherSessions);
        Flux::toast(text: 'Saiu da conta nos outros aparelhos.', variant: 'success');
    }
}; ?>

<x-settings.layout heading="Segurança" subheading="Como entra na conta e onde está com a sessão aberta.">
    {{-- Formas de entrar --}}
    <section class="card divide-y divide-zinc-100 p-0 dark:divide-zinc-800">
        @php($user = auth()->user())
        <div class="flex items-center gap-3 px-5 py-4">
            <flux:icon.device-phone-mobile class="shrink-0 text-zinc-400" />
            <div class="min-w-0 flex-1 text-sm">
                <div class="font-medium">Telefone e código por SMS</div>
                <div class="text-zinc-500">{{ $user->signsInWithPhone() ? 'Entra com '.$user->phone.'.' : ($user->isClient() ? 'Não usa.' : 'Só para contas Cliente.') }}</div>
            </div>
            @if ($user->signsInWithPhone()) <flux:badge size="sm" color="teal">Ativo</flux:badge> @endif
        </div>
        <div class="flex items-center gap-3 px-5 py-4">
            <flux:icon.envelope class="shrink-0 text-zinc-400" />
            <div class="min-w-0 flex-1 text-sm">
                <div class="font-medium">Email e palavra-passe</div>
                <div class="text-zinc-500">{{ $user->email && $user->password ? 'Entra com '.$user->email.'.' : ($user->email ? 'Crie uma palavra-passe em baixo para entrar também assim.' : 'Junte um email no Perfil para entrar também assim.') }}</div>
            </div>
            @if ($user->email && $user->password) <flux:badge size="sm" color="teal">Ativo</flux:badge> @endif
        </div>
        <div class="flex items-center gap-3 px-5 py-4">
            <svg class="size-6 shrink-0" viewBox="0 0 24 24" aria-hidden="true"><path fill="#EA4335" d="M12 10.2v3.9h5.5c-.2 1.3-1.6 3.9-5.5 3.9-3.3 0-6-2.7-6-6.1s2.7-6.1 6-6.1c1.9 0 3.2.8 3.9 1.5l2.7-2.6C16.9 3.1 14.7 2 12 2 6.5 2 2 6.5 2 12s4.5 10 10 10c5.8 0 9.6-4.1 9.6-9.8 0-.7-.1-1.2-.2-1.7H12z"/></svg>
            <div class="min-w-0 flex-1 text-sm">
                <div class="font-medium">Google</div>
                <div class="text-zinc-500">{{ $user->google_id ? 'Ligada à sua conta Google.' : 'Pode entrar com o Google se usar o mesmo email.' }}</div>
            </div>
            @if ($user->google_id) <flux:badge size="sm" color="teal">Ligada</flux:badge> @endif
        </div>
    </section>

    {{-- Palavra-passe --}}
    <form wire:submit="savePassword" class="card space-y-5 p-5 sm:p-6">
        <div>
            <flux:heading>{{ auth()->user()->password ? 'Mudar a palavra-passe' : 'Criar uma palavra-passe' }}</flux:heading>
            @unless (auth()->user()->password)
                <flux:text class="mt-1 text-sm">Opcional. Entra com o telefone e um código; com email e palavra-passe tem outra forma de entrar.</flux:text>
            @endunless
        </div>
        @if (auth()->user()->password)
            <flux:input wire:model="current_password" label="Palavra-passe atual" type="password" autocomplete="current-password" viewable />
        @endif
        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input wire:model="password" label="Nova palavra-passe" type="password" autocomplete="new-password" viewable />
            <flux:input wire:model="password_confirmation" label="Confirmar" type="password" autocomplete="new-password" viewable />
        </div>
        <div class="flex justify-end">
            <flux:button type="submit" variant="primary">{{ auth()->user()->password ? 'Mudar' : 'Criar' }}</flux:button>
        </div>
    </form>

    {{-- Outros aparelhos --}}
    <section class="card flex flex-wrap items-center gap-4 p-5 sm:p-6">
        <div class="min-w-0 flex-1">
            <flux:heading>Sessões noutros aparelhos</flux:heading>
            <flux:text class="mt-1 text-sm">
                {{ match ($this->otherSessions) {
                    0 => 'Só tem a sessão aberta neste aparelho.',
                    1 => 'Tem a conta aberta em mais 1 aparelho.',
                    default => 'Tem a conta aberta em mais '.$this->otherSessions.' aparelhos.',
                } }}
                Perdeu o telemóvel ou entrou num computador de outra pessoa? Saia de lá.
            </flux:text>
        </div>
        <flux:button icon="arrow-right-start-on-rectangle" wire:click="logoutOthers" wire:confirm="Sair da conta em todos os outros aparelhos?">Sair dos outros aparelhos</flux:button>
    </section>
</x-settings.layout>
