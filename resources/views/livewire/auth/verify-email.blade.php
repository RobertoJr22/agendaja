<?php

use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    /**
     * Send an email verification notification to the user.
     */
    public function sendVerification(): void
    {
        if (Auth::user()->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);

            return;
        }

        Auth::user()->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header title="Confirme o seu email" description="Enviámos um link para {{ auth()->user()->email }}. Abra-o para ativar a conta." />

    <p class="text-center text-sm text-zinc-500 dark:text-zinc-400">
        Não encontra o email? Veja na pasta de spam ou peça um novo link.
    </p>

    @if (session('status') == 'verification-link-sent')
        <div class="rounded-xl bg-brand-50 p-3 text-center text-sm font-medium text-brand-800 dark:bg-brand-950/60 dark:text-brand-200">
            Enviámos um novo link de confirmação.
        </div>
    @endif

    <div class="flex flex-col items-center gap-3">
        <flux:button wire:click="sendVerification" variant="primary" class="w-full">
            Enviar novo link
        </flux:button>

        <button wire:click="logout" type="button" class="text-sm text-zinc-500 underline hover:text-zinc-800 dark:hover:text-zinc-200">
            Sair
        </button>
    </div>
</div>
