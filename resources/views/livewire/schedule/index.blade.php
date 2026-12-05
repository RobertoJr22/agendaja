<?php

use App\Models\Booking;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Horários')] class extends Component {
    /** Ordem de apresentação: segunda a domingo. */
    public const ORDER = [1, 2, 3, 4, 5, 6, 0];

    /** @var array<int, array{open: bool, intervals: array<int, array{opens_at: string, closes_at: string}>}> */
    public array $days = [];

    public bool $saved = false;

    // Formulário de folga
    public string $block_from = '';
    public string $block_to = '';
    public bool $block_all_day = true;
    public string $block_start = '08:00';
    public string $block_end = '12:00';
    public string $block_reason = '';

    public ?string $blockWarning = null;

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function blockedPeriods()
    {
        // Só os dias em que o negócio todo fecha; as folgas de cada profissional ficam no ecrã Equipa.
        return $this->business->blockedPeriods()
            ->whereNull('staff_member_id')
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->get();
    }

    public function mount(): void
    {
        $hours = $this->business->workingHours()->orderBy('opens_at')->get()->groupBy('weekday');

        foreach (self::ORDER as $day) {
            $intervals = ($hours[$day] ?? collect())->map(fn (WorkingHour $h) => [
                'opens_at' => substr($h->opens_at, 0, 5),
                'closes_at' => substr($h->closes_at, 0, 5),
            ])->values()->all();

            $this->days[$day] = ['open' => count($intervals) > 0, 'intervals' => $intervals];
        }

        $this->block_from = $this->block_to = now()->addDay()->toDateString();
    }

    public function toggleDay(int $day): void
    {
        $this->days[$day]['open'] = ! $this->days[$day]['open'];

        if ($this->days[$day]['open'] && empty($this->days[$day]['intervals'])) {
            $this->days[$day]['intervals'] = [['opens_at' => '08:00', 'closes_at' => '17:00']];
        }

        $this->saved = false;
    }

    public function addInterval(int $day): void
    {
        $last = end($this->days[$day]['intervals']) ?: ['closes_at' => '08:00'];
        $start = CarbonImmutable::createFromFormat('H:i', $last['closes_at'])->addHour();
        $end = $start->addHours(2);

        $this->days[$day]['intervals'][] = [
            'opens_at' => $start->format('H:i'),
            'closes_at' => $end->isSameDay($start) ? $end->format('H:i') : '23:45',
        ];
        $this->saved = false;
    }

    public function removeInterval(int $day, int $index): void
    {
        unset($this->days[$day]['intervals'][$index]);
        $this->days[$day]['intervals'] = array_values($this->days[$day]['intervals']);

        if (empty($this->days[$day]['intervals'])) {
            $this->days[$day]['open'] = false;
        }
        $this->saved = false;
    }

    /** Copia o horário de segunda para terça a sexta. */
    public function copyMondayToWeekdays(): void
    {
        foreach ([2, 3, 4, 5] as $day) {
            $this->days[$day] = $this->days[1];
        }
        $this->saved = false;
    }

    public function updatedDays(): void
    {
        $this->saved = false;
    }

    public function saveHours(): void
    {
        $this->resetValidation();
        $errors = [];

        foreach ($this->days as $day => $config) {
            if (! $config['open']) {
                continue;
            }

            $intervals = collect($config['intervals'])->sortBy('opens_at')->values();

            foreach ($intervals as $i => $interval) {
                $valid = preg_match('/^\d{2}:\d{2}$/', $interval['opens_at'] ?? '') && preg_match('/^\d{2}:\d{2}$/', $interval['closes_at'] ?? '');

                if (! $valid || $interval['closes_at'] <= $interval['opens_at']) {
                    $errors["days.$day"] = 'A hora de fecho tem de ser depois da hora de abertura.';
                    break;
                }

                if ($i > 0 && $interval['opens_at'] < $intervals[$i - 1]['closes_at']) {
                    $errors["days.$day"] = 'Os períodos não se podem sobrepor.';
                    break;
                }
            }
        }

        if ($errors) {
            foreach ($errors as $key => $message) {
                $this->addError($key, $message);
            }

            return;
        }

        DB::transaction(function () {
            $this->business->workingHours()->delete();

            foreach ($this->days as $day => $config) {
                if (! $config['open']) {
                    continue;
                }
                foreach ($config['intervals'] as $interval) {
                    $this->business->workingHours()->create(['weekday' => $day] + $interval);
                }
            }
        });

        $this->saved = true;
    }

    public function addBlock(): void
    {
        $this->validate([
            'block_from' => ['required', 'date', 'after_or_equal:today'],
            'block_to' => ['required', 'date', 'after_or_equal:block_from'],
            'block_start' => ['required_if:block_all_day,false', 'date_format:H:i'],
            'block_end' => ['required_if:block_all_day,false', 'date_format:H:i'],
            'block_reason' => ['nullable', 'string', 'max:120'],
        ], [], [
            'block_from' => 'data de início',
            'block_to' => 'data de fim',
            'block_start' => 'hora de início',
            'block_end' => 'hora de fim',
            'block_reason' => 'motivo',
        ]);

        if ($this->block_all_day) {
            $start = CarbonImmutable::parse($this->block_from)->startOfDay();
            $end = CarbonImmutable::parse($this->block_to)->endOfDay();
        } else {
            $start = CarbonImmutable::parse("{$this->block_from} {$this->block_start}");
            $end = CarbonImmutable::parse("{$this->block_to} {$this->block_end}");

            if ($end <= $start) {
                $this->addError('block_end', 'O fim tem de ser depois do início.');

                return;
            }
        }

        $this->business->blockedPeriods()->create([
            'starts_at' => $start,
            'ends_at' => $end,
            'reason' => $this->block_reason ?: null,
        ]);

        // Avisa se já há marcações nesse período (regra 4: o dono deve remarcá-las).
        $affected = $this->business->bookings()
            ->occupying()
            ->where('occupied_from', '<', $end)
            ->where('occupied_until', '>', $start)
            ->count();

        $this->blockWarning = $affected
            ? "Atenção: há {$affected} marcação(ões) neste período. Contacte os clientes para remarcar."
            : null;

        $this->reset(['block_reason']);
        unset($this->blockedPeriods);
        Flux::modal('block-form')->close();
    }

    public function removeBlock(int $id): void
    {
        $this->business->blockedPeriods()->whereNull('staff_member_id')->findOrFail($id)->delete();
        unset($this->blockedPeriods);
    }
}; ?>

<div class="mx-auto w-full max-w-5xl">
    <x-page-header title="Horários" subtitle="Quando atende. Use dois períodos no mesmo dia para criar uma pausa (ex.: almoço)." />

    <div class="grid gap-6 xl:grid-cols-5">
        {{-- Horário semanal --}}
        <section class="card p-5 sm:p-6 xl:col-span-3 animate-fade-up">
            <div class="mb-5 flex items-center justify-between gap-3">
                <flux:heading size="lg" class="!font-bold">Horário semanal</flux:heading>
                <flux:button size="sm" variant="ghost" icon="document-duplicate" wire:click="copyMondayToWeekdays">
                    <span class="hidden sm:inline">Copiar segunda para dias úteis</span>
                    <span class="sm:hidden">Copiar seg.</span>
                </flux:button>
            </div>

            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ([1, 2, 3, 4, 5, 6, 0] as $day)
                    @php($config = $days[$day])
                    <div wire:key="day-{{ $day }}" class="py-4 first:pt-0 last:pb-0">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
                            <div class="flex w-32 shrink-0 items-center gap-3 sm:pt-2">
                                <flux:switch wire:click="toggleDay({{ $day }})" :checked="$config['open']" aria-label="Aberto" />
                                <span @class(['font-semibold', 'text-zinc-400' => ! $config['open']])>{{ App\Models\WorkingHour::WEEKDAYS[$day] }}</span>
                            </div>

                            <div class="min-w-0 flex-1 space-y-2">
                                @if ($config['open'])
                                    @foreach ($config['intervals'] as $i => $interval)
                                        <div wire:key="day-{{ $day }}-{{ $i }}" class="flex items-center gap-2 animate-fade-in">
                                            <div class="min-w-0 flex-1 sm:max-w-36"><flux:input type="time" step="900" size="sm" wire:model.live="days.{{ $day }}.intervals.{{ $i }}.opens_at" aria-label="Abre" /></div>
                                            <span class="text-zinc-400">–</span>
                                            <div class="min-w-0 flex-1 sm:max-w-36"><flux:input type="time" step="900" size="sm" wire:model.live="days.{{ $day }}.intervals.{{ $i }}.closes_at" aria-label="Fecha" /></div>
                                            <flux:button size="sm" variant="subtle" icon="x-mark" wire:click="removeInterval({{ $day }}, {{ $i }})" aria-label="Remover período" />
                                        </div>
                                    @endforeach
                                    <flux:button size="xs" variant="ghost" icon="plus" wire:click="addInterval({{ $day }})">Período</flux:button>
                                @else
                                    <span class="inline-block text-sm text-zinc-400 sm:pt-2">Fechado</span>
                                @endif
                                <flux:error name="days.{{ $day }}" />
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-6 flex items-center justify-end gap-3 border-t border-zinc-100 pt-5 dark:border-zinc-800">
                @if ($saved)
                    <span class="inline-flex items-center gap-1 text-sm font-medium text-brand-700 dark:text-brand-300 animate-fade-in">
                        <flux:icon.check-circle variant="mini" class="animate-pop" /> Guardado
                    </span>
                @endif
                <flux:button variant="primary" wire:click="saveHours">Guardar horário</flux:button>
            </div>
        </section>

        {{-- Folgas --}}
        <section class="card self-start p-5 sm:p-6 xl:col-span-2 animate-fade-up [animation-delay:80ms]">
            <div class="mb-5 flex items-center justify-between gap-3">
                <div>
                    <flux:heading size="lg" class="!font-bold">Folgas e feriados</flux:heading>
                    <flux:text class="text-sm">Dias ou horas sem atendimento.</flux:text>
                </div>
                <flux:modal.trigger name="block-form">
                    <flux:button size="sm" icon="plus">Adicionar</flux:button>
                </flux:modal.trigger>
            </div>

            @if ($blockWarning)
                <flux:callout icon="exclamation-triangle" color="amber" class="mb-4 animate-fade-in" :text="$blockWarning" />
            @endif

            @forelse ($this->blockedPeriods as $block)
                <div wire:key="block-{{ $block->id }}" class="mb-2 flex items-center gap-3 rounded-xl bg-zinc-50 p-3 dark:bg-zinc-800/60 animate-fade-in">
                    <div class="flex size-10 shrink-0 flex-col items-center justify-center rounded-lg bg-white text-center shadow-sm dark:bg-zinc-900">
                        <span class="text-[10px] font-semibold uppercase leading-none text-highlight-600">{{ $block->starts_at->translatedFormat('M') }}</span>
                        <span class="text-sm font-bold leading-none">{{ $block->starts_at->format('d') }}</span>
                    </div>
                    <div class="min-w-0 flex-1 text-sm">
                        <div class="truncate font-medium">{{ $block->reason ?: 'Sem atendimento' }}</div>
                        <div class="text-zinc-500">
                            @if ($block->starts_at->isStartOfDay() && $block->ends_at->format('H:i') === '23:59')
                                {{ $block->starts_at->isSameDay($block->ends_at) ? 'Dia inteiro' : 'Até '.$block->ends_at->format('d/m') }}
                            @else
                                {{ $block->starts_at->format('d/m H:i') }} – {{ $block->ends_at->format($block->starts_at->isSameDay($block->ends_at) ? 'H:i' : 'd/m H:i') }}
                            @endif
                        </div>
                    </div>
                    <flux:button size="sm" variant="subtle" icon="trash" wire:click="removeBlock({{ $block->id }})" wire:confirm="Remover esta folga?" aria-label="Remover" />
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-zinc-200 px-4 py-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
                    Sem folgas marcadas.
                </div>
            @endforelse
        </section>
    </div>

    <flux:modal name="block-form" class="w-full max-w-md">
        <form wire:submit="addBlock" class="space-y-5">
            <flux:heading size="lg">Nova folga</flux:heading>

            <div class="grid grid-cols-2 gap-4">
                <flux:input type="date" wire:model="block_from" label="De" required />
                <flux:input type="date" wire:model="block_to" label="Até" required />
            </div>

            <flux:switch wire:model.live="block_all_day" label="Dia inteiro" align="left" />

            @unless ($block_all_day)
                <div class="grid grid-cols-2 gap-4 animate-fade-in">
                    <flux:input type="time" step="900" wire:model="block_start" label="Das" />
                    <flux:input type="time" step="900" wire:model="block_end" label="Às" />
                </div>
            @endunless

            <flux:input wire:model="block_reason" label="Motivo" placeholder="Ex.: Feriado, formação… (opcional)" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Adicionar folga</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
