<?php

use App\Actions\CreateBooking;
use App\Livewire\Concerns\UsesAccountLayout;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/** Definições › Perfil: nome, telefone, email e (clientes) moradas guardadas. */
new #[Title('Perfil · Definições')] class extends Component {
    use UsesAccountLayout;

    public string $name = '';
    public string $phone = '';
    public string $email = '';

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
            'phone' => [$user->isClient() ? 'required' : 'nullable', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'],
            'email' => [$byPhone ? 'nullable' : 'required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
        ], [], ['name' => 'nome', 'phone' => 'telefone']);

        $user->fill([
            'name' => $data['name'],
            'phone' => filled($data['phone']) ? CreateBooking::normalizePhone($data['phone']) : null,
            'email' => $data['email'] ?: null,
        ]);

        // Email novo: tem de ser confirmado outra vez.
        if ($user->isDirty('email') && $user->email) {
            $user->email_verified_at = null;
            $user->save();
            $user->sendEmailVerificationNotification();
        } else {
            $user->save();
        }

        $this->dispatch('profile-updated', name: $user->name);
        Flux::toast(text: 'Os seus dados foram guardados.', variant: 'success');
    }

    public function resendVerification(): void
    {
        $user = Auth::user();

        if ($user->email && ! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
            Flux::toast(text: 'Enviámos um novo link de confirmação para '.$user->email.'.');
        }
    }

    /** Moradas guardadas ao marcar serviços ao domicílio. */
    #[Computed]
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

<x-settings.layout heading="Perfil" :subheading="auth()->user()->isClient() ? 'O telefone é usado pelos negócios para o reconhecer nas marcações.' : 'Os dados da sua conta. Os dados do negócio ficam em «Dados, regras e sinal».'">
    <form wire:submit="saveProfile" class="card space-y-5 p-5 sm:p-6">
        <flux:input wire:model="name" label="Nome" autocomplete="name" required />
        <div class="grid gap-5 sm:grid-cols-2">
            @if (auth()->user()->signsInWithPhone())
                <flux:input wire:model="phone" label="Telefone" type="tel" readonly description="É o número com que entra na conta." />
                <flux:input wire:model="email" label="Email (opcional)" type="email" autocomplete="email" />
            @else
                <flux:input wire:model="phone" label="Telefone{{ auth()->user()->isClient() ? '' : ' (opcional)' }}" type="tel" autocomplete="tel" :required="auth()->user()->isClient()" />
                <flux:input wire:model="email" label="Email" type="email" autocomplete="email" required />
            @endif
        </div>

        @if (auth()->user()->email && ! auth()->user()->hasVerifiedEmail())
            <div class="flex flex-wrap items-center gap-2 rounded-lg bg-highlight-400/10 p-3 text-sm text-highlight-600 dark:text-highlight-400">
                <flux:icon.exclamation-triangle variant="mini" class="shrink-0" />
                <span class="flex-1">O email ainda não está confirmado.</span>
                <button type="button" wire:click="resendVerification" class="font-semibold underline">Enviar outra vez</button>
            </div>
        @endif

        <div class="flex justify-end">
            <flux:button type="submit" variant="primary">Guardar</flux:button>
        </div>
    </form>

    @if (auth()->user()->isClient())
        <section class="card space-y-4 p-5 sm:p-6">
            <div>
                <flux:heading>Moradas</flux:heading>
                <flux:text class="mt-1 text-sm">Para os serviços ao domicílio. Guardam-se quando marca e escolhe «Guardar esta morada».</flux:text>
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
    @endif
</x-settings.layout>
