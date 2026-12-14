<?php

use App\Enums\BookingStatus;
use App\Enums\BusinessCategory;
use App\Enums\BusinessMode;
use App\Enums\LateFeeType;
use App\Models\Business;
use App\Support\Phone;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Negócio')] class extends Component {
    // Dados
    public string $name = '';
    public string $slug = '';
    public string $phone = '';
    public string $whatsapp = '';
    public string $address = '';
    public string $description = '';
    public string $notice = '';

    // Categoria e localização (Explorar)
    public string $category = '';
    public string $category_other = '';
    public string $mode = '';
    public string $municipality = '';
    public string $neighborhood = '';
    public string $landmark = '';
    public ?float $latitude = null;
    public ?float $longitude = null;

    // Ao domicílio
    /** @var array<string> */
    public array $home_zones = [];
    public bool $home_fee_enabled = false;
    public int|string|null $home_fee = null;
    public int|string $home_travel_minutes = 30;

    // Agenda
    public int|string $buffer_minutes = 0;
    public int|string $min_notice_minutes = 60;
    public int|string $max_days_ahead = 30;

    // Regras
    public int|string $cancel_deadline_minutes = 120;
    public int|string $tolerance_minutes = 15;
    public int|string $max_active_bookings_per_phone = 2;
    public int|string $no_show_block_threshold = 3;

    // Multa
    public bool $late_fee_enabled = false;
    public string $late_fee_type = 'percent';
    public int|string|null $late_fee_value = 10;

    public ?string $savedSection = null;

    #[Computed]
    public function business(): Business
    {
        return auth()->user()->business;
    }

    public function mount(): void
    {
        $b = $this->business;

        $this->fill($b->only([
            'name', 'slug', 'buffer_minutes', 'min_notice_minutes', 'max_days_ahead',
            'cancel_deadline_minutes', 'tolerance_minutes', 'max_active_bookings_per_phone',
            'no_show_block_threshold', 'late_fee_enabled',
        ]));

        $this->phone = (string) $b->phone;
        $this->whatsapp = (string) $b->whatsapp;
        $this->mode = $b->businessMode()->value;
        $this->address = (string) $b->address;
        $this->description = (string) $b->description;
        $this->notice = (string) $b->notice;
        $this->category = (string) $b->category?->value;
        $this->category_other = (string) $b->category_other;
        $this->municipality = (string) $b->municipality;
        $this->neighborhood = (string) $b->neighborhood;
        $this->landmark = (string) $b->landmark;
        $this->latitude = $b->latitude;
        $this->longitude = $b->longitude;
        $this->home_zones = $b->home_zones ?? [];
        $this->home_fee_enabled = $b->homeFee() > 0;
        $this->home_fee = $b->homeFee() > 0 ? (int) $b->home_fee : null;
        $this->home_travel_minutes = $b->home_travel_minutes;
        $this->late_fee_type = $b->late_fee_type?->value ?? 'percent';
        $this->late_fee_value = $b->late_fee_value !== null ? (float) $b->late_fee_value : 10;
    }

    public function updatedSlug(string $value): void
    {
        $this->slug = Str::slug($value);
    }

    /** Cada categoria tem os seus modelos: mantém o escolhido, se a categoria o permite. */
    public function updatedCategory(string $value): void
    {
        if (BusinessCategory::tryFrom($value)) {
            $this->mode = Business::resolveMode($value, $this->mode)->value;
        }
    }

    public function saveInfo(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:80', new \App\Rules\CleanContent],
            'slug' => ['required', 'alpha_dash', 'min:3', 'max:60', Rule::notIn(Business::RESERVED_SLUGS), Rule::unique('businesses', 'slug')->ignore($this->business->id)],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+ ]{9,20}$/'],
            'whatsapp' => ['nullable', 'string', 'max:30', fn ($attr, $value, $fail) => Phone::isMobile($value) ?: $fail('Indique um número de telemóvel angolano (9 dígitos, começa por 9).')],
            'description' => ['nullable', 'string', 'max:500', new \App\Rules\CleanContent],
            'notice' => ['nullable', 'string', 'max:280', new \App\Rules\CleanContent],
        ], [], ['name' => 'nome', 'slug' => 'link', 'phone' => 'telefone', 'description' => 'descrição', 'notice' => 'aviso']);

        $this->business->update(array_map(fn ($v) => $v === '' ? null : $v, $validated));
        $this->savedSection = 'info';
    }

    public function saveLocation(): void
    {
        $validated = $this->validate(Business::profileRules(), [], Business::PROFILE_ATTRIBUTES);

        if ($validated['category'] !== 'outro') {
            $validated['category_other'] = null;
        }

        $validated['mode'] = Business::resolveMode($validated['category'], $validated['mode'] ?? null)->value;
        $this->mode = $validated['mode'];

        // Mudar de modelo muda a agenda: primeiro, atender ou cancelar as marcações (ou reservas) por fazer.
        if ($validated['mode'] !== $this->business->businessMode()->value
            && $this->business->bookings()->where('status', BookingStatus::Confirmed)->where('starts_at', '>=', now())->exists()) {
            $word = $this->business->usesTables() ? 'reservas' : 'marcações';
            $this->addError('mode', $validated['mode'] === BusinessMode::Contact->value
                ? "Tem {$word} por fazer. Pode passar a \"Só contacto\" depois de as atender ou cancelar."
                : "Tem {$word} por fazer. Pode mudar a forma como os clientes o usam depois de as atender ou cancelar.");

            return;
        }

        $this->business->update(array_map(fn ($v) => $v === '' ? null : $v, $validated));
        unset($this->business);
        $this->savedSection = 'location';
    }

    public function saveHome(): void
    {
        $validated = $this->validate([
            'home_zones' => ['array'],
            'home_zones.*' => [Rule::in(config('agendaja.municipalities'))],
            'home_travel_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'home_fee_enabled' => ['boolean'],
            'home_fee' => ['nullable', 'required_if:home_fee_enabled,true', 'numeric', 'min:1', 'max:1000000'],
        ], [], ['home_fee' => 'taxa de deslocação', 'home_travel_minutes' => 'tempo de deslocação']);

        // Todos os municípios marcados é o mesmo que "todos" (vazio).
        $zones = array_values(array_intersect(config('agendaja.municipalities'), $validated['home_zones']));

        $this->business->update([
            'home_zones' => count($zones) === count(config('agendaja.municipalities')) ? null : ($zones ?: null),
            'home_travel_minutes' => (int) $validated['home_travel_minutes'],
            'home_fee' => $this->home_fee_enabled ? $validated['home_fee'] : null,
        ]);

        $this->savedSection = 'home';
    }

    public function saveRules(): void
    {
        $validated = $this->validate([
            'buffer_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'min_notice_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'max_days_ahead' => ['required', 'integer', 'min:1', 'max:365'],
            'cancel_deadline_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'max_active_bookings_per_phone' => ['required', 'integer', 'min:1', 'max:20'],
            'no_show_block_threshold' => ['required', 'integer', 'min:1', 'max:20'],
            'late_fee_enabled' => ['boolean'],
            'late_fee_type' => ['required_if:late_fee_enabled,true', Rule::enum(LateFeeType::class)],
            'late_fee_value' => ['required_if:late_fee_enabled,true', 'nullable', 'numeric', 'min:0', $this->late_fee_type === 'percent' ? 'max:100' : 'max:1000000'],
        ], [], [
            'late_fee_value' => 'valor da multa',
        ]);

        $this->business->update($validated);
        $this->savedSection = 'rules';
    }
}; ?>

<div class="mx-auto w-full max-w-3xl">
    <x-page-header title="Negócio" subtitle="Os dados que os clientes veem e as regras das marcações.">
        <flux:button :href="url($slug)" target="_blank" variant="ghost" icon="arrow-top-right-on-square">Página pública</flux:button>
    </x-page-header>

    <div class="space-y-6">
        {{-- Dados do negócio --}}
        <form wire:submit="saveInfo" class="card space-y-6 p-5 sm:p-6 animate-fade-up">
            <flux:heading size="lg" class="!font-bold">Dados do negócio</flux:heading>

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:input wire:model="name" label="Nome" required />
                <flux:field>
                    <flux:label>Link</flux:label>
                    <flux:input.group>
                        <flux:input.group.prefix>/</flux:input.group.prefix>
                        <flux:input wire:model.blur="slug" />
                    </flux:input.group>
                    <flux:error name="slug" />
                </flux:field>
                <flux:input wire:model="phone" label="Telefone" type="tel" required />
                <flux:input wire:model="whatsapp" label="WhatsApp" type="tel" placeholder="923 000 000" description="Opcional. Os clientes escrevem-lhe a partir da sua página." />
            </div>

            <flux:textarea wire:model="description" label="Descrição" rows="2" />

            <flux:field>
                <flux:label>Aviso na página pública</flux:label>
                <flux:textarea wire:model="notice" rows="2" placeholder="Ex.: Hoje fechamos às 15h por motivos de força maior." />
                <flux:description>Aparece em destaque para quem abre a sua página. Deixe vazio para não mostrar.</flux:description>
                <flux:error name="notice" />
            </flux:field>

            <x-form-actions :saved="$savedSection === 'info'" label="Guardar dados" />
        </form>

        <livewire:business.photos />

        @unless (auth()->user()->business->isContactOnly())
            <livewire:business.retention />
            <livewire:business.deposit />
        @endunless

        {{-- Categoria e localização --}}
        <form wire:submit="saveLocation" id="localizacao" class="card scroll-mt-6 space-y-6 p-5 sm:p-6 animate-fade-up [animation-delay:40ms]">
            <div>
                <flux:heading size="lg" class="!font-bold">Categoria e localização</flux:heading>
                <flux:text class="mt-1">É assim que os clientes o encontram no Explorar.</flux:text>
            </div>

            @unless ($this->business->isListed())
                <flux:callout icon="magnifying-glass" color="amber" class="!rounded-xl">
                    <flux:callout.text>
                        O seu negócio ainda <strong>não aparece no Explorar</strong>.
                        Precisa de categoria e município{{ $this->business->isContactOnly() ? '' : ', e de pelo menos um serviço ativo' }}.
                    </flux:callout.text>
                </flux:callout>
            @endunless

            @include('livewire.business.partials.profile-fields')

            <flux:field>
                <flux:label>Sítio no mapa</flux:label>
                <flux:description>Opcional, mas ajuda o cliente a chegar: aparece no mapa da sua página e no botão "Abrir no Google Maps".</flux:description>
                <x-map :lat="$latitude" :lng="$longitude" editable class="mt-2" />
                <flux:error name="latitude" />
            </flux:field>

            <x-form-actions :saved="$savedSection === 'location'" label="Guardar localização" />
        </form>

        @unless ($this->business->isContactOnly())
        {{-- Ao domicílio --}}
        <form wire:submit="saveHome" id="domicilio" class="card scroll-mt-6 space-y-6 p-5 sm:p-6 animate-fade-up [animation-delay:60ms]">
            <div>
                <flux:heading size="lg" class="!font-bold">Ao domicílio</flux:heading>
                <flux:text class="mt-1">Vale para os serviços que marcou como "Domicílio" ou "Local ou domicílio", em <a href="{{ route('services.index') }}" class="font-medium text-brand-700 underline dark:text-brand-300">Serviços</a>.</flux:text>
            </div>

            @unless ($this->business->offersHome())
                <flux:callout icon="information-circle" color="zinc" class="!rounded-xl">
                    <flux:callout.text>Ainda não tem serviços ao domicílio. Estas regras só se aplicam quando tiver.</flux:callout.text>
                </flux:callout>
            @endunless

            <flux:field>
                <flux:label>Zonas que atende</flux:label>
                <flux:description>Os municípios onde vai a casa do cliente. Sem nenhum marcado, atende em todos.</flux:description>
                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach (config('agendaja.municipalities') as $m)
                        <flux:checkbox wire:model="home_zones" :value="$m" :label="$m" />
                    @endforeach
                </div>
                <flux:error name="home_zones" />
            </flux:field>

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:field>
                    <flux:select wire:model="home_travel_minutes" label="Tempo de deslocação">
                        @foreach ([0 => 'Sem tempo de deslocação', 15 => '15 min', 30 => '30 min', 45 => '45 min', 60 => '1 hora', 90 => '1h30', 120 => '2 horas'] as $m => $l)
                            <flux:select.option :value="$m">{{ $l }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:description>Antes e depois do serviço o profissional fica ocupado (ida e volta), para não ser marcado outro cliente entretanto.</flux:description>
                </flux:field>

                <div class="space-y-4">
                    <flux:switch wire:model.live="home_fee_enabled" label="Cobrar taxa de deslocação" description="Soma-se ao preço dos serviços." align="left" />
                    @if ($home_fee_enabled)
                        <flux:input wire:model="home_fee" type="number" min="0" step="100" label="Taxa (Kz)" placeholder="1500" class="animate-fade-in" />
                    @endif
                </div>
            </div>

            <x-form-actions :saved="$savedSection === 'home'" label="Guardar domicílio" />
        </form>

        {{-- Regras --}}
        <form wire:submit="saveRules" class="card space-y-8 p-5 sm:p-6 animate-fade-up [animation-delay:80ms]">
            <div>
                <flux:heading size="lg" class="!font-bold">Regras das marcações</flux:heading>
                <flux:text class="mt-1">Estas regras são mostradas ao cliente antes de confirmar a marcação.</flux:text>
            </div>

            <fieldset class="space-y-4">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500">Agenda</legend>
                <div class="grid gap-6 sm:grid-cols-3">
                    <flux:select wire:model="buffer_minutes" label="Intervalo entre marcações">
                        @foreach ([0, 5, 10, 15, 20, 30] as $m)
                            <flux:select.option :value="$m">{{ $m ? $m.' min' : 'Sem intervalo' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="min_notice_minutes" label="Antecedência mínima">
                        @foreach ([0 => 'Nenhuma', 30 => '30 min', 60 => '1 hora', 120 => '2 horas', 240 => '4 horas', 1440 => '1 dia'] as $m => $l)
                            <flux:select.option :value="$m">{{ $l }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="max_days_ahead" label="Marcar até">
                        @foreach ([7, 14, 30, 60, 90] as $d)
                            <flux:select.option :value="$d">{{ $d }} dias antes</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </fieldset>

            <fieldset class="space-y-4">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500">Cancelamentos e faltas</legend>
                <div class="grid gap-6 sm:grid-cols-3">
                    <flux:select wire:model="cancel_deadline_minutes" label="Cancelar até">
                        @foreach ([0 => 'A qualquer momento', 60 => '1 hora antes', 120 => '2 horas antes', 240 => '4 horas antes', 1440 => '1 dia antes'] as $m => $l)
                            <flux:select.option :value="$m">{{ $l }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="max_active_bookings_per_phone" type="number" min="1" max="20" label="Marcações ativas por cliente" />
                    <flux:input wire:model="no_show_block_threshold" type="number" min="1" max="20" label="Bloquear após (faltas)" />
                </div>
            </fieldset>

            <fieldset class="space-y-4">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500">Atrasos</legend>
                <div class="grid gap-6 sm:grid-cols-3">
                    <flux:select wire:model.live="tolerance_minutes" label="Tolerância">
                        @foreach ([0, 5, 10, 15, 20, 30] as $m)
                            <flux:select.option :value="$m">{{ $m ? $m.' min' : 'Sem tolerância' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:switch wire:model.live="late_fee_enabled" label="Cobrar multa por atraso" description="Aplicada uma vez, quando o atraso passa a tolerância. Pode sempre perdoar caso a caso." />

                    @if ($late_fee_enabled)
                        <div class="mt-5 grid gap-6 sm:grid-cols-2 animate-fade-in">
                            <flux:radio.group wire:model.live="late_fee_type" label="Tipo de multa" variant="segmented">
                                <flux:radio value="percent" label="Percentagem" />
                                <flux:radio value="fixed" label="Valor fixo" />
                            </flux:radio.group>
                            <flux:input wire:model.live.debounce.400ms="late_fee_value" type="number" min="0" step="{{ $late_fee_type === 'percent' ? 1 : 50 }}"
                                label="{{ $late_fee_type === 'percent' ? 'Percentagem (%)' : 'Valor (Kz)' }}" />
                        </div>

                        @if ($late_fee_value)
                            <div class="mt-4 flex gap-2 rounded-lg bg-highlight-400/10 p-3 text-sm text-highlight-600 dark:text-highlight-400 animate-fade-in">
                                <flux:icon.exclamation-triangle variant="mini" class="shrink-0" />
                                <span>O cliente vai ver: <strong>"Atrasos superiores a {{ $tolerance_minutes }} min têm multa de {{ $late_fee_type === 'percent' ? $late_fee_value.'% do valor' : format_kz($late_fee_value) }}."</strong></span>
                            </div>
                        @endif
                    @endif
                </div>
            </fieldset>

            <x-form-actions :saved="$savedSection === 'rules'" label="Guardar regras" />
        </form>
        @endunless
    </div>
</div>
