<?php

use App\Actions\CreateBooking;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.client'), Title('Perfil')] class extends Component {
    public string $name = '';
    public string $phone = '';
    public string $email = '';

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name;
        $this->phone = (string) $user->phone;
        $this->email = $user->email;
    }

    public function saveProfile(): void
    {
        $user = Auth::user();

        $data = $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
        ], [], ['name' => 'nome', 'phone' => 'telefone']);

        $user->fill(['name' => $data['name'], 'phone' => CreateBooking::normalizePhone($data['phone']), 'email' => $data['email']]);

        // Email novo: tem de ser confirmado outra vez.
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
            $user->save();
            $user->sendEmailVerificationNotification();
        } else {
            $user->save();
        }

        Flux::toast(text: 'Os seus dados foram guardados.', variant: 'success');
    }

    public function savePassword(): void
    {
        $this->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ], [], ['current_password' => 'palavra-passe atual', 'password' => 'nova palavra-passe']);

        Auth::user()->update(['password' => Hash::make($this->password)]);
        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(text: 'Palavra-passe alterada.', variant: 'success');
    }
}; ?>

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight">Perfil</h1>
        <p class="text-sm text-zinc-500">O telefone é usado pelos negócios para o reconhecer nas marcações.</p>
    </div>

    <form wire:submit="saveProfile" class="card space-y-5 p-5 sm:p-6">
        <flux:heading>Os seus dados</flux:heading>
        <flux:input wire:model="name" label="Nome" autocomplete="name" required />
        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input wire:model="phone" label="Telefone" type="tel" autocomplete="tel" required />
            <flux:input wire:model="email" label="Email" type="email" autocomplete="email" required />
        </div>
        <div class="flex justify-end">
            <flux:button type="submit" variant="primary">Guardar</flux:button>
        </div>
    </form>

    <form wire:submit="savePassword" class="card space-y-5 p-5 sm:p-6">
        <flux:heading>Palavra-passe</flux:heading>
        <flux:input wire:model="current_password" label="Palavra-passe atual" type="password" autocomplete="current-password" viewable />
        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input wire:model="password" label="Nova palavra-passe" type="password" autocomplete="new-password" viewable />
            <flux:input wire:model="password_confirmation" label="Confirmar" type="password" autocomplete="new-password" viewable />
        </div>
        <div class="flex justify-end">
            <flux:button type="submit">Alterar palavra-passe</flux:button>
        </div>
    </form>
</div>
