<?php

use App\Enums\BusinessCategory;
use App\Models\Business;
use App\Support\Phone;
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
    public string $category = '';
    public string $category_other = '';
    public string $mode = '';
    public bool $hasWhatsapp = true;
    public string $municipality = '';
    public string $neighborhood = '';
    public string $landmark = '';
    public ?float $latitude = null;
    public ?float $longitude = null;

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

    /** Cada categoria começa com o seu modelo (ou mantém o escolhido, se a categoria o permite). */
    public function updatedCategory(string $value): void
    {
        $this->mode = BusinessCategory::tryFrom($value) ? Business::resolveMode($value, $this->mode)->value : '';
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:80', new \App\Rules\CleanContent],
            'slug' => ['required', 'alpha_dash', 'min:3', 'max:60', Rule::notIn(Business::RESERVED_SLUGS), Rule::unique('businesses', 'slug')],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+ ]{9,20}$/'],
            'description' => ['nullable', 'string', 'max:500', new \App\Rules\CleanContent],
            ...Business::profileRules(),
        ], [], [
            'name' => 'nome do negócio',
            'slug' => 'link',
            'phone' => 'telefone',
            'description' => 'descrição',
            ...Business::PROFILE_ATTRIBUTES,
        ]);

        if ($validated['category'] !== 'outro') {
            $validated['category_other'] = null;
        }

        $validated['mode'] = Business::resolveMode($validated['category'], $validated['mode'] ?? null)->value;
        $validated['whatsapp'] = $this->hasWhatsapp && Phone::isMobile($validated['phone']) ? $validated['phone'] : null;

        $business = auth()->user()->business()->create(array_map(fn ($v) => $v === '' ? null : $v, $validated));
        $business->createDefaultSchedule();
        \App\Support\Alerts::newBusiness($business);

        if ($business->isContactOnly()) {
            session()->flash('status', 'Negócio criado! Junte o que '.($business->catalogLabel() === 'Menu' ? 'serve' : 'vende').' e as fotos para a sua página ficar completa.');
            $this->redirectRoute('catalog.index', navigate: true);

            return;
        }

        if ($business->usesStays()) {
            session()->flash('status', 'Negócio criado! Agora crie os tipos e as '.$business->stayWords()['units'].' para os clientes poderem reservar.');
            $this->redirectRoute('units.index', navigate: true);

            return;
        }

        if ($business->usesTables()) {
            session()->flash('status', 'Negócio criado! Agora crie as '.$business->spotWord(plural: true).' para os clientes poderem reservar.');
            $this->redirectRoute('spots.index', navigate: true);

            return;
        }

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
            <flux:label>Link da sua página</flux:label>
            <flux:input.group>
                <flux:input.group.prefix>{{ str(config('app.url'))->after('://') }}/</flux:input.group.prefix>
                <flux:input wire:model.blur="slug" placeholder="barbearia-kilamba" />
            </flux:input.group>
            <flux:description>É este link que vai partilhar com os clientes.</flux:description>
            <flux:error name="slug" />
        </flux:field>

        <div class="space-y-2">
            <flux:input wire:model="phone" label="Telefone" type="tel" placeholder="923 000 000" required />
            <flux:checkbox wire:model="hasWhatsapp" label="Este número tem WhatsApp (os clientes podem escrever-lhe)" />
        </div>

        @include('livewire.business.partials.profile-fields')
        <flux:text class="!-mt-3 text-sm">A categoria e o bairro ajudam os clientes a encontrá-lo no Explorar. O sítio exato no mapa pode marcar depois, em Negócio.</flux:text>

        <flux:textarea wire:model="description" label="Descrição" rows="3" placeholder="Conte em poucas palavras o que faz (opcional)" />

        <flux:callout icon="clock" color="teal" class="!rounded-xl">
            <flux:callout.text>
                Vamos criar um horário inicial: <strong>{{ (BusinessCategory::tryFrom($category) ?? BusinessCategory::Other)->defaultScheduleSummary() }}</strong>. Pode ajustá-lo depois.
            </flux:callout.text>
        </flux:callout>

        <flux:button type="submit" variant="primary" class="w-full" icon-trailing="arrow-right">
            Criar negócio
        </flux:button>
    </form>
</div>
