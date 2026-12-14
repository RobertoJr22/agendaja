<?php

use App\Actions\CreateBooking;
use App\Actions\PhoneSignIn;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    /** client = quem marca serviços; business = dono de um negócio. */
    #[Url(as: 'tipo')]
    public string $type = 'client';

    public string $name = '';
    public string $phone = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    // Conta Cliente só com o telefone (por defeito): código por SMS/WhatsApp, sem email.
    public string $method = 'phone';
    public string $code = '';
    public bool $codeSent = false;

    /** No registo só se criam contas novas: um número que já tem conta entra em «Entrar». */
    private function ensureNewPhone(PhoneSignIn $signIn): void
    {
        if ($signIn->existingUser($this->phone)) {
            throw ValidationException::withMessages(['phone' => 'Já existe uma conta associada a esse número. Para entrar nela, use «Entrar».']);
        }
    }

    public function sendCode(PhoneSignIn $signIn): void
    {
        $this->resetErrorBag();
        $this->validate(['name' => ['required', 'string', 'max:80']], attributes: ['name' => 'nome']);
        $this->ensureNewPhone($signIn);

        $signIn->sendCode($this->phone, 'phone');
        $this->codeSent = true;
        $this->code = '';
    }

    /** Mudou o número depois de pedir o código: tem de pedir outro. */
    public function updatedPhone(): void
    {
        $this->codeSent = false;
        $this->code = '';
    }

    public function registerWithPhone(PhoneSignIn $signIn): void
    {
        $this->resetErrorBag();
        $this->validate(['name' => ['required', 'string', 'max:80']], attributes: ['name' => 'nome']);

        if (! $this->codeSent) {
            $this->addError('phone', 'Peça o código e escreva-o abaixo para confirmar o número.');

            return;
        }

        $this->ensureNewPhone($signIn);

        $user = $signIn->signIn($this->phone, $this->code, $this->name, 'code', 'name');

        Auth::login($user, remember: true);
        session()->regenerate();

        $this->redirectIntended(route('client.home', absolute: false), navigate: true);
    }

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

        $isClient = $this->type !== 'business';

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255', new \App\Rules\CleanContent],
            'phone' => $isClient ? ['required', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'] : ['nullable'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ], attributes: ['name' => 'nome', 'phone' => 'telefone', 'password' => 'palavra-passe']);

        $validated['password'] = Hash::make($validated['password']);
        $validated['account_type'] = $isClient ? 'client' : 'business';
        $validated['phone'] = $isClient ? CreateBooking::normalizePhone($validated['phone']) : null;

        RateLimiter::hit($key, 3600);

        event(new Registered(($user = User::create($validated))));

        Auth::login($user);

        if ($isClient) {
            $this->redirectIntended(route('client.home', absolute: false), navigate: true);

            return;
        }

        $this->redirect(route('business.setup', absolute: false), navigate: true);
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header title="Criar conta" :description="$type === 'business' ? 'Comece a receber marcações online em minutos' : 'Marque serviços e acompanhe tudo num só sítio'" />

    {{-- Tipo de conta --}}
    <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Tipo de conta">
        @foreach (['client' => ['Quero marcar', 'Sou cliente', 'calendar-days'], 'business' => ['Tenho um negócio', 'Sou empresa', 'building-storefront']] as $value => [$title, $hint, $icon])
            <button type="button" wire:click="$set('type', '{{ $value }}')" role="radio" aria-checked="{{ $type === $value ? 'true' : 'false' }}" @class([
                'flex flex-col items-center gap-1 rounded-xl border p-3 text-center transition',
                'border-brand-600 bg-brand-50 text-brand-900 ring-1 ring-brand-600 dark:bg-brand-950/60 dark:text-brand-100' => $type === $value,
                'border-zinc-200 hover:border-brand-400 dark:border-zinc-700' => $type !== $value,
            ])>
                <flux:icon :name="$icon" class="size-6 {{ $type === $value ? 'text-brand-600' : 'text-zinc-400' }}" />
                <span class="text-sm font-semibold">{{ $title }}</span>
                <span class="text-xs text-zinc-500">{{ $hint }}</span>
            </button>
        @endforeach
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="text-center" :status="session('status')" />

    <x-google-error />

    <x-google-button divider="after" :href="route('auth.google', ['tipo' => $type === 'business' ? 'business' : 'client', 'registo' => 1])" />

    @if ($type !== 'business')
        <div class="grid grid-cols-2 gap-1 rounded-xl bg-zinc-100 p-1 text-sm font-semibold dark:bg-zinc-800" role="tablist">
            @foreach (['phone' => 'Com o telefone', 'email' => 'Com email'] as $key => $label)
                <button type="button" role="tab" aria-selected="{{ $method === $key ? 'true' : 'false' }}" wire:click="$set('method', '{{ $key }}')" @class([
                    'rounded-lg py-2 transition',
                    'bg-white text-zinc-900 shadow-sm dark:bg-zinc-900 dark:text-white' => $method === $key,
                    'text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300' => $method !== $key,
                ])>{{ $label }}</button>
            @endforeach
        </div>
    @endif

    @if ($type !== 'business' && $method === 'phone')
    <form wire:submit="registerWithPhone" class="flex flex-col gap-6">
        <flux:text class="-mt-2 text-sm">Sem email nem palavra-passe. Enviamos um código por {{ config('messaging.channel') === 'whatsapp' ? 'WhatsApp' : 'SMS' }} para confirmar o seu número.</flux:text>

        <flux:input wire:model="name" label="O seu nome" autocomplete="name" placeholder="Nome completo" required />

        <flux:field>
            <flux:label>Telemóvel</flux:label>
            <div class="flex gap-2">
                <flux:input wire:model.blur="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="923 000 000" class="min-w-0 flex-1" />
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

            <flux:button type="submit" variant="primary" class="w-full">Criar conta</flux:button>
        @endif

        <p class="text-center text-xs text-zinc-500 dark:text-zinc-400">
            Ao criar conta, aceita os <a href="{{ route('legal.terms') }}" target="_blank" class="underline hover:text-brand-600">Termos de utilização</a>
            e a <a href="{{ route('legal.privacy') }}" target="_blank" class="underline hover:text-brand-600">Política de privacidade</a>.
        </p>
    </form>
    @else
    <form wire:submit="register" class="flex flex-col gap-6">
        <!-- Name -->
        <div class="grid gap-2">
            <flux:input wire:model="name" id="name" label="O seu nome" type="text" name="name" required autofocus autocomplete="name" placeholder="Nome completo" />
        </div>

        @if ($type !== 'business')
            <flux:input wire:model="phone" id="phone" label="Telefone" type="tel" name="phone" required autocomplete="tel" placeholder="923 000 000" />
        @endif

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
    @endif

    <div class="space-x-1 text-center text-sm text-zinc-600 dark:text-zinc-400">
        Já tem conta?
        <x-text-link href="{{ route('login') }}">Entrar</x-text-link>
    </div>
</div>
