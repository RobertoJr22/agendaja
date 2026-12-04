<?php

use App\Models\Business;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.onboarding')] #[Title('Configurar negócio')] class extends Component {
    public string $name = '';
    public string $slug = '';
    public string $phone = '';
    public string $address = '';
    public string $description = '';

    /** Enquanto o dono não mexer no link, ele acompanha o nome. */
    public bool $slugTouched = false;

    public function mount(): void
    {
        if (auth()->user()->business()->exists()) {
            $this->redirectRoute('dashboard', navigate: true);
        }
    }

    public function updatedName(string $value): void
    {
        if (! $this->slugTouched) {
            $this->slug = Str::slug($value);
        }
    }

    public function updatedSlug(string $value): void
    {
        $this->slugTouched = true;
        $this->slug = Str::slug($value);
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['required', 'alpha_dash', 'min:3', 'max:60', Rule::notIn(Business::RESERVED_SLUGS), Rule::unique('businesses', 'slug')],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+ ]{9,20}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
        ], [], [
            'name' => 'nome do negócio',
            'slug' => 'link',
            'phone' => 'telefone',
            'address' => 'morada',
            'description' => 'descrição',
        ]);

        $business = auth()->user()->business()->create($validated);
        $business->createDefaultSchedule();

        session()->flash('status', 'Negócio criado! Agora adicione os seus serviços.');

        $this->redirectRoute('services.index', navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-xl">
    <div class="mb-8 text-center animate-fade-up">
        <div class="mx-auto mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-600 text-white shadow-[var(--shadow-lift)]">
            <flux:icon.building-storefront class="size-7" />
        </div>
        <flux:heading size="xl" level="1" class="!font-extrabold tracking-tight">Vamos configurar o seu negócio</flux:heading>
        <flux:text class="mt-2">Leva menos de um minuto. Pode alterar tudo mais tarde.</flux:text>
    </div>

    <form wire:submit="save" class="card space-y-6 p-6 sm:p-8 animate-scale-in [animation-delay:80ms]">
        <flux:input wire:model.live.debounce.300ms="name" label="Nome do negócio" placeholder="Ex.: Barbearia Kilamba" required autofocus />

        <flux:field>
            <flux:label>Link da sua página de marcações</flux:label>
            <flux:input.group>
                <flux:input.group.prefix>{{ str(config('app.url'))->after('://') }}/</flux:input.group.prefix>
                <flux:input wire:model.blur="slug" placeholder="barbearia-kilamba" />
            </flux:input.group>
            <flux:description>É este link que vai partilhar com os clientes.</flux:description>
            <flux:error name="slug" />
        </flux:field>

        <div class="grid gap-6 sm:grid-cols-2">
            <flux:input wire:model="phone" label="Telefone" type="tel" placeholder="923 000 000" required />
            <flux:input wire:model="address" label="Morada" placeholder="Opcional" />
        </div>

        <flux:textarea wire:model="description" label="Descrição" rows="3" placeholder="Conte em poucas palavras o que faz (opcional)" />

        <flux:callout icon="clock" color="teal" class="!rounded-xl">
            <flux:callout.text>
                Vamos criar um horário inicial: <strong>seg–sex 08:00–17:00</strong> (almoço 12:00–13:00) e <strong>sábado 08:00–13:00</strong>. Pode ajustá-lo depois.
            </flux:callout.text>
        </flux:callout>

        <flux:button type="submit" variant="primary" class="w-full" icon-trailing="arrow-right">
            Criar negócio
        </flux:button>
    </form>
</div>
