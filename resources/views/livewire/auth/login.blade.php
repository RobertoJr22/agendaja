<?php

use App\Actions\PhoneSignIn;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    // Entrar com o telefone (contas Cliente): código por SMS/WhatsApp.
    public string $mode = 'phone';
    public string $phone = '';
    public string $code = '';
    public string $name = '';
    public bool $codeSent = false;

    public function sendCode(PhoneSignIn $signIn): void
    {
        $this->resetErrorBag();
        $signIn->sendCode($this->phone, 'phone');
        $this->codeSent = true;
        $this->code = '';
    }

    public function updatedPhone(): void
    {
        $this->codeSent = false;
        $this->code = '';
    }

    public function loginWithPhone(PhoneSignIn $signIn): void
    {
        $this->resetErrorBag();

        if (! $this->codeSent) {
            $this->addError('phone', 'Peça primeiro o código.');

            return;
        }

        $user = $signIn->signIn($this->phone, $this->code, $this->name, 'code', 'name');

        Auth::login($user, remember: true);
        Session::regenerate();

        $this->redirectIntended(default: route('client.home', absolute: false), navigate: true);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->ensureIsNotRateLimited();

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        Session::regenerate();

        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header title="Entrar na sua conta" description="As suas marcações ou o painel do seu negócio" />

    <!-- Session Status -->
    <x-auth-session-status class="text-center" :status="session('status')" />

    @error('google')
        <flux:callout icon="exclamation-triangle" color="red"><flux:callout.text>{{ $message }}</flux:callout.text></flux:callout>
    @enderror

    <x-google-button divider="after" />

    <div class="grid grid-cols-2 gap-1 rounded-xl bg-zinc-100 p-1 text-sm font-semibold dark:bg-zinc-800" role="tablist">
        @foreach (['phone' => 'Com o telefone', 'email' => 'Com email'] as $key => $label)
            <button type="button" role="tab" aria-selected="{{ $mode === $key ? 'true' : 'false' }}" wire:click="$set('mode', '{{ $key }}')" @class([
                'rounded-lg py-2 transition',
                'bg-white text-zinc-900 shadow-sm dark:bg-zinc-900 dark:text-white' => $mode === $key,
                'text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300' => $mode !== $key,
            ])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($mode === 'phone')
    <form wire:submit="loginWithPhone" class="flex flex-col gap-6">
        <flux:text class="-mt-2 text-sm">Para clientes. Enviamos um código por {{ config('messaging.channel') === 'whatsapp' ? 'WhatsApp' : 'SMS' }}, sem palavra-passe. As contas Empresa entram com email.</flux:text>

        <flux:field>
            <flux:label>Telemóvel</flux:label>
            <div class="flex gap-2">
                <flux:input wire:model="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="923 000 000" class="min-w-0 flex-1" autofocus />
                <flux:button wire:click="sendCode" wire:loading.attr="disabled" wire:target="sendCode" class="shrink-0">{{ $codeSent ? 'Reenviar' : 'Enviar código' }}</flux:button>
            </div>
            <flux:error name="phone" />
        </flux:field>

        @if ($codeSent)
            <flux:field>
                <flux:label>Código recebido</flux:label>
                <flux:input wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="6 dígitos" class="max-w-40 tracking-[0.3em]" />
                <flux:description>Enviámos para {{ $phone }}. Pode demorar até um minuto.</flux:description>
                <flux:error name="code" />
            </flux:field>

            <flux:field>
                <flux:label>O seu nome <span class="font-normal text-zinc-500">(só na primeira vez)</span></flux:label>
                <flux:input wire:model="name" autocomplete="name" />
                <flux:error name="name" />
            </flux:field>

            <flux:button variant="primary" type="submit" class="w-full">Entrar</flux:button>
        @endif
    </form>
    @else
    <form wire:submit="login" class="flex flex-col gap-6">
        <!-- Email Address -->
        <flux:input wire:model="email" label="Email" type="email" name="email" required autocomplete="email" placeholder="nome@exemplo.com" />

        <!-- Password -->
        <div class="relative">
            <flux:input
                wire:model="password"
                label="{{ __('Password') }}"
                type="password"
                name="password"
                required
                autocomplete="current-password"
                placeholder="Palavra-passe"
            />

            @if (Route::has('password.request'))
                <x-text-link class="absolute right-0 top-0" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </x-text-link>
            @endif
        </div>

        <!-- Remember Me -->
        <flux:checkbox wire:model="remember" label="{{ __('Remember me') }}" />

        <div class="flex items-center justify-end">
            <flux:button variant="primary" type="submit" class="w-full">{{ __('Log in') }}</flux:button>
        </div>
    </form>
    @endif

    <div class="space-x-1 text-center text-sm text-zinc-600 dark:text-zinc-400">
        Ainda não tem conta?
        <x-text-link href="{{ route('register') }}">Criar conta</x-text-link>
    </div>
</div>
