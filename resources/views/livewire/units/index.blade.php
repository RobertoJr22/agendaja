<?php

use App\Enums\BookingStatus;
use App\Models\Unit;
use App\Models\UnitType;
use App\Support\ImageUpload;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Modelo Quarto (docs/PLANO-NEGOCIOS.md, Fase C): tipos (Quarto duplo, Suite, Toyota Hilux…),
 * as unidades de cada tipo, datas bloqueadas e as regras das estadias.
 * Desligar as reservas não apaga nada.
 */
new class extends Component {
    use WithFileUploads;

    // Regras
    public bool $accepts_reservations = true;
    public string $checkin_time = '14:00';
    public string $checkout_time = '12:00';
    public int|string $min_nights = 1;
    public int|string $stay_cancel_days = 1;
    public bool $rent_hours = false;
    public bool $rent_days = true;
    public bool $rent_months = false;
    public int|string $min_hours = 1;
    public int|string $prep_minutes = 0;
    public bool $savedRules = false;

    // Tipo
    public ?int $typeId = null;
    public string $type_name = '';
    public string $type_description = '';
    public int|string $type_price = '';
    public int|string $type_price_hour = '';
    public int|string $type_price_month = '';
    public int|string $type_max_guests = 2;
    public array $type_amenities = [];
    public int|string $type_count = 1;
    public bool $type_is_active = true;
    public array $newPhotos = [];
    public array $keptPhotos = [];

    // Unidade
    public ?int $unitId = null;
    public ?int $unit_type_id = null;
    public string $unit_name = '';
    public bool $unit_is_active = true;

    // Bloquear datas
    public ?int $blockUnitId = null;
    public string $block_from = '';
    public string $block_to = '';
    public string $block_reason = '';

    /** O que se vai apagar: ['type' | 'unit', id]. */
    public ?array $deleting = null;

    public function mount(): void
    {
        $b = $this->business;
        $this->accepts_reservations = $b->accepts_reservations;
        $this->checkin_time = substr((string) $b->checkin_time, 0, 5) ?: '14:00';
        $this->checkout_time = substr((string) $b->checkout_time, 0, 5) ?: '12:00';
        $this->min_nights = $b->min_nights ?? 1;
        $this->stay_cancel_days = $b->stay_cancel_days ?? 1;
        $this->rent_hours = (bool) $b->rent_hours;
        $this->rent_days = $b->rent_days !== false;
        $this->rent_months = (bool) $b->rent_months;
        $this->min_hours = $b->min_hours ?? 1;
        $this->prep_minutes = $b->prep_minutes ?? 0;
    }

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function types()
    {
        return $this->business->unitTypes()
            ->with(['units.blocks' => fn ($q) => $q->where('ends_on', '>=', today())])
            ->get();
    }

    public function rendering($view): void
    {
        $view->title(ucfirst($this->business->stayWords()['units']));
    }

    // ── Regras ──────────────────────────────────────────────────────

    public function saveRules(): void
    {
        $data = $this->validate([
            'checkin_time' => ['required', 'date_format:H:i'],
            'checkout_time' => ['required', 'date_format:H:i'],
            'min_nights' => ['required', 'integer', 'min:1', 'max:60'],
            'stay_cancel_days' => ['required', 'integer', 'min:0', 'max:60'],
            'rent_hours' => ['boolean'],
            'rent_days' => ['boolean'],
            'rent_months' => ['boolean'],
            'min_hours' => ['required', 'integer', 'min:1', 'max:24'],
            'prep_minutes' => ['required', 'integer', 'min:0', 'max:240'],
        ], [], [
            'checkin_time' => 'hora de entrada', 'checkout_time' => 'hora de saída',
            'min_nights' => 'estadia mínima', 'stay_cancel_days' => 'prazo para cancelar',
            'min_hours' => 'mínimo de horas', 'prep_minutes' => 'tempo de preparação',
        ]);

        if (! $data['rent_hours'] && ! $data['rent_days'] && ! $data['rent_months']) {
            $this->addError('rent_days', 'Escolha pelo menos uma forma de alugar.');

            return;
        }

        $this->business->update($data);
        unset($this->business);
        $this->savedRules = true;
    }

    /** O interruptor grava logo: é a decisão mais importante da página. */
    public function updatedAcceptsReservations(): void
    {
        $this->business->update(['accepts_reservations' => $this->accepts_reservations]);
    }

    // ── Tipos ───────────────────────────────────────────────────────

    public function createType(): void
    {
        $this->resetTypeForm();
        Flux::modal('type-form')->show();
    }

    public function editType(int $id): void
    {
        $type = $this->findType($id);

        $this->resetTypeForm();
        $this->typeId = $type->id;
        $this->type_name = $type->name;
        $this->type_description = (string) $type->description;
        $this->type_price = $type->price === null ? '' : (int) $type->price;
        $this->type_price_hour = $type->price_hour === null ? '' : (int) $type->price_hour;
        $this->type_price_month = $type->price_month === null ? '' : (int) $type->price_month;
        $this->type_max_guests = $type->max_guests;
        $this->type_amenities = $type->amenities ?? [];
        $this->type_is_active = $type->is_active;
        $this->keptPhotos = $type->photos ?? [];

        Flux::modal('type-form')->show();
    }

    public function removePhoto(int $index): void
    {
        unset($this->keptPhotos[$index]);
        $this->keptPhotos = array_values($this->keptPhotos);
    }

    public function removeNewPhoto(int $index): void
    {
        unset($this->newPhotos[$index]);
        $this->newPhotos = array_values($this->newPhotos);
    }

    public function saveType(): void
    {
        if (! $this->typeId && $this->types->count() >= UnitType::MAX) {
            $this->addError('type_name', 'Já tem o máximo de '.UnitType::MAX.' tipos.');

            return;
        }

        $options = $this->business->category?->amenityOptions() ?? [];

        $data = $this->validate([
            'type_name' => ['required', 'string', 'max:60', new \App\Rules\CleanContent],
            'type_description' => ['nullable', 'string', 'max:500', new \App\Rules\CleanContent],
            'type_price' => [$this->business->rent_days !== false ? 'required' : 'nullable', 'numeric', 'min:0', 'max:100000000'],
            'type_price_hour' => [$this->business->rent_hours ? 'required' : 'nullable', 'numeric', 'min:0', 'max:100000000'],
            'type_price_month' => [$this->business->rent_months ? 'required' : 'nullable', 'numeric', 'min:0', 'max:1000000000'],
            'type_max_guests' => ['required', 'integer', 'min:1', 'max:500'],
            'type_amenities' => ['array'],
            'type_amenities.*' => [Rule::in($options)],
            'type_count' => ['required', 'integer', 'min:1', 'max:50'],
            'type_is_active' => ['boolean'],
            'newPhotos' => ['array', 'max:'.UnitType::MAX_PHOTOS],
            'newPhotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [], [
            'type_name' => 'nome', 'type_description' => 'descrição', 'type_price' => 'preço por '.$this->business->periodWord('day'),
            'type_price_hour' => 'preço por hora', 'type_price_month' => 'preço por mês',
            'type_max_guests' => 'pessoas', 'type_count' => 'quantas', 'newPhotos.*' => 'foto',
        ]);

        if (count($this->keptPhotos) + count($this->newPhotos) > UnitType::MAX_PHOTOS) {
            $this->addError('newPhotos', 'No máximo '.UnitType::MAX_PHOTOS.' fotos.');

            return;
        }

        $type = $this->typeId ? $this->findType($this->typeId) : null;

        if (! $type && $this->business->units()->count() + (int) $data['type_count'] > Unit::MAX) {
            $this->addError('type_count', 'O máximo é '.Unit::MAX.' '.$this->business->stayWords()['units'].' por negócio.');

            return;
        }

        // Fotos: as que ficaram mais as novas; as tiradas apagam-se do disco.
        $photos = $this->keptPhotos;
        foreach ($this->newPhotos as $file) {
            $photos[] = ImageUpload::store($file, 'businesses/'.$this->business->id.'/unidades', 1600);
        }
        foreach (array_diff($type?->photos ?? [], $photos) as $gone) {
            ImageUpload::delete($gone);
        }

        $values = [
            'name' => $data['type_name'],
            'description' => $data['type_description'] ?: null,
            // Um período desligado guarda o preço que tinha (volta se o dono o ligar outra vez).
            'price' => $data['type_price'] === '' || $data['type_price'] === null ? $type?->price : $data['type_price'],
            'price_hour' => $data['type_price_hour'] === '' || $data['type_price_hour'] === null ? $type?->price_hour : $data['type_price_hour'],
            'price_month' => $data['type_price_month'] === '' || $data['type_price_month'] === null ? $type?->price_month : $data['type_price_month'],
            'max_guests' => $data['type_max_guests'],
            'amenities' => array_values(array_intersect($options, $data['type_amenities'])) ?: null,
            'photos' => $photos ?: null,
            'is_active' => $data['type_is_active'],
        ];

        if ($type) {
            $type->update($values);
        } else {
            $type = $this->business->unitTypes()->create($values + ['position' => (int) $this->types->max('position') + 1]);
            $this->createUnits($type, (int) $data['type_count']);
        }

        unset($this->types);
        Flux::modal('type-form')->close();
        $this->resetTypeForm();
    }

    public function toggleType(int $id): void
    {
        $type = $this->findType($id);
        $type->update(['is_active' => ! $type->is_active]);
        unset($this->types);
    }

    // ── Unidades ────────────────────────────────────────────────────

    public function createUnit(int $typeId): void
    {
        $this->resetUnitForm();
        $this->unit_type_id = $this->findType($typeId)->id;
        $this->unit_name = ucfirst($this->business->stayWords()['unit']).' '.($this->business->units()->count() + 1);
        Flux::modal('unit-form')->show();
    }

    public function editUnit(int $id): void
    {
        $unit = $this->findUnit($id);

        $this->resetUnitForm();
        $this->unitId = $unit->id;
        $this->unit_type_id = $unit->unit_type_id;
        $this->unit_name = $unit->name;
        $this->unit_is_active = $unit->is_active;

        Flux::modal('unit-form')->show();
    }

    public function saveUnit(): void
    {
        $data = $this->validate([
            'unit_type_id' => ['required', Rule::in($this->types->pluck('id')->all())],
            'unit_name' => ['required', 'string', 'max:40', new \App\Rules\CleanContent],
            'unit_is_active' => ['boolean'],
        ], [], ['unit_type_id' => 'tipo', 'unit_name' => 'nome']);

        $values = ['unit_type_id' => $data['unit_type_id'], 'name' => $data['unit_name'], 'is_active' => $data['unit_is_active']];

        if ($this->unitId) {
            $this->findUnit($this->unitId)->update($values);
        } else {
            if ($this->business->units()->count() >= Unit::MAX) {
                $this->addError('unit_name', 'O máximo é '.Unit::MAX.' por negócio.');

                return;
            }

            $this->business->units()->create($values + ['position' => (int) $this->business->units()->max('position') + 1]);
        }

        unset($this->types);
        Flux::modal('unit-form')->close();
        $this->resetUnitForm();
    }

    public function toggleUnit(int $id): void
    {
        $unit = $this->findUnit($id);
        $unit->update(['is_active' => ! $unit->is_active]);
        unset($this->types);
    }

    // ── Bloquear datas ──────────────────────────────────────────────

    public function openBlock(int $unitId): void
    {
        $this->blockUnitId = $this->findUnit($unitId)->id;
        $this->block_from = today()->toDateString();
        $this->block_to = today()->toDateString();
        $this->block_reason = '';
        $this->resetValidation();
        Flux::modal('block-form')->show();
    }

    public function saveBlock(): void
    {
        $data = $this->validate([
            'block_from' => ['required', 'date', 'after_or_equal:today'],
            'block_to' => ['required', 'date', 'after_or_equal:block_from'],
            'block_reason' => ['nullable', 'string', 'max:100'],
        ], [
            'block_from.after_or_equal' => 'Escolha hoje ou um dia a seguir.',
            'block_to.after_or_equal' => 'O último dia não pode ser antes do primeiro.',
        ], ['block_from' => 'primeiro dia', 'block_to' => 'último dia', 'block_reason' => 'motivo']);

        $unit = $this->findUnit($this->blockUnitId);
        $from = CarbonImmutable::parse($data['block_from']);
        $to = CarbonImmutable::parse($data['block_to']);

        // Uma unidade com estadia nessas datas não se bloqueia: primeiro, mudar ou cancelar.
        $busy = $this->business->bookings()
            ->where('unit_id', $unit->id)
            ->where('status', BookingStatus::Confirmed)
            ->where('stay_from', '<=', $to)
            ->where('stay_to', '>', $from)
            ->exists();

        if ($busy) {
            $this->addError('block_from', 'Já há uma reserva nestas datas. Mude-a de '.$this->business->stayWords()['unit'].' ou cancele-a primeiro.');

            return;
        }

        $unit->blocks()->create([
            'business_id' => $this->business->id,
            'starts_on' => $from,
            'ends_on' => $to,
            'reason' => $data['block_reason'] ?: null,
        ]);

        unset($this->types);
        Flux::modal('block-form')->close();
    }

    public function removeBlock(int $id): void
    {
        $this->business->unitBlocks()->findOrFail($id)->delete();
        unset($this->types);
    }

    // ── Apagar ──────────────────────────────────────────────────────

    public function confirmDelete(string $what, int $id): void
    {
        $what === 'type' ? $this->findType($id) : $this->findUnit($id);
        $this->deleting = [$what, $id];
        Flux::modal('unit-delete')->show();
    }

    public function delete(): void
    {
        [$what, $id] = $this->deleting ?? [null, null];
        $model = $what === 'type' ? $this->findType($id) : $this->findUnit($id);

        $pending = $this->business->bookings()
            ->where('status', BookingStatus::Confirmed)
            ->where('stay_to', '>=', today())
            ->where($what === 'type' ? 'unit_type_id' : 'unit_id', $model->id)
            ->exists();

        if ($pending) {
            Flux::modal('unit-delete')->close();
            Flux::toast(variant: 'danger', text: 'Tem reservas por fazer '.($what === 'type' ? 'neste tipo' : 'nesta unidade').'. Cancele-as ou mude-as primeiro.');

            return;
        }

        if ($model instanceof UnitType) {
            foreach ($model->photos ?? [] as $path) {
                ImageUpload::delete($path);
            }
        }

        $model->delete();
        $this->deleting = null;
        unset($this->types);
        Flux::modal('unit-delete')->close();
    }

    // ── Ajudas ──────────────────────────────────────────────────────

    /** Várias de uma vez: "Quarto 1", "Quarto 2"… a seguir às que já existem. */
    private function createUnits(UnitType $type, int $count): void
    {
        $next = $this->business->units()->count() + 1;
        $base = ucfirst($this->business->stayWords()['unit']);
        $position = (int) $this->business->units()->max('position');

        for ($i = 0; $i < $count; $i++) {
            $this->business->units()->create([
                'unit_type_id' => $type->id,
                'name' => $base.' '.($next + $i),
                'position' => $position + $i + 1,
            ]);
        }
    }

    private function findType(int $id): UnitType
    {
        return $this->business->unitTypes()->findOrFail($id);
    }

    private function findUnit(?int $id): Unit
    {
        return $this->business->units()->findOrFail($id);
    }

    private function resetTypeForm(): void
    {
        $this->reset(['typeId', 'type_name', 'type_description', 'type_price', 'type_price_hour', 'type_price_month', 'type_max_guests', 'type_amenities', 'type_count', 'type_is_active', 'newPhotos', 'keptPhotos']);
        $this->resetValidation();
    }

    private function resetUnitForm(): void
    {
        $this->reset(['unitId', 'unit_type_id', 'unit_name', 'unit_is_active']);
        $this->resetValidation();
    }
}; ?>

@php($w = $this->business->stayWords())
<div class="mx-auto w-full max-w-5xl">
    <x-page-header :title="ucfirst($w['units'])" :subtitle="'Os tipos, as '.$w['units'].' de cada um e as regras das reservas.'">
        @if ($this->types->isNotEmpty())
            <flux:button variant="primary" icon="plus" wire:click="createType">Novo tipo</flux:button>
        @endif
    </x-page-header>

    {{-- Ligar / desligar as reservas --}}
    <div class="card mb-6 flex items-start gap-4 p-5 animate-fade-up">
        <div class="min-w-0 flex-1">
            <flux:heading>Aceitar reservas online</flux:heading>
            <flux:text class="mt-1">
                @if ($accepts_reservations)
                    Os clientes reservam pela sua página. Desligue quando não quiser reservas: os tipos e as {{ $w['units'] }} ficam guardados.
                @else
                    Desligado: a sua página mostra as fotos, o horário e os botões WhatsApp e Ligar, sem reservas. As reservas já feitas continuam válidas.
                @endif
            </flux:text>
        </div>
        <flux:switch wire:model.live="accepts_reservations" aria-label="Aceitar reservas online" />
    </div>

    @if ($this->types->isEmpty())
        <div class="card flex flex-col items-center px-6 py-16 text-center animate-fade-up">
            <div class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                <flux:icon.key class="size-7" />
            </div>
            <flux:heading size="lg">Comece pelos tipos</flux:heading>
            <flux:text class="mt-1 max-w-md">Um tipo junta as {{ $w['units'] }} iguais, com o mesmo preço e as mesmas fotos (ex.: {{ $w['unit'] === 'viatura' ? 'Toyota Hilux, Hyundai i10' : ($w['unit'] === 'espaço' ? 'Salão principal, Jardim' : 'Quarto duplo, Suite') }}). Depois diz quantas tem.</flux:text>
            <flux:button variant="primary" icon="plus" class="mt-6" wire:click="createType">Criar o primeiro tipo</flux:button>
        </div>
    @else
        <div class="space-y-4">
            @foreach ($this->types as $type)
                <section wire:key="type-{{ $type->id }}" @class(['card animate-fade-up', 'opacity-70' => ! $type->is_active])>
                    <div class="flex items-start gap-4 border-b border-zinc-100 p-4 dark:border-zinc-800">
                        <div class="size-16 shrink-0 overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-800">
                            @if ($url = $type->photoSmallUrls()[0] ?? null)
                                <img src="{{ $url }}" alt="" class="size-full object-cover">
                            @else
                                <flux:icon.photo class="m-auto mt-5 size-6 text-zinc-300 dark:text-zinc-600" />
                            @endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-bold">{{ $type->name }}</h2>
                                @unless ($type->is_active)
                                    <flux:badge size="sm" color="zinc">Escondido</flux:badge>
                                @endunless
                            </div>
                            <p class="flex flex-wrap items-center gap-x-1.5 text-sm">
                                @foreach ($this->business->rentPeriods() as $period)
                                    @if (($price = $type->priceFor($period)) !== null)
                                        <span><strong class="text-brand-700 dark:text-brand-300">{{ format_kz($price) }}</strong><span class="text-zinc-500">/{{ $this->business->periodWord($period) }}</span></span>
                                    @else
                                        <span class="text-xs font-semibold text-amber-600">Falta o preço por {{ $this->business->periodWord($period) }}</span>
                                    @endif
                                    <span class="text-zinc-300 dark:text-zinc-600">·</span>
                                @endforeach
                                <span class="text-zinc-500">{{ $type->guestsLabel() }}</span>
                            </p>
                            @if ($type->amenities)
                                <p class="mt-1 truncate text-xs text-zinc-500">{{ implode(' · ', $type->amenities) }}</p>
                            @endif
                        </div>
                        <div class="flex shrink-0 items-center">
                            <flux:button size="sm" variant="ghost" :icon="$type->is_active ? 'eye' : 'eye-slash'" wire:click="toggleType({{ $type->id }})" :aria-label="$type->is_active ? 'Esconder tipo' : 'Mostrar tipo'" />
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editType({{ $type->id }})" aria-label="Editar tipo" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmDelete('type', {{ $type->id }})" aria-label="Apagar tipo" />
                        </div>
                    </div>

                    <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @forelse ($type->units as $unit)
                            <div wire:key="unit-{{ $unit->id }}" @class(['px-4 py-2.5', 'opacity-60' => ! $unit->is_active])>
                                <div class="flex items-center gap-3">
                                    <flux:icon.key variant="mini" class="shrink-0 text-zinc-400" />
                                    <span class="min-w-0 flex-1 truncate font-medium">{{ $unit->name }}</span>
                                    @unless ($unit->is_active)
                                        <flux:badge size="sm" color="zinc">Desligado</flux:badge>
                                    @endunless
                                    <div class="flex shrink-0 items-center">
                                        <flux:button size="sm" variant="ghost" icon="no-symbol" wire:click="openBlock({{ $unit->id }})" aria-label="Bloquear datas" />
                                        <flux:button size="sm" variant="ghost" :icon="$unit->is_active ? 'eye' : 'eye-slash'" wire:click="toggleUnit({{ $unit->id }})" :aria-label="$unit->is_active ? 'Desligar' : 'Ligar'" />
                                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editUnit({{ $unit->id }})" aria-label="Editar" />
                                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmDelete('unit', {{ $unit->id }})" aria-label="Apagar" />
                                    </div>
                                </div>
                                @foreach ($unit->blocks as $block)
                                    <div wire:key="blk-{{ $block->id }}" class="ml-8 mt-1 flex items-center gap-2 text-sm text-amber-700 dark:text-amber-400">
                                        <flux:icon.no-symbol variant="micro" />
                                        <span>Bloqueado {{ $block->label() }}@if ($block->reason) · {{ $block->reason }}@endif</span>
                                        <button type="button" wire:click="removeBlock({{ $block->id }})" class="text-xs font-semibold underline">Tirar</button>
                                    </div>
                                @endforeach
                            </div>
                        @empty
                            <p class="px-4 py-3 text-sm text-zinc-500">Ainda sem {{ $w['units'] }} deste tipo.</p>
                        @endforelse
                    </div>

                    <div class="border-t border-zinc-100 p-2 dark:border-zinc-800">
                        <flux:button size="sm" variant="ghost" icon="plus" wire:click="createUnit({{ $type->id }})">Juntar {{ $w['unit'] }}</flux:button>
                    </div>
                </section>
            @endforeach
        </div>
    @endif

    {{-- Regras --}}
    <form wire:submit="saveRules" class="card mt-8 space-y-5 p-5 animate-fade-up">
        <div>
            <flux:heading>Regras das reservas</flux:heading>
            <flux:text class="mt-1">O cliente paga no local. Faltas e bloqueio seguem as regras de Negócio.</flux:text>
        </div>

        <div class="space-y-3">
            <flux:label>Como aluga</flux:label>
            <flux:text class="text-sm">Ligue as formas que quer. Em cada tipo põe o preço de cada uma.</flux:text>

            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:switch wire:model.live="rent_hours" label="Por hora" description="Para umas horas, dentro do horário do negócio." align="left" />
                @if ($rent_hours)
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="min_hours" type="number" min="1" max="24" label="Mínimo de horas" />
                        <flux:input wire:model="prep_minutes" type="number" min="0" max="240" step="15" label="Tempo de preparação (min)" :description:trailing="'Entre dois clientes, para '.($w['unit'] === 'viatura' ? 'limpar e abastecer' : 'arrumar').'. 0 = nenhum.'" />
                    </div>
                @endif
            </div>

            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:switch wire:model.live="rent_days" :label="'Por '.$w['per']" :description="$this->business->chargesPerDay() ? 'Dias inteiros: o último dia conta.' : 'Da entrada num dia à saída noutro.'" align="left" />
                @if ($rent_days)
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="checkin_time" type="time" :label="$w['inTime']" />
                        <flux:input wire:model="checkout_time" type="time" :label="$w['outTime']" />
                        <flux:input wire:model="min_nights" type="number" min="1" max="60" :label="'Mínimo de '.$w['pers']" />
                    </div>
                @endif
            </div>

            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:switch wire:model.live="rent_months" label="Por mês" description="De 1 a 6 meses, renovável. Para mais tempo, o cliente fala consigo." align="left" />
            </div>
            <flux:error name="rent_days" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="stay_cancel_days" type="number" min="0" max="60" label="Cancelar online até (dias antes)" description:trailing="0 = até ao próprio dia." />
        </div>
        <div class="flex items-center gap-3">
            <flux:button type="submit" variant="primary">Guardar</flux:button>
            @if ($savedRules)
                <span class="text-sm text-emerald-600">Guardado.</span>
            @endif
        </div>
    </form>

    {{-- Tipo --}}
    <flux:modal name="type-form" class="w-full max-w-lg">
        <form wire:submit="saveType" class="space-y-6">
            <flux:heading size="lg">{{ $typeId ? 'Editar tipo' : 'Novo tipo' }}</flux:heading>

            <flux:input wire:model="type_name" label="Nome" :placeholder="$w['unit'] === 'viatura' ? 'Ex.: Toyota Hilux' : ($w['unit'] === 'espaço' ? 'Ex.: Salão principal' : 'Ex.: Quarto duplo, Suite')" required />
            <flux:textarea wire:model="type_description" label="Descrição" rows="2" placeholder="Opcional." />
            <div class="grid grid-cols-2 gap-4">
                @if ($this->business->rent_hours)
                    <flux:input wire:model="type_price_hour" type="number" min="0" step="500" label="Preço por hora (Kz)" required />
                @endif
                @if ($this->business->rent_days !== false)
                    <flux:input wire:model="type_price" type="number" min="0" step="500" :label="'Preço por '.$w['per'].' (Kz)'" required />
                @endif
                @if ($this->business->rent_months)
                    <flux:input wire:model="type_price_month" type="number" min="0" step="1000" label="Preço por mês (Kz)" required />
                @endif
                <flux:input wire:model="type_max_guests" type="number" min="1" :label="$w['unit'] === 'viatura' ? 'Lugares' : 'Até quantas pessoas'" required />
            </div>

            @unless ($typeId)
                <flux:input wire:model="type_count" type="number" min="1" max="50" :label="'Quantos '.($w['unit'] === 'viatura' ? 'carros' : $w['units']).' deste tipo'" :description:trailing="'Ex.: 5 cria «'.ucfirst($w['unit']).' 1» a «'.ucfirst($w['unit']).' 5». Pode mudar os nomes depois.'" />
            @endunless

            <flux:checkbox.group wire:model="type_amenities" label="Comodidades">
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($this->business->category?->amenityOptions() ?? [] as $option)
                        <flux:checkbox :value="$option" :label="$option" />
                    @endforeach
                </div>
            </flux:checkbox.group>

            <div class="space-y-2">
                <flux:label>Fotos (até {{ UnitType::MAX_PHOTOS }})</flux:label>
                <div class="flex flex-wrap gap-2">
                    @foreach ($keptPhotos as $i => $path)
                        <div wire:key="kp-{{ $i }}" class="relative">
                            <img src="{{ Storage::disk('public')->url($path) }}" alt="" class="size-16 rounded-xl object-cover">
                            <button type="button" wire:click="removePhoto({{ $i }})" class="absolute -right-1.5 -top-1.5 rounded-full bg-zinc-900 p-0.5 text-white" aria-label="Tirar foto"><flux:icon.x-mark variant="micro" /></button>
                        </div>
                    @endforeach
                    @foreach ($newPhotos as $i => $file)
                        <div wire:key="np-{{ $i }}" class="relative">
                            <img src="{{ $file->temporaryUrl() }}" alt="" class="size-16 rounded-xl object-cover">
                            <button type="button" wire:click="removeNewPhoto({{ $i }})" class="absolute -right-1.5 -top-1.5 rounded-full bg-zinc-900 p-0.5 text-white" aria-label="Tirar foto"><flux:icon.x-mark variant="micro" /></button>
                        </div>
                    @endforeach
                </div>
                @if (count($keptPhotos) + count($newPhotos) < UnitType::MAX_PHOTOS)
                    <input type="file" wire:model="newPhotos" accept="image/*" multiple class="block w-full text-sm text-zinc-600 file:mr-3 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:font-semibold file:text-zinc-800 hover:file:bg-zinc-200 dark:text-zinc-400 dark:file:bg-zinc-800 dark:file:text-zinc-200">
                @endif
                <div wire:loading wire:target="newPhotos" class="text-sm text-zinc-500">A enviar as fotos…</div>
                <flux:error name="newPhotos" />
                <flux:error name="newPhotos.*" />
            </div>

            <flux:switch wire:model="type_is_active" label="Mostrar na página" align="left" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Unidade --}}
    <flux:modal name="unit-form" class="w-full max-w-md">
        <form wire:submit="saveUnit" class="space-y-6">
            <flux:heading size="lg">{{ $unitId ? 'Editar' : $w['new'] }}</flux:heading>
            <flux:select wire:model="unit_type_id" label="Tipo">
                @foreach ($this->types as $type)
                    <flux:select.option :value="$type->id">{{ $type->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="unit_name" label="Nome" :placeholder="$w['unit'] === 'viatura' ? 'Ex.: Hilux LD-12-34-AB' : 'Ex.: Quarto 101'" required />
            <flux:switch wire:model="unit_is_active" label="Ligado (pode ser reservado)" align="left" />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Bloquear datas --}}
    <flux:modal name="block-form" class="w-full max-w-md">
        <form wire:submit="saveBlock" class="space-y-6">
            <div>
                <flux:heading size="lg">Bloquear datas</flux:heading>
                <flux:text class="mt-1">Nestes dias não se pode reservar (obras, manutenção, uso próprio).</flux:text>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <flux:input wire:model="block_from" type="date" label="Primeiro dia" required />
                <flux:input wire:model="block_to" type="date" label="Último dia" required />
            </div>
            <flux:input wire:model="block_reason" label="Motivo" placeholder="Opcional. Ex.: Pintura" />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Bloquear</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Apagar --}}
    <flux:modal name="unit-delete" class="w-full max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ ($deleting[0] ?? null) === 'type' ? 'Apagar o tipo e as suas '.$w['units'].'?' : 'Apagar?' }}</flux:heading>
                <flux:text class="mt-2">Se é só por uns dias, bloqueie as datas ou desligue com o olho em vez de apagar.</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="delete">Apagar</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
