<?php

use App\Enums\BookingStatus;
use App\Models\StaffMember;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Equipa')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';
    public string $color = 'teal';

    /** @var array<int> */
    public array $serviceIds = [];

    public bool $usesBusinessHours = true;

    /** Horário próprio: [dia => ['on' => bool, 'from' => 'HH:MM', 'to' => 'HH:MM']] */
    public array $hours = [];

    // Folgas
    public ?int $daysOffFor = null;
    public string $offFrom = '';
    public string $offTo = '';
    public string $offReason = '';

    public ?int $deletingId = null;

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function staff()
    {
        $today = CarbonImmutable::today();

        return $this->business->staffMembers()
            ->with('services:id,name')
            ->withCount([
                'bookings as today_count' => fn ($q) => $q->occupying()->whereBetween('starts_at', [$today, $today->endOfDay()]),
                'bookings as upcoming_count' => fn ($q) => $q->where('status', BookingStatus::Confirmed)->where('starts_at', '>=', now()),
                'complaints',
                'complaints as open_complaints_count' => fn ($q) => $q->open(),
            ])
            ->orderByDesc('is_active')
            ->ordered()
            ->get();
    }

    #[Computed]
    public function services()
    {
        return $this->business->services()->orderBy('name')->get(['id', 'name', 'is_active']);
    }

    /** Dias em que o negócio abre, com o horário (para sugerir e limitar o horário próprio). */
    #[Computed]
    public function businessDays(): array
    {
        return $this->business->workingHours()->orderBy('weekday')->orderBy('opens_at')->get()
            ->groupBy('weekday')
            ->map(fn ($periods) => [
                'from' => substr($periods->min('opens_at'), 0, 5),
                'to' => substr($periods->max('closes_at'), 0, 5),
                'label' => $periods->map(fn ($p) => substr($p->opens_at, 0, 5).'–'.substr($p->closes_at, 0, 5))->join(', '),
            ])
            ->sortKeysUsing(fn ($a, $b) => (($a + 6) % 7) <=> (($b + 6) % 7)) // segunda primeiro
            ->all();
    }

    #[Computed]
    public function daysOffMember(): ?StaffMember
    {
        return $this->daysOffFor ? $this->findMember($this->daysOffFor) : null;
    }

    #[Computed]
    public function daysOff()
    {
        return $this->daysOffMember?->blockedPeriods()->where('ends_at', '>=', now())->orderBy('starts_at')->get() ?? collect();
    }

    // ── Criar / editar ──────────────────────────────────────────────

    public function create(): void
    {
        $this->resetForm();
        $used = $this->staff->pluck('color')->all();
        $this->color = collect(array_keys(StaffMember::COLORS))->first(fn ($c) => ! in_array($c, $used, true)) ?? 'teal';
        $this->serviceIds = $this->services->where('is_active', true)->pluck('id')->all();
        Flux::modal('staff-form')->show();
    }

    public function edit(int $id): void
    {
        $member = $this->findMember($id);
        $this->resetForm();

        $this->editingId = $member->id;
        $this->name = $member->name;
        $this->color = $member->color;
        $this->serviceIds = $member->services()->pluck('services.id')->all();
        $this->usesBusinessHours = $member->uses_business_hours;

        foreach ($member->workingHours as $row) {
            $this->hours[$row->weekday] = ['on' => true, 'from' => substr($row->starts_at, 0, 5), 'to' => substr($row->ends_at, 0, 5)];
        }

        Flux::modal('staff-form')->show();
    }

    public function updatedUsesBusinessHours(bool $value): void
    {
        // Ao passar a horário próprio, começa com os dias e horas do negócio.
        if (! $value && $this->hours === []) {
            $this->fillHoursFromBusiness();
        }
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:80', new \App\Rules\CleanContent],
            'color' => ['required', 'in:'.implode(',', array_keys(StaffMember::COLORS))],
            'serviceIds' => ['array'],
            'serviceIds.*' => ['integer'],
        ], [], ['name' => 'nome']);

        $serviceIds = $this->business->services()->whereIn('id', $this->serviceIds)->pluck('id')->all();
        $ownHours = $this->usesBusinessHours ? [] : $this->validatedHours();

        if ($ownHours === null) {
            return;
        }

        DB::transaction(function () use ($serviceIds, $ownHours) {
            $member = $this->editingId
                ? tap($this->findMember($this->editingId))->update(['name' => $this->name, 'color' => $this->color, 'uses_business_hours' => $this->usesBusinessHours])
                : $this->business->staffMembers()->create([
                    'name' => $this->name,
                    'color' => $this->color,
                    'uses_business_hours' => $this->usesBusinessHours,
                    'sort_order' => (int) $this->business->staffMembers()->max('sort_order') + 1,
                ]);

            $member->services()->sync($serviceIds);
            $member->workingHours()->delete();
            $member->workingHours()->createMany($ownHours);
        });

        unset($this->staff);
        Flux::modal('staff-form')->close();
        Flux::toast(variant: 'success', text: $this->editingId ? 'Profissional atualizado.' : 'Profissional adicionado à equipa.');
        $this->resetForm();
    }

    // ── Ativar / desativar / apagar ─────────────────────────────────

    public function toggle(int $id): void
    {
        $member = $this->findMember($id);

        if ($member->is_active) {
            if ($error = $this->cannotRemoveReason($member)) {
                Flux::toast(variant: 'danger', text: $error);
                unset($this->staff);

                return;
            }
        }

        $member->update(['is_active' => ! $member->is_active]);
        unset($this->staff);
    }

    public function confirmDelete(int $id): void
    {
        $member = $this->findMember($id);

        if ($member->bookings()->exists()) {
            Flux::toast(variant: 'warning', text: 'Este profissional tem marcações no histórico. Desative-o em vez de apagar.');

            return;
        }

        if ($error = $this->cannotRemoveReason($member)) {
            Flux::toast(variant: 'danger', text: $error);

            return;
        }

        $this->deletingId = $member->id;
        Flux::modal('staff-delete')->show();
    }

    public function delete(): void
    {
        $member = $this->deletingId ? $this->findMember($this->deletingId) : null;

        if ($member && ! $member->bookings()->exists() && ! $this->cannotRemoveReason($member)) {
            $member->delete();
        }

        $this->deletingId = null;
        unset($this->staff);
        Flux::modal('staff-delete')->close();
    }

    // ── Folgas ──────────────────────────────────────────────────────

    public function openDaysOff(int $id): void
    {
        $this->daysOffFor = $this->findMember($id)->id;
        $this->reset(['offFrom', 'offTo', 'offReason']);
        $this->offFrom = $this->offTo = today()->toDateString();
        $this->resetValidation();
        unset($this->daysOffMember, $this->daysOff);
        Flux::modal('staff-days-off')->show();
    }

    public function addDayOff(): void
    {
        $this->validate([
            'offFrom' => ['required', 'date', 'after_or_equal:today'],
            'offTo' => ['required', 'date', 'after_or_equal:offFrom'],
            'offReason' => ['nullable', 'string', 'max:120'],
        ], [
            'offFrom.after_or_equal' => 'A folga não pode começar no passado.',
            'offTo.after_or_equal' => 'O fim tem de ser depois do início.',
        ], ['offFrom' => 'início', 'offTo' => 'fim', 'offReason' => 'motivo']);

        $member = $this->daysOffMember;
        $from = CarbonImmutable::parse($this->offFrom)->startOfDay();
        $to = CarbonImmutable::parse($this->offTo)->endOfDay();

        $clashes = $member->bookings()->where('status', BookingStatus::Confirmed)
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)->count();

        $this->business->blockedPeriods()->create([
            'staff_member_id' => $member->id,
            'starts_at' => $from,
            'ends_at' => $to,
            'reason' => $this->offReason ?: null,
        ]);

        $this->reset(['offReason']);
        unset($this->daysOff);

        Flux::toast(
            variant: $clashes ? 'warning' : 'success',
            text: $clashes
                ? "Folga registada. Atenção: {$member->firstName()} tem {$clashes} marcação(ões) nesses dias. Troque-as de profissional na agenda."
                : 'Folga registada.',
        );
    }

    public function removeDayOff(int $id): void
    {
        $this->daysOffMember?->blockedPeriods()->findOrFail($id)->delete();
        unset($this->daysOff);
    }

    // ── Auxiliares ──────────────────────────────────────────────────

    /** Motivo para não poder desativar/apagar, ou null se pode. */
    private function cannotRemoveReason(StaffMember $member): ?string
    {
        if ($member->is_active && $this->business->staffMembers()->active()->count() <= 1) {
            return 'Tem de haver pelo menos um profissional ativo para receber marcações.';
        }

        if ($count = $member->futureBookingsCount()) {
            return "{$member->firstName()} tem {$count} marcação(ões) futura(s). Troque-as de profissional ou cancele-as primeiro.";
        }

        return null;
    }

    /** Valida o horário próprio; devolve as linhas a gravar ou null se houver erros. */
    private function validatedHours(): ?array
    {
        $rows = [];

        foreach ($this->hours as $day => $h) {
            if (! ($h['on'] ?? false) || ! array_key_exists((int) $day, $this->businessDays)) {
                continue;
            }

            if (! preg_match('/^\d{2}:\d{2}$/', $h['from'] ?? '') || ! preg_match('/^\d{2}:\d{2}$/', $h['to'] ?? '') || $h['from'] >= $h['to']) {
                $this->addError("hours.$day", 'A hora de saída tem de ser depois da entrada.');

                continue;
            }

            $rows[] = ['weekday' => (int) $day, 'starts_at' => $h['from'], 'ends_at' => $h['to']];
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return null;
        }

        if ($rows === []) {
            $this->addError('hours', 'Escolha pelo menos um dia de trabalho.');

            return null;
        }

        return $rows;
    }

    private function fillHoursFromBusiness(): void
    {
        $this->hours = collect($this->businessDays)
            ->map(fn ($d) => ['on' => true, 'from' => $d['from'], 'to' => $d['to']])
            ->all();
    }

    /** Só encontra profissionais do próprio negócio. */
    private function findMember(int $id): StaffMember
    {
        return $this->business->staffMembers()->findOrFail($id);
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'color', 'serviceIds', 'usesBusinessHours', 'hours']);
        $this->resetValidation();
    }
}; ?>

<div class="mx-auto w-full max-w-5xl">
    <x-page-header title="Equipa" subtitle="Quem atende, que serviços faz e quando trabalha. Cada profissional tem a sua agenda.">
        <flux:button variant="primary" icon="plus" wire:click="create">Novo profissional</flux:button>
    </x-page-header>

    @if ($this->staff->where('is_active', true)->count() === 1)
        <flux:callout icon="light-bulb" color="sky" class="mb-6 animate-fade-in">
            <flux:callout.text>
                Com mais profissionais, o negócio atende vários clientes à mesma hora. O cliente pode escolher com quem quer ser atendido,
                ou deixar o sistema escolher quem está livre.
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="stagger grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($this->staff as $member)
            <div wire:key="staff-{{ $member->id }}" @class(['card card-interactive flex flex-col p-5', 'opacity-60' => ! $member->is_active])>
                <div class="mb-4 flex items-start gap-3">
                    <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl text-base font-bold text-white {{ $member->colorClasses() }}">{{ $member->initials() }}</span>
                    <div class="min-w-0 flex-1">
                        <flux:heading size="lg" class="!font-bold leading-snug truncate">{{ $member->name }}</flux:heading>
                        <div class="text-sm text-zinc-500">
                            {{ $member->uses_business_hours ? 'Horário do negócio' : 'Horário próprio' }}
                        </div>
                    </div>
                    @unless ($member->is_active)
                        <flux:badge size="sm" color="zinc">Inativo</flux:badge>
                    @endunless
                </div>

                <div class="mb-4 flex flex-wrap gap-1.5">
                    @forelse ($member->services as $service)
                        <span class="rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $service->name }}</span>
                    @empty
                        <span class="text-sm text-amber-600 dark:text-amber-400">Sem serviços: não recebe marcações online.</span>
                    @endforelse
                </div>

                <div class="mt-auto grid grid-cols-2 gap-2 text-center text-sm">
                    <div class="rounded-xl bg-zinc-50 py-2 dark:bg-zinc-800/50">
                        <div class="text-lg font-bold tabular-nums">{{ $member->today_count }}</div>
                        <div class="text-xs text-zinc-500">hoje</div>
                    </div>
                    <div class="rounded-xl bg-zinc-50 py-2 dark:bg-zinc-800/50">
                        <div class="text-lg font-bold tabular-nums">{{ $member->upcoming_count }}</div>
                        <div class="text-xs text-zinc-500">por atender</div>
                    </div>
                </div>

                @if ($member->complaints_count)
                    <a href="{{ route('complaints.index', ['filter' => 'all', 'prof' => $member->id]) }}" wire:navigate
                       class="mt-2 flex items-center justify-center gap-1.5 rounded-xl py-1.5 text-xs font-medium text-amber-700 hover:bg-amber-50 dark:text-amber-300 dark:hover:bg-amber-950/40">
                        <flux:icon.chat-bubble-left-ellipsis variant="micro" />
                        {{ $member->complaints_count }} {{ $member->complaints_count === 1 ? 'reclamação' : 'reclamações' }}{{ $member->open_complaints_count ? ' · '.$member->open_complaints_count.' por resolver' : '' }}
                    </a>
                @endif

                <div class="mt-4 flex items-center gap-2 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                    <flux:switch wire:click="toggle({{ $member->id }})" :checked="$member->is_active" aria-label="Ativo" />
                    <span class="text-sm text-zinc-500">{{ $member->is_active ? 'Ativo' : 'Inativo' }}</span>
                    <flux:spacer />
                    <flux:button size="sm" variant="ghost" icon="calendar-days" wire:click="openDaysOff({{ $member->id }})" aria-label="Folgas" />
                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $member->id }})" aria-label="Editar" />
                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmDelete({{ $member->id }})" aria-label="Apagar" />
                </div>
            </div>
        @endforeach
    </div>

    {{-- Formulário --}}
    <flux:modal name="staff-form" class="w-full max-w-xl">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Editar profissional' : 'Novo profissional' }}</flux:heading>

            <flux:input wire:model="name" label="Nome" placeholder="Ex.: Bruno Lopes" required />

            <div>
                <flux:label>Cor na agenda</flux:label>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach (StaffMember::COLORS as $key => $c)
                        <button type="button" wire:click="$set('color', '{{ $key }}')" aria-label="{{ $c['label'] }}" aria-pressed="{{ $color === $key ? 'true' : 'false' }}"
                            @class(['size-8 rounded-full transition', $c['dot'], 'ring-2 ring-offset-2 ring-zinc-900 dark:ring-white dark:ring-offset-zinc-900 scale-110' => $color === $key])></button>
                    @endforeach
                </div>
            </div>

            <div>
                <flux:label>Serviços que faz</flux:label>
                @if ($this->services->isEmpty())
                    <flux:text class="mt-2">Ainda não criou serviços.</flux:text>
                @else
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        @foreach ($this->services as $service)
                            <flux:checkbox wire:model="serviceIds" :value="$service->id" :label="$service->name.($service->is_active ? '' : ' (inativo)')" />
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="space-y-3">
                <flux:switch wire:model.live="usesBusinessHours" label="Trabalha no horário do negócio" align="left" />

                @unless ($usesBusinessHours)
                    <div class="space-y-2 rounded-xl border border-zinc-200 p-3 animate-fade-in dark:border-zinc-700">
                        <flux:text class="text-xs">As pausas e o horário do negócio continuam a valer: só conta o tempo dentro dos dois.</flux:text>
                        @forelse ($this->businessDays as $day => $info)
                            <div wire:key="hours-{{ $day }}" class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <div class="w-28">
                                    <flux:checkbox wire:model.live="hours.{{ $day }}.on" :label="WorkingHour::WEEKDAYS[$day]" />
                                </div>
                                @if ($hours[$day]['on'] ?? false)
                                    <input type="time" wire:model="hours.{{ $day }}.from" class="rounded-lg border border-zinc-200 bg-white px-2 py-1 text-sm tabular-nums dark:border-zinc-700 dark:bg-zinc-900" aria-label="Entrada" />
                                    <span class="text-zinc-400">–</span>
                                    <input type="time" wire:model="hours.{{ $day }}.to" class="rounded-lg border border-zinc-200 bg-white px-2 py-1 text-sm tabular-nums dark:border-zinc-700 dark:bg-zinc-900" aria-label="Saída" />
                                @else
                                    <span class="text-sm text-zinc-400">Folga</span>
                                @endif
                                <span class="w-full text-xs text-zinc-400 sm:ml-auto sm:w-auto">Negócio: {{ $info['label'] }}</span>
                                <flux:error name="hours.{{ $day }}" class="w-full" />
                            </div>
                        @empty
                            <flux:text>Defina primeiro o horário do negócio.</flux:text>
                        @endforelse
                        <flux:error name="hours" />
                    </div>
                @endunless
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Folgas --}}
    <flux:modal name="staff-days-off" class="w-full max-w-lg">
        @if ($this->daysOffMember)
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">Folgas de {{ $this->daysOffMember->firstName() }}</flux:heading>
                    <flux:text class="mt-1">Nestes dias, {{ $this->daysOffMember->firstName() }} não recebe marcações. Os outros profissionais continuam a atender.</flux:text>
                </div>

                <form wire:submit="addDayOff" class="space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <flux:input wire:model="offFrom" type="date" label="De" required />
                        <flux:input wire:model="offTo" type="date" label="Até" required />
                    </div>
                    <flux:input wire:model="offReason" label="Motivo" placeholder="Ex.: Férias, consulta… (opcional)" />
                    <div class="flex justify-end">
                        <flux:button type="submit" variant="primary" icon="plus">Adicionar folga</flux:button>
                    </div>
                </form>

                <div class="space-y-2">
                    @forelse ($this->daysOff as $off)
                        <div wire:key="off-{{ $off->id }}" class="flex items-center gap-3 rounded-xl bg-zinc-50 px-3 py-2 text-sm dark:bg-zinc-800/50">
                            <flux:icon.calendar-days variant="mini" class="text-zinc-400" />
                            <div class="min-w-0 flex-1">
                                <div class="font-medium">
                                    {{ $off->starts_at->translatedFormat('j M') }}@if (! $off->starts_at->isSameDay($off->ends_at)) – {{ $off->ends_at->translatedFormat('j M') }}@endif
                                </div>
                                @if ($off->reason) <div class="truncate text-zinc-500">{{ $off->reason }}</div> @endif
                            </div>
                            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeDayOff({{ $off->id }})" aria-label="Remover folga" />
                        </div>
                    @empty
                        <flux:text class="text-center">Sem folgas marcadas.</flux:text>
                    @endforelse
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- Confirmação de apagar --}}
    <flux:modal name="staff-delete" class="w-full max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Apagar profissional?</flux:heading>
                <flux:text class="mt-2">Este profissional ainda não tem marcações, por isso pode ser apagado sem perder histórico.</flux:text>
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
