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
    public string $birthDay = '';
    public string $birthMonth = '';

    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name;
        $this->phone = (string) $user->phone;
        $this->email = (string) $user->email;
        $this->birthDay = (string) $user->birthday?->format('j');
        $this->birthMonth = (string) $user->birthday?->format('n');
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
            'name' => ['required', 'string', 'max:80', new \App\Rules\CleanContent],
            'phone' => [$user->isClient() ? 'required' : 'nullable', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'],
            'email' => [$byPhone ? 'nullable' : 'required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'birthDay' => ['nullable', 'required_with:birthMonth', 'integer', 'between:1,31'],
            'birthMonth' => ['nullable', 'required_with:birthDay', 'integer', 'between:1,12'],
        ], ['birthDay.required_with' => 'Escolha o dia.', 'birthMonth.required_with' => 'Escolha o mês.'], ['name' => 'nome', 'phone' => 'telefone']);

        // Aniversário (só dia e mês; o ano guarda-se como 2000). Depois de posto, não se muda aqui:
        // assim ninguém o troca para apanhar ofertas de aniversário várias vezes.
        if ($user->isClient() && ! $user->birthday && filled($data['birthDay'])) {
            if (! checkdate((int) $data['birthMonth'], (int) $data['birthDay'], 2000)) {
                $this->addError('birthDay', 'Esse dia não existe nesse mês.');

                return;
            }
            $user->birthday = sprintf('2000-%02d-%02d', $data['birthMonth'], $data['birthDay']);
        }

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

        @if (auth()->user()->isClient())
            <div>
                <flux:label>Aniversário (opcional)</flux:label>
                @if (auth()->user()->birthday)
                    <p class="mt-2 text-sm">🎂 {{ auth()->user()->birthday->translatedFormat('j \\d\\e F') }}</p>
                    <flux:text class="mt-1 text-xs">Para o corrigir, use <a href="{{ route('report') }}" class="underline">Reportar um problema</a>.</flux:text>
                @else
                    <div class="mt-2 grid max-w-sm grid-cols-2 gap-3">
                        <flux:select wire:model="birthDay" placeholder="Dia">
                            @foreach (range(1, 31) as $d)
                                <flux:select.option :value="$d">{{ $d }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:select wire:model="birthMonth" placeholder="Mês">
                            @foreach (range(1, 12) as $m)
                                <flux:select.option :value="$m">{{ ucfirst(\Carbon\Carbon::create(2000, $m, 1)->translatedFormat('F')) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <flux:error name="birthDay" />
                    <flux:error name="birthMonth" />
                    <flux:text class="mt-1 text-xs">Recebe os parabéns e as ofertas de aniversário dos seus negócios. Depois de guardado, não se muda aqui.</flux:text>
                @endif
            </div>
        @endif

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
