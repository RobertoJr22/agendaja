<?php

use App\Enums\BookingStatus;
use App\Models\Spot;
use App\Models\Zone;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

/**
 * Modelo Mesa/lugar (docs/PLANO-NEGOCIOS.md, Fase B): zonas, mesas e as regras das reservas.
 * Desligar as reservas não apaga nada: as zonas e as mesas ficam para quando voltar a ligar.
 */
new class extends Component {
    // Regras das reservas
    public bool $accepts_reservations = true;
    public int|string $reservation_minutes = 120;
    public int|string $reservation_step_minutes = 30;
    public int|string $max_party_online = 10;
    public bool $savedRules = false;

    // Zona
    public ?int $zoneId = null;
    public string $zone_name = '';
    public string $zone_description = '';
    public int|string|null $zone_min_spend = null;
    public int|string|null $zone_min_party = null;
    public bool $zone_accepts_online = true;

    // Mesa
    public ?int $spotId = null;
    public ?int $spot_zone_id = null;
    public string $spot_name = '';
    public int|string $spot_min_seats = 1;
    public int|string $spot_max_seats = 4;
    public int|string $spot_count = 1;
    public bool $spot_is_active = true;

    /** O que se vai apagar: ['zone' | 'spot', id]. */
    public ?array $deleting = null;

    public function mount(): void
    {
        $b = $this->business;
        $this->accepts_reservations = $b->accepts_reservations;
        $this->reservation_minutes = $b->reservation_minutes;
        $this->reservation_step_minutes = $b->reservation_step_minutes;
        $this->max_party_online = $b->max_party_online;
    }

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function zones()
    {
        return $this->business->zones()->with('spots')->get();
    }

    public function rendering($view): void
    {
        $view->title(ucfirst($this->business->spotWord(plural: true)));
    }

    // ── Regras das reservas ─────────────────────────────────────────

    public function saveRules(): void
    {
        $data = $this->validate([
            'accepts_reservations' => ['boolean'],
            'reservation_minutes' => ['required', 'integer', 'min:30', 'max:720'],
            'reservation_step_minutes' => ['required', 'integer', Rule::in([15, 30, 60])],
            'max_party_online' => ['required', 'integer', 'min:1', 'max:200'],
        ], [], [
            'reservation_minutes' => 'duração da reserva',
            'reservation_step_minutes' => 'intervalo entre horas',
            'max_party_online' => 'grupo máximo online',
        ]);

        $this->business->update($data);
        $this->savedRules = true;
    }

    /** O interruptor grava logo: é a decisão mais importante da página. */
    public function updatedAcceptsReservations(): void
    {
        $this->business->update(['accepts_reservations' => $this->accepts_reservations]);
    }

    // ── Zonas ───────────────────────────────────────────────────────

    public function createZone(): void
    {
        $this->resetZoneForm();
        Flux::modal('zone-form')->show();
    }

    public function editZone(int $id): void
    {
        $zone = $this->findZone($id);

        $this->resetZoneForm();
        $this->zoneId = $zone->id;
        $this->zone_name = $zone->name;
        $this->zone_description = (string) $zone->description;
        $this->zone_min_spend = $zone->min_spend !== null ? (int) $zone->min_spend : null;
        $this->zone_min_party = $zone->min_party;
        $this->zone_accepts_online = $zone->accepts_online;

        Flux::modal('zone-form')->show();
    }

    public function saveZone(): void
    {
        if (! $this->zoneId && $this->zones->count() >= Zone::MAX) {
            $this->addError('zone_name', 'Já tem o máximo de '.Zone::MAX.' zonas.');

            return;
        }

        $data = $this->validate([
            'zone_name' => ['required', 'string', 'max:60'],
            'zone_description' => ['nullable', 'string', 'max:200'],
            'zone_min_spend' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'zone_min_party' => ['nullable', 'integer', 'min:1', 'max:200'],
            'zone_accepts_online' => ['boolean'],
        ], [], [
            'zone_name' => 'nome', 'zone_description' => 'descrição',
            'zone_min_spend' => 'consumo mínimo', 'zone_min_party' => 'mínimo de pessoas',
        ]);

        $values = [
            'name' => $data['zone_name'],
            'description' => $data['zone_description'] ?: null,
            'min_spend' => $data['zone_min_spend'] === '' || $data['zone_min_spend'] === null ? null : $data['zone_min_spend'],
            'min_party' => $data['zone_min_party'] ?: null,
            'accepts_online' => $data['zone_accepts_online'],
        ];

        if ($this->zoneId) {
            $this->findZone($this->zoneId)->update($values);
        } else {
            $zone = $this->business->zones()->create($values + ['position' => (int) $this->zones->max('position') + 1]);
        }

        unset($this->zones);
        Flux::modal('zone-form')->close();
        $this->resetZoneForm();

        // Zona nova: o passo seguinte é pôr-lhe mesas.
        if (isset($zone)) {
            $this->createSpot($zone->id);
        }
    }

    public function toggleZone(int $id): void
    {
        $zone = $this->findZone($id);
        $zone->update(['accepts_online' => ! $zone->accepts_online]);
        unset($this->zones);
    }

    // ── Mesas ───────────────────────────────────────────────────────

    public function createSpot(?int $zoneId = null): void
    {
        $this->resetSpotForm();
        $this->spot_zone_id = $zoneId ?? $this->zones->first()?->id;
        Flux::modal('spot-form')->show();
    }

    public function editSpot(int $id): void
    {
        $spot = $this->findSpot($id);

        $this->resetSpotForm();
        $this->spotId = $spot->id;
        $this->spot_zone_id = $spot->zone_id;
        $this->spot_name = $spot->name;
        $this->spot_min_seats = $spot->min_seats;
        $this->spot_max_seats = $spot->max_seats;
        $this->spot_is_active = $spot->is_active;

        Flux::modal('spot-form')->show();
    }

    public function saveSpot(): void
    {
        $data = $this->validate([
            'spot_zone_id' => ['required', Rule::in($this->zones->pluck('id')->all())],
            'spot_name' => [$this->spotId || (int) $this->spot_count === 1 ? 'required' : 'nullable', 'string', 'max:40'],
            'spot_min_seats' => ['required', 'integer', 'min:1', 'max:200'],
            'spot_max_seats' => ['required', 'integer', 'min:1', 'max:200', 'gte:spot_min_seats'],
            'spot_count' => ['required', 'integer', 'min:1', 'max:50'],
            'spot_is_active' => ['boolean'],
        ], ['spot_max_seats.gte' => 'O máximo tem de ser igual ou maior que o mínimo.'], [
            'spot_zone_id' => 'zona', 'spot_name' => 'nome', 'spot_min_seats' => 'mínimo de pessoas',
            'spot_max_seats' => 'máximo de pessoas', 'spot_count' => 'quantas',
        ]);

        $values = [
            'zone_id' => $data['spot_zone_id'],
            'min_seats' => $data['spot_min_seats'],
            'max_seats' => $data['spot_max_seats'],
            'is_active' => $data['spot_is_active'],
        ];

        if ($this->spotId) {
            $this->findSpot($this->spotId)->update($values + ['name' => $data['spot_name']]);
        } else {
            $count = (int) $data['spot_count'];

            if ($this->business->spots()->count() + $count > Spot::MAX) {
                $this->addError('spot_count', 'O máximo é '.Spot::MAX.' '.$this->business->spotWord(plural: true).' por negócio.');

                return;
            }

            // Várias de uma vez: "Mesa 1", "Mesa 2"… a seguir às que já existem.
            $next = $this->business->spots()->count() + 1;
            $base = ucfirst($this->business->spotWord());
            $position = (int) $this->business->spots()->max('position');

            for ($i = 0; $i < $count; $i++) {
                $this->business->spots()->create($values + [
                    'name' => $count === 1 && filled($data['spot_name']) ? $data['spot_name'] : $base.' '.($next + $i),
                    'position' => $position + $i + 1,
                ]);
            }
        }

        unset($this->zones);
        Flux::modal('spot-form')->close();
        $this->resetSpotForm();
    }

    public function toggleSpot(int $id): void
    {
        $spot = $this->findSpot($id);
        $spot->update(['is_active' => ! $spot->is_active]);
        unset($this->zones);
    }

    // ── Apagar ──────────────────────────────────────────────────────

    public function confirmDelete(string $type, int $id): void
    {
        $type === 'zone' ? $this->findZone($id) : $this->findSpot($id);
        $this->deleting = [$type, $id];
        Flux::modal('spot-delete')->show();
    }

    public function delete(): void
    {
        [$type, $id] = $this->deleting ?? [null, null];
        $model = $type === 'zone' ? $this->findZone($id) : $this->findSpot($id);

        // Reservas por fazer ficam sem lugar: primeiro, mudá-las ou cancelá-las.
        $pending = $this->business->bookings()
            ->where('status', BookingStatus::Confirmed)
            ->where('starts_at', '>=', now())
            ->where($type === 'zone' ? 'zone_id' : 'spot_id', $model->id)
            ->exists();

        if ($pending) {
            Flux::modal('spot-delete')->close();
            Flux::toast(variant: 'danger', text: 'Tem reservas por fazer '.($type === 'zone' ? 'nesta zona' : 'neste lugar').'. Cancele-as ou mude-as primeiro.');

            return;
        }

        $model->delete();
        $this->deleting = null;
        unset($this->zones);
        Flux::modal('spot-delete')->close();
    }

    // ── Ajudas ──────────────────────────────────────────────────────

    private function findZone(int $id): Zone
    {
        return $this->business->zones()->findOrFail($id);
    }

    private function findSpot(int $id): Spot
    {
        return $this->business->spots()->findOrFail($id);
    }

    private function resetZoneForm(): void
    {
        $this->reset(['zoneId', 'zone_name', 'zone_description', 'zone_min_spend', 'zone_min_party', 'zone_accepts_online']);
        $this->resetValidation();
    }

    private function resetSpotForm(): void
    {
        $this->reset(['spotId', 'spot_zone_id', 'spot_name', 'spot_min_seats', 'spot_max_seats', 'spot_count', 'spot_is_active']);
        $this->resetValidation();
    }
}; ?>

@php($word = $this->business->spotWord())
@php($words = $this->business->spotWord(plural: true))
<div class="mx-auto w-full max-w-5xl">
    <x-page-header :title="ucfirst($words)" subtitle="As zonas e os lugares que os clientes podem reservar.">
        @if ($this->zones->isNotEmpty())
            <flux:button variant="primary" icon="plus" wire:click="createSpot">Nova {{ $word }}</flux:button>
        @endif
    </x-page-header>

    {{-- Ligar / desligar as reservas --}}
    <div class="card mb-6 flex items-start gap-4 p-5 animate-fade-up">
        <div class="min-w-0 flex-1">
            <flux:heading>Aceitar reservas online</flux:heading>
            <flux:text class="mt-1">
                @if ($accepts_reservations)
                    Os clientes reservam pela sua página. Desligue quando não quiser reservas: as zonas e as {{ $words }} ficam guardadas.
                @else
                    Desligado: a sua página mostra o menu, o horário e os botões WhatsApp e Ligar, sem reservas. As reservas já feitas continuam válidas.
                @endif
            </flux:text>
        </div>
        <flux:switch wire:model.live="accepts_reservations" aria-label="Aceitar reservas online" />
    </div>

    {{-- Zonas e lugares --}}
    @if ($this->zones->isEmpty())
        <div class="card flex flex-col items-center px-6 py-16 text-center animate-fade-up">
            <div class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                <flux:icon.squares-2x2 class="size-7" />
            </div>
            <flux:heading size="lg">Comece pelas zonas</flux:heading>
            <flux:text class="mt-1 max-w-md">Uma zona é um espaço do seu negócio: Sala principal, Esplanada, Sala VIP… Depois junta as {{ $words }} de cada uma.</flux:text>
            <flux:button variant="primary" icon="plus" class="mt-6" wire:click="createZone">Criar a primeira zona</flux:button>
        </div>
    @else
        <div class="space-y-4">
            @foreach ($this->zones as $zone)
                <section wire:key="zone-{{ $zone->id }}" class="card animate-fade-up">
                    <div class="flex items-start gap-3 border-b border-zinc-100 p-4 dark:border-zinc-800">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-bold">{{ $zone->name }}</h2>
                                @unless ($zone->accepts_online)
                                    <flux:badge size="sm" color="zinc">Só por telefone</flux:badge>
                                @endunless
                            </div>
                            @if ($zone->description)
                                <p class="text-sm text-zinc-500">{{ $zone->description }}</p>
                            @endif
                            @if ($rules = $zone->rulesLine())
                                <p class="mt-1 text-sm font-medium text-amber-700 dark:text-amber-400">{{ $rules }}</p>
                            @endif
                        </div>
                        <div class="flex shrink-0 items-center">
                            <flux:button size="sm" variant="ghost" :icon="$zone->accepts_online ? 'globe-alt' : 'phone'" wire:click="toggleZone({{ $zone->id }})" :aria-label="$zone->accepts_online ? 'Passar a só por telefone' : 'Aceitar reservas online nesta zona'" />
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editZone({{ $zone->id }})" aria-label="Editar zona" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmDelete('zone', {{ $zone->id }})" aria-label="Apagar zona" />
                        </div>
                    </div>

                    <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @forelse ($zone->spots as $spot)
                            <div wire:key="spot-{{ $spot->id }}" @class(['flex items-center gap-3 px-4 py-2.5', 'opacity-60' => ! $spot->is_active])>
                                <flux:icon.user-group variant="mini" class="shrink-0 text-zinc-400" />
                                <span class="min-w-0 flex-1 truncate font-medium">{{ $spot->name }}</span>
                                @unless ($spot->is_active)
                                    <flux:badge size="sm" color="zinc">Desligada</flux:badge>
                                @endunless
                                <span class="shrink-0 text-sm text-zinc-500">{{ $spot->seatsLabel() }}</span>
                                <div class="flex shrink-0 items-center">
                                    <flux:button size="sm" variant="ghost" :icon="$spot->is_active ? 'eye' : 'eye-slash'" wire:click="toggleSpot({{ $spot->id }})" :aria-label="$spot->is_active ? 'Desligar' : 'Ligar'" />
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editSpot({{ $spot->id }})" aria-label="Editar" />
                                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmDelete('spot', {{ $spot->id }})" aria-label="Apagar" />
                                </div>
                            </div>
                        @empty
                            <p class="px-4 py-3 text-sm text-zinc-500">Ainda sem {{ $words }}.</p>
                        @endforelse
                    </div>

                    <div class="border-t border-zinc-100 p-2 dark:border-zinc-800">
                        <flux:button size="sm" variant="ghost" icon="plus" wire:click="createSpot({{ $zone->id }})">Juntar {{ $word }}</flux:button>
                    </div>
                </section>
            @endforeach

            <flux:button variant="filled" icon="plus" wire:click="createZone">Nova zona</flux:button>
        </div>
    @endif

    {{-- Regras das reservas --}}
    <form wire:submit="saveRules" class="card mt-8 space-y-5 p-5 animate-fade-up">
        <div>
            <flux:heading>Regras das reservas</flux:heading>
            <flux:text class="mt-1">Atrasos e faltas seguem as regras de Negócio (tolerância e bloqueio).</flux:text>
        </div>
        <div class="grid gap-4 sm:grid-cols-3">
            <flux:select wire:model="reservation_minutes" label="Cada reserva ocupa">
                @foreach ([60 => '1 hora', 90 => '1 h 30', 120 => '2 horas', 150 => '2 h 30', 180 => '3 horas', 240 => '4 horas'] as $m => $l)
                    <flux:select.option :value="$m">{{ $l }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="reservation_step_minutes" label="Horas que se podem escolher">
                <flux:select.option value="15">De 15 em 15 min</flux:select.option>
                <flux:select.option value="30">Às horas e às meias</flux:select.option>
                <flux:select.option value="60">Só às horas certas</flux:select.option>
            </flux:select>
            <flux:input wire:model="max_party_online" type="number" min="1" max="200" label="Grupo máximo online" description:trailing="Grupos maiores falam consigo." />
        </div>
        <div class="flex items-center gap-3">
            <flux:button type="submit" variant="primary">Guardar</flux:button>
            @if ($savedRules)
                <span class="text-sm text-emerald-600">Guardado.</span>
            @endif
        </div>
    </form>

    {{-- Zona --}}
    <flux:modal name="zone-form" class="w-full max-w-lg">
        <form wire:submit="saveZone" class="space-y-6">
            <flux:heading size="lg">{{ $zoneId ? 'Editar zona' : 'Nova zona' }}</flux:heading>

            <flux:input wire:model="zone_name" label="Nome" placeholder="Ex.: Sala principal, Esplanada, Sala VIP" required />
            <flux:textarea wire:model="zone_description" label="Descrição" rows="2" placeholder="Opcional. Ex.: Sala reservada, com ar condicionado." />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="zone_min_spend" type="number" min="0" step="500" label="Consumo mínimo por {{ $word }} (Kz)" placeholder="Opcional" />
                <flux:input wire:model="zone_min_party" type="number" min="1" label="Mínimo de pessoas" placeholder="Opcional" />
            </div>
            <flux:switch wire:model="zone_accepts_online" label="Aceitar reservas online nesta zona" description="Desligado: a zona só se reserva por telefone ou WhatsApp." align="left" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Mesa / lugar --}}
    <flux:modal name="spot-form" class="w-full max-w-lg">
        <form wire:submit="saveSpot" class="space-y-6">
            <flux:heading size="lg">{{ $spotId ? 'Editar '.$word : 'Nova '.$word }}</flux:heading>

            <flux:select wire:model="spot_zone_id" label="Zona">
                @foreach ($this->zones as $zone)
                    <flux:select.option :value="$zone->id">{{ $zone->name }}</flux:select.option>
                @endforeach
            </flux:select>

            @unless ($spotId)
                <flux:input wire:model.live="spot_count" type="number" min="1" max="50" label="Quantas" description:trailing="Ex.: 6 cria «{{ ucfirst($word) }} 1» a «{{ ucfirst($word) }} 6», todas iguais." />
            @endunless

            @if ($spotId || (int) $spot_count === 1)
                <flux:input wire:model="spot_name" label="Nome" :placeholder="'Ex.: '.ucfirst($word).' 1, '.ucfirst($word).' da janela'" required />
            @endif

            <div class="grid grid-cols-2 gap-4">
                <flux:input wire:model="spot_min_seats" type="number" min="1" label="Mínimo de pessoas" />
                <flux:input wire:model="spot_max_seats" type="number" min="1" label="Máximo de pessoas" />
            </div>
            <flux:text class="-mt-3 text-sm">O sistema dá a cada grupo a {{ $word }} mais pequena onde cabe (um casal não fica com a {{ $word }} de 8).</flux:text>

            <flux:switch wire:model="spot_is_active" label="Ligada (pode ser reservada)" align="left" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Apagar --}}
    <flux:modal name="spot-delete" class="w-full max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ ($deleting[0] ?? null) === 'zone' ? 'Apagar a zona e as suas '.$words.'?' : 'Apagar '.$word.'?' }}</flux:heading>
                <flux:text class="mt-2">Se é só por uns dias, desligue com o olho em vez de apagar.</flux:text>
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
