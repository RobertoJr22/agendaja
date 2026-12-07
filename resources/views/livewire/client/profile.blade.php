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
        $this->email = (string) $user->email;
    }

    public function saveProfile(): void
    {
        $user = Auth::user();

        // Quem entra com o telefone: o número é o da entrada (não se muda aqui) e o email é opcional.
        $byPhone = $user->signsInWithPhone();

        if ($byPhone) {
            $this->phone = (string) $user->phone;
        }

        $data = $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'],
            'email' => [$byPhone ? 'nullable' : 'required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
        ], [], ['name' => 'nome', 'phone' => 'telefone']);

        $user->fill(['name' => $data['name'], 'phone' => CreateBooking::normalizePhone($data['phone']), 'email' => $data['email'] ?: null]);

        // Email novo: tem de ser confirmado outra vez.
        if ($user->isDirty('email') && $user->email) {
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
        // Contas só com telefone ainda não têm palavra-passe: criam uma, sem pedir a atual.
        $this->validate([
            'current_password' => Auth::user()->password ? ['required', 'string', 'current_password'] : ['nullable'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ], [], ['current_password' => 'palavra-passe atual', 'password' => 'nova palavra-passe']);

        Auth::user()->update(['password' => Hash::make($this->password)]);
        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(text: 'Palavra-passe alterada.', variant: 'success');
    }

    /** Moradas guardadas ao marcar serviços ao domicílio. */
    #[\Livewire\Attributes\Computed]
    public function addresses()
    {
        return Auth::user()->addresses()->get();
    }

    public function removeAddress(int $id): void
    {
        Auth::user()->addresses()->whereKey($id)->delete();
        unset($this->addresses);

        Flux::toast(text: 'Morada removida.');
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
            @if (auth()->user()->signsInWithPhone())
                <flux:input wire:model="phone" label="Telefone" type="tel" readonly description="É o número com que entra na conta." />
                <flux:input wire:model="email" label="Email (opcional)" type="email" autocomplete="email" />
            @else
                <flux:input wire:model="phone" label="Telefone" type="tel" autocomplete="tel" required />
                <flux:input wire:model="email" label="Email" type="email" autocomplete="email" required />
            @endif
        </div>
        <div class="flex justify-end">
            <flux:button type="submit" variant="primary">Guardar</flux:button>
        </div>
    </form>

    <section class="card space-y-4 p-5 sm:p-6">
        <div>
            <flux:heading>Moradas</flux:heading>
            <flux:text class="mt-1 text-sm">Para os serviços ao domicílio. Guardam-se quando marca e escolhe "Guardar esta morada".</flux:text>
        </div>
        @forelse ($this->addresses as $address)
            <div wire:key="address-{{ $address->id }}" class="flex items-start gap-3 rounded-xl border border-zinc-200 p-3 text-sm dark:border-zinc-700">
                <flux:icon.home variant="mini" class="mt-0.5 shrink-0 text-zinc-400" />
                <div class="min-w-0 flex-1">
                    <div class="font-medium">{{ $address->line() }}</div>
                    @if ($address->landmark)<div class="text-zinc-500">Referência: {{ $address->landmark }}</div>@endif
                </div>
                <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeAddress({{ $address->id }})" wire:confirm="Remover esta morada?" aria-label="Remover morada" />
            </div>
        @empty
            <p class="text-sm text-zinc-500">Ainda não tem moradas guardadas.</p>
        @endforelse
    </section>

    <form wire:submit="savePassword" class="card space-y-5 p-5 sm:p-6">
        @if (auth()->user()->password)
            <flux:heading>Palavra-passe</flux:heading>
            <flux:input wire:model="current_password" label="Palavra-passe atual" type="password" autocomplete="current-password" viewable />
        @else
            <div>
                <flux:heading>Palavra-passe (opcional)</flux:heading>
                <flux:text class="mt-1 text-sm">Entra com o telefone e um código. Se juntar um email, pode criar também uma palavra-passe.</flux:text>
            </div>
        @endif
        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input wire:model="password" label="Nova palavra-passe" type="password" autocomplete="new-password" viewable />
            <flux:input wire:model="password_confirmation" label="Confirmar" type="password" autocomplete="new-password" viewable />
        </div>
        <div class="flex justify-end">
            <flux:button type="submit">{{ auth()->user()->password ? 'Alterar palavra-passe' : 'Criar palavra-passe' }}</flux:button>
        </div>
    </form>
</div>
