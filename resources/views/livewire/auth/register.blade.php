<?php

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Handle an incoming registration request.
     */
    public function register(): void
    {
        // Contra contas em massa: até 5 registos por hora a partir do mesmo endereço.
        $key = 'register:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', 'Foram criadas muitas contas a partir desta ligação. Tente daqui a '.ceil(RateLimiter::availableIn($key) / 60).' minutos.');

            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $validated['password'] = Hash::make($validated['password']);

        RateLimiter::hit($key, 3600);

        event(new Registered(($user = User::create($validated))));

        Auth::login($user);

        $this->redirect(route('business.setup', absolute: false), navigate: true);
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header title="Criar conta" description="Comece a receber marcações online em minutos" />

    <!-- Session Status -->
    <x-auth-session-status class="text-center" :status="session('status')" />

    <form wire:submit="register" class="flex flex-col gap-6">
        <!-- Name -->
        <div class="grid gap-2">
            <flux:input wire:model="name" id="name" label="O seu nome" type="text" name="name" required autofocus autocomplete="name" placeholder="Nome completo" />
        </div>

        <!-- Email Address -->
        <div class="grid gap-2">
            <flux:input wire:model="email" id="email" label="Email" type="email" name="email" required autocomplete="email" placeholder="nome@exemplo.com" />
        </div>

        <!-- Password -->
        <div class="grid gap-2">
            <flux:input
                wire:model="password"
                id="password"
                label="{{ __('Password') }}"
                type="password"
                name="password"
                required
                autocomplete="new-password"
                placeholder="Palavra-passe"
            />
        </div>

        <!-- Confirm Password -->
        <div class="grid gap-2">
            <flux:input
                wire:model="password_confirmation"
                id="password_confirmation"
                label="Confirmar palavra-passe"
                type="password"
                name="password_confirmation"
                required
                autocomplete="new-password"
                placeholder="Repita a palavra-passe"
            />
        </div>

        <div class="flex flex-col gap-3">
            <flux:button type="submit" variant="primary" class="w-full">
                Criar conta
            </flux:button>
            <p class="text-center text-xs text-zinc-500 dark:text-zinc-400">
                Ao criar conta, aceita os <a href="{{ route('legal.terms') }}" target="_blank" class="underline hover:text-brand-600">Termos de utilização</a>
                e a <a href="{{ route('legal.privacy') }}" target="_blank" class="underline hover:text-brand-600">Política de privacidade</a>.
            </p>
        </div>
    </form>

    <div class="space-x-1 text-center text-sm text-zinc-600 dark:text-zinc-400">
        Já tem conta?
        <x-text-link href="{{ route('login') }}">Entrar</x-text-link>
    </div>
</div>
