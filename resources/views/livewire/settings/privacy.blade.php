<?php

use App\Livewire\Actions\Logout;
use App\Livewire\Concerns\UsesAccountLayout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/** Definições › Privacidade e dados: descarregar os dados e apagar a conta. */
new #[Title('Privacidade e dados · Definições')] class extends Component {
    use UsesAccountLayout;

    public string $password = '';
    public string $confirmWord = '';

    public function deleteAccount(Logout $logout): void
    {
        $user = Auth::user();

        // Com palavra-passe, pede-a; sem (só telefone ou Google), escreve APAGAR.
        if ($user->password) {
            $this->validate(['password' => ['required', 'string', 'current_password']], [], ['password' => 'palavra-passe']);
        } elseif (mb_strtoupper(trim($this->confirmWord)) !== 'APAGAR') {
            throw ValidationException::withMessages(['confirmWord' => 'Escreva APAGAR para confirmar.']);
        }

        tap($user, $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}; ?>

<x-settings.layout heading="Privacidade e dados" subheading="Os seus dados são seus: pode levá-los ou apagá-los quando quiser.">
    <section class="card space-y-3 p-5 sm:p-6">
        <flux:heading>O que guardamos</flux:heading>
        <ul class="space-y-2 text-sm text-zinc-600 dark:text-zinc-300">
            <li class="flex gap-2"><flux:icon.check variant="mini" class="mt-0.5 shrink-0 text-brand-600" /> Os dados da conta (nome, telefone, email) e as moradas que guardou.</li>
            <li class="flex gap-2"><flux:icon.check variant="mini" class="mt-0.5 shrink-0 text-brand-600" /> As suas {{ auth()->user()->isClient() ? 'marcações, avaliações, mensagens, favoritos e avisos' : 'marcações e o seu negócio' }}.</li>
            <li class="flex gap-2"><flux:icon.x-mark variant="mini" class="mt-0.5 shrink-0 text-zinc-400" /> Não vendemos dados a ninguém. Os negócios só veem o que precisam para o atender.</li>
        </ul>
        <a href="{{ route('legal.privacy') }}" class="inline-block text-sm font-medium text-brand-700 hover:underline dark:text-brand-300">Ler a política de privacidade</a>
    </section>

    <section class="card flex flex-wrap items-center gap-4 p-5 sm:p-6">
        <div class="min-w-0 flex-1">
            <flux:heading>Descarregar os meus dados</flux:heading>
            <flux:text class="mt-1 text-sm">Um ficheiro com tudo o que o AgendaJá guarda sobre si.</flux:text>
        </div>
        <flux:button icon="arrow-down-tray" :href="route('settings.export')">Descarregar</flux:button>
    </section>

    <section class="card space-y-4 border-red-200 p-5 sm:p-6 dark:border-red-900/60">
        <div>
            <flux:heading class="!text-red-600">Apagar a conta</flux:heading>
            <flux:text class="mt-1 text-sm">
                @if (auth()->user()->business)
                    Apaga a sua conta <strong>e o negócio {{ auth()->user()->business->name }}</strong>: página, serviços, agenda, clientes e marcações. Os clientes deixam de poder marcar. Não dá para desfazer.
                @else
                    Apaga a sua conta, as moradas, os favoritos e os avisos. As marcações ficam nos negócios, sem ligação à sua conta. Não dá para desfazer.
                @endif
            </flux:text>
        </div>
        <flux:modal.trigger name="delete-account">
            <flux:button variant="danger" icon="trash">Apagar a conta</flux:button>
        </flux:modal.trigger>
    </section>

    <flux:modal name="delete-account" :show="$errors->isNotEmpty()" class="w-full max-w-md">
        <form wire:submit="deleteAccount" class="space-y-5">
            <div>
                <flux:heading size="lg">Apagar a conta de vez?</flux:heading>
                <flux:text class="mt-1">{{ auth()->user()->business ? 'O negócio também é apagado. ' : '' }}Não dá para desfazer. Se quiser, descarregue antes os seus dados.</flux:text>
            </div>
            @if (auth()->user()->password)
                <flux:input wire:model="password" label="Palavra-passe" type="password" autocomplete="current-password" viewable />
            @else
                <flux:input wire:model="confirmWord" label="Escreva APAGAR para confirmar" autocomplete="off" />
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Apagar de vez</flux:button>
            </div>
        </form>
    </flux:modal>
</x-settings.layout>
