<?php

use App\Actions\CreateBooking;
use App\Models\Business;
use App\Services\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.public')] class extends Component {
    public Business $business;

    public int $step = 1;

    /** @var array<int> */
    public array $selected = [];

    /** Profissional escolhido; null = "Qualquer disponível". */
    public ?int $staffId = null;

    public ?string $date = null;
    public ?string $time = null;

    public string $name = '';
    public string $phone = '';
    public string $email = '';
    public string $notes = '';
    public bool $accept = false;

    public function mount(Business $business): void
    {
        $this->business = $business;
    }

    public function rendering($view): void
    {
        $view->title($this->business->name.' · Marcar');
    }

    // ── Dados calculados ────────────────────────────────────────────

    #[Computed]
    public function services()
    {
        return $this->business->services()->active()->orderBy('name')->get();
    }

    #[Computed]
    public function chosen()
    {
        return $this->services->whereIn('id', $this->selected)->values();
    }

    #[Computed]
    public function duration(): int
    {
        return (int) $this->chosen->sum('duration_minutes');
    }

    #[Computed]
    public function total(): float
    {
        return (float) $this->chosen->sum('price');
    }

    /** Profissionais que fazem todos os serviços escolhidos. */
    #[Computed]
    public function staffOptions()
    {
        return $this->business->eligibleStaff($this->selected);
    }

    #[Computed]
    public function chosenStaff()
    {
        return $this->staffId ? $this->staffOptions->firstWhere('id', $this->staffId) : null;
    }

    /** Dias que se podem escolher, com indicação de aberto/fechado. */
    #[Computed]
    public function days(): array
    {
        $availability = new Availability($this->business);
        [$first, $last] = $availability->bookingWindow();
        $open = $availability->openWeekdays();
        $days = [];

        for ($d = $first; $d->lte($last); $d = $d->addDay()) {
            $days[] = ['date' => $d->toDateString(), 'day' => $d, 'open' => in_array($d->dayOfWeek, $open, true)];
        }

        return $days;
    }

    /** Horários livres do dia escolhido, agrupados por manhã/tarde/noite. */
    #[Computed]
    public function availableTimes(): array
    {
        if (! $this->date || ! $this->duration) {
            return [];
        }

        $staff = $this->chosenStaff ? [$this->chosenStaff] : $this->staffOptions;

        return (new Availability($this->business))
            ->slotsFor(CarbonImmutable::parse($this->date), $this->duration, staff: $staff)
            ->groupBy(fn ($slot) => match (true) {
                $slot->hour < 12 => 'Manhã',
                $slot->hour < 18 => 'Tarde',
                default => 'Noite',
            })
            ->map(fn ($group) => $group->map->format('H:i')->all())
            ->all();
    }

    // ── Ações ───────────────────────────────────────────────────────

    public function toggleService(int $id): void
    {
        $this->selected = in_array($id, $this->selected, true)
            ? array_values(array_diff($this->selected, [$id]))
            : [...$this->selected, $id];

        // Mudou a duração: o horário escolhido pode já não servir.
        $this->time = null;
        unset($this->staffOptions, $this->chosenStaff);

        // O profissional escolhido pode não fazer o novo serviço.
        if ($this->staffId && ! $this->chosenStaff) {
            $this->staffId = null;
        }
    }

    public function selectStaff(?int $id): void
    {
        $this->staffId = $id && $this->staffOptions->contains('id', $id) ? $id : null;
        $this->time = null;
        unset($this->chosenStaff, $this->availableTimes);

        if (empty($this->availableTimes)) {
            $this->selectFirstAvailableDay();
        }
    }

    public function goToSchedule(): void
    {
        if (! $this->chosen->count()) {
            $this->addError('services', 'Escolha pelo menos um serviço.');

            return;
        }

        if ($this->staffOptions->isEmpty()) {
            $this->addError('services', 'Nenhum profissional faz todos estes serviços juntos. Marque-os em separado.');

            return;
        }

        $this->step = 2;

        if (! $this->date || empty($this->availableTimes)) {
            $this->selectFirstAvailableDay();
        }
    }

    public function selectDate(string $date): void
    {
        $this->date = $date;
        $this->time = null;
    }

    public function selectTime(string $time): void
    {
        $this->time = $time;
    }

    public function goToDetails(): void
    {
        if (! $this->time) {
            $this->addError('slot', 'Escolha um horário.');

            return;
        }

        $this->step = 3;
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
        $this->resetErrorBag();
    }

    public function confirm(CreateBooking $action): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{9,20}$/'],
            'email' => ['required', 'email', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'accept' => ['accepted'],
        ], [
            'accept.accepted' => 'Tem de aceitar as regras para marcar.',
        ], [
            'name' => 'nome', 'phone' => 'telefone', 'email' => 'email', 'notes' => 'observações',
        ]);

        $key = 'booking:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 6)) {
            $this->addError('phone', 'Demasiadas tentativas. Tente novamente dentro de alguns minutos.');

            return;
        }

        RateLimiter::hit($key, 600);

        try {
            $booking = $action->handle(
                $this->business,
                $this->selected,
                CarbonImmutable::parse("{$this->date} {$this->time}"),
                ['name' => $this->name, 'phone' => $this->phone, 'email' => $this->email, 'notes' => $this->notes],
                $this->accept,
                $this->staffId,
            );
        } catch (ValidationException $e) {
            // O horário pode ter sido ocupado por outra pessoa entretanto: volta à escolha de horário.
            if (isset($e->errors()['slot'])) {
                $this->step = 2;
                $this->time = null;
                unset($this->availableTimes);
            }

            if (isset($e->errors()['services'])) {
                $this->step = 1;
            }

            if (isset($e->errors()['staff'])) {
                $this->step = 2;
                $this->staffId = null;
                $this->time = null;
                unset($this->chosenStaff, $this->availableTimes);
            }

            throw $e;
        }

        $this->redirectRoute('booking.show', ['token' => $booking->manage_token, 'nova' => 1]);
    }

    private function selectFirstAvailableDay(): void
    {
        foreach (array_slice($this->days, 0, 21) as $day) {
            if (! $day['open']) {
                continue;
            }
            $this->date = $day['date'];
            unset($this->availableTimes);

            if (! empty($this->availableTimes)) {
                return;
            }
        }

        $this->date = collect($this->days)->firstWhere('open', true)['date'] ?? null;
        unset($this->availableTimes);
    }
}; ?>

<div class="mx-auto w-full max-w-5xl px-4 pb-32 pt-8 sm:px-6 sm:pt-12 lg:pb-12">
    {{-- Cabeçalho do negócio --}}
    <header class="mb-8 animate-fade-up">
        <div class="flex items-start gap-4">
            <div class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-brand-600 text-2xl font-extrabold text-white shadow-[var(--shadow-lift)] sm:size-16">
                {{ mb_strtoupper(mb_substr($business->name, 0, 1)) }}
            </div>
            <div class="min-w-0">
                <h1 class="text-2xl font-extrabold tracking-tight text-zinc-900 sm:text-3xl dark:text-white">{{ $business->name }}</h1>
                @if ($business->description)
                    <p class="mt-1 text-zinc-600 dark:text-zinc-400">{{ $business->description }}</p>
                @endif
                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-500">
                    @if ($business->address)
                        <span class="inline-flex items-center gap-1"><flux:icon.map-pin variant="micro" /> {{ $business->address }}</span>
                    @endif
                    @if ($business->phone)
                        <a href="tel:{{ preg_replace('/\s+/', '', $business->phone) }}" class="inline-flex items-center gap-1 hover:text-brand-600"><flux:icon.phone variant="micro" /> {{ $business->phone }}</a>
                    @endif
                </div>
            </div>
        </div>

        @if ($business->notice)
            <div class="mt-6 flex gap-3 rounded-2xl border border-highlight-400/40 bg-highlight-400/10 p-4 text-sm text-zinc-800 animate-fade-in dark:text-zinc-200">
                <flux:icon.megaphone variant="mini" class="mt-0.5 shrink-0 text-highlight-600" />
                <p>{{ $business->notice }}</p>
            </div>
        @endif
    </header>

    {{-- Indicador de passos --}}
    <ol class="mb-6 flex items-center gap-2 text-sm font-medium" aria-label="Passos">
        @foreach ([1 => 'Serviços', 2 => 'Data e hora', 3 => 'Os seus dados'] as $n => $label)
            <li class="flex items-center gap-2">
                <span @class([
                    'flex size-7 items-center justify-center rounded-full text-xs font-bold transition-colors duration-300',
                    'bg-brand-600 text-white' => $step >= $n,
                    'bg-zinc-200 text-zinc-500 dark:bg-zinc-800' => $step < $n,
                ])>
                    @if ($step > $n) <flux:icon.check variant="micro" /> @else {{ $n }} @endif
                </span>
                <span @class(['hidden sm:inline', 'text-zinc-900 dark:text-white' => $step === $n, 'text-zinc-400' => $step !== $n])>{{ $label }}</span>
                @if ($n < 3) <span class="h-px w-6 bg-zinc-300 sm:w-10 dark:bg-zinc-700"></span> @endif
            </li>
        @endforeach
    </ol>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- min-w-0: impede que a fila de dias (com scroll) alargue a coluna --}}
        <div class="min-w-0 lg:col-span-2">
            {{-- PASSO 1: serviços --}}
            @if ($step === 1)
                <section wire:key="step-1" class="animate-scale-in">
                    <h2 class="mb-4 text-lg font-bold">O que deseja marcar?</h2>
                    <flux:error name="services" class="mb-3" />

                    @if ($this->services->isEmpty())
                        <div class="card px-6 py-12 text-center text-zinc-500">Este negócio ainda não tem serviços disponíveis.</div>
                    @else
                        <div class="stagger grid gap-3 sm:grid-cols-2">
                            @foreach ($this->services as $service)
                                @php($isOn = in_array($service->id, $selected, true))
                                <button type="button" wire:key="svc-{{ $service->id }}" wire:click="toggleService({{ $service->id }})"
                                    aria-pressed="{{ $isOn ? 'true' : 'false' }}"
                                    @class([
                                        'card card-interactive flex w-full items-start gap-3 p-4 text-left',
                                        '!border-brand-500 ring-2 ring-brand-500/30' => $isOn,
                                    ])>
                                    <span @class([
                                        'mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-md border-2 transition',
                                        'border-brand-600 bg-brand-600 text-white' => $isOn,
                                        'border-zinc-300 dark:border-zinc-600' => ! $isOn,
                                    ])>
                                        @if ($isOn) <flux:icon.check variant="micro" class="size-3.5 animate-pop" /> @endif
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-semibold">{{ $service->name }}</span>
                                        @if ($service->description)
                                            <span class="mt-0.5 block text-sm text-zinc-500 line-clamp-2">{{ $service->description }}</span>
                                        @endif
                                        <span class="mt-2 flex items-center justify-between text-sm">
                                            <span class="inline-flex items-center gap-1 text-zinc-500"><flux:icon.clock variant="micro" /> {{ format_duration($service->duration_minutes) }}</span>
                                            <span class="font-bold text-brand-700 dark:text-brand-300">{{ format_kz($service->price) }}</span>
                                        </span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif

            {{-- PASSO 2: data e hora --}}
            @if ($step === 2)
                <section wire:key="step-2" class="animate-scale-in">
                    @if ($this->staffOptions->count() > 1)
                        <h2 class="mb-3 text-lg font-bold">Com quem?</h2>
                        <div class="-mx-4 mb-6 flex snap-x gap-2 overflow-x-auto px-4 pb-2 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0" role="radiogroup" aria-label="Profissional">
                            <button type="button" wire:click="selectStaff(null)" role="radio" aria-checked="{{ $staffId === null ? 'true' : 'false' }}"
                                @class([
                                    'flex shrink-0 snap-start items-center gap-2 rounded-full border py-1.5 pl-1.5 pr-4 text-sm font-semibold transition duration-200',
                                    'border-brand-600 bg-brand-600 text-white shadow-[var(--shadow-lift)]' => $staffId === null,
                                    'border-zinc-200 bg-white hover:border-brand-400 dark:border-zinc-700 dark:bg-zinc-900' => $staffId !== null,
                                ])>
                                <span @class(['flex size-7 items-center justify-center rounded-full', 'bg-white/20' => $staffId === null, 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800' => $staffId !== null])>
                                    <flux:icon.sparkles variant="micro" />
                                </span>
                                Qualquer disponível
                            </button>
                            @foreach ($this->staffOptions as $member)
                                @php($isOn = $staffId === $member->id)
                                <button type="button" wire:key="staff-{{ $member->id }}" wire:click="selectStaff({{ $member->id }})" role="radio" aria-checked="{{ $isOn ? 'true' : 'false' }}"
                                    @class([
                                        'flex shrink-0 snap-start items-center gap-2 rounded-full border py-1.5 pl-1.5 pr-4 text-sm font-semibold transition duration-200',
                                        'border-brand-600 bg-brand-600 text-white shadow-[var(--shadow-lift)]' => $isOn,
                                        'border-zinc-200 bg-white hover:border-brand-400 dark:border-zinc-700 dark:bg-zinc-900' => ! $isOn,
                                    ])>
                                    <span class="flex size-7 items-center justify-center rounded-full text-[11px] font-bold text-white {{ $member->colorClasses() }}">{{ $member->initials() }}</span>
                                    {{ $member->name }}
                                </button>
                            @endforeach
                        </div>
                        <flux:error name="staff" class="-mt-3 mb-3" />
                    @endif

                    <h2 class="mb-4 text-lg font-bold">Escolha o dia e a hora</h2>

                    <div class="-mx-4 mb-6 flex snap-x gap-2 overflow-x-auto px-4 pb-2 sm:mx-0 sm:px-0" role="listbox" aria-label="Dias">
                        @foreach ($this->days as $day)
                            @php($isOn = $date === $day['date'])
                            <button type="button" wire:key="day-{{ $day['date'] }}" wire:click="selectDate('{{ $day['date'] }}')" @disabled(! $day['open'])
                                role="option" aria-selected="{{ $isOn ? 'true' : 'false' }}"
                                @class([
                                    'flex w-16 shrink-0 snap-start flex-col items-center rounded-2xl border py-3 transition duration-200',
                                    'border-brand-600 bg-brand-600 text-white shadow-[var(--shadow-lift)]' => $isOn,
                                    'border-zinc-200 bg-white hover:border-brand-400 dark:border-zinc-700 dark:bg-zinc-900' => ! $isOn && $day['open'],
                                    'cursor-not-allowed border-transparent bg-transparent text-zinc-300 dark:text-zinc-700' => ! $day['open'],
                                ])>
                                <span class="text-xs font-medium uppercase">{{ $day['day']->translatedFormat('D') }}</span>
                                <span class="text-xl font-extrabold leading-tight">{{ $day['day']->format('j') }}</span>
                                <span class="text-[11px]">{{ $day['day']->translatedFormat('M') }}</span>
                            </button>
                        @endforeach
                    </div>

                    <flux:error name="slot" class="mb-3" />

                    <div wire:loading.class="opacity-50" wire:target="selectDate, selectStaff" class="transition-opacity">
                        @forelse ($this->availableTimes as $period => $times)
                            <div wire:key="period-{{ $date }}-{{ $period }}" class="mb-5 animate-fade-in">
                                <h3 class="mb-2 text-sm font-semibold text-zinc-500">{{ $period }}</h3>
                                <div class="grid grid-cols-4 gap-2 sm:grid-cols-6">
                                    @foreach ($times as $slot)
                                        <button type="button" wire:key="slot-{{ $date }}-{{ $slot }}" wire:click="selectTime('{{ $slot }}')"
                                            @class([
                                                'rounded-xl border py-2.5 text-sm font-semibold tabular-nums transition duration-150 active:scale-95',
                                                'border-brand-600 bg-brand-600 text-white' => $time === $slot,
                                                'border-zinc-200 bg-white hover:border-brand-400 hover:text-brand-700 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:text-brand-300' => $time !== $slot,
                                            ])>{{ $slot }}</button>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <div class="card px-6 py-10 text-center animate-fade-in">
                                <flux:icon.calendar-days class="mx-auto mb-2 size-8 text-zinc-300" />
                                <p class="font-medium">Sem horários livres neste dia</p>
                                <p class="text-sm text-zinc-500">Experimente outro dia.</p>
                            </div>
                        @endforelse
                    </div>
                </section>
            @endif

            {{-- PASSO 3: dados e regras --}}
            @if ($step === 3)
                <section wire:key="step-3" class="animate-scale-in">
                    <h2 class="mb-4 text-lg font-bold">Os seus dados</h2>

                    <form id="booking-form" wire:submit="confirm" class="space-y-6">
                        <div class="card space-y-5 p-5 sm:p-6">
                            <flux:input wire:model="name" label="Nome" autocomplete="name" required />
                            <div class="grid gap-5 sm:grid-cols-2">
                                <flux:input wire:model="phone" label="Telefone" type="tel" autocomplete="tel" placeholder="923 000 000" required />
                                <flux:input wire:model="email" label="Email" type="email" autocomplete="email" placeholder="nome@exemplo.com" required />
                            </div>
                            <flux:textarea wire:model="notes" label="Observações" rows="2" placeholder="Ex.: É a primeira vez, quero só aparar (opcional)" />
                        </div>

                        <div class="card p-5 sm:p-6">
                            <h3 class="mb-3 font-bold">Regras de {{ $business->name }}</h3>
                            <ul class="space-y-2.5 text-sm">
                                @foreach ($business->publicRules($this->total) as $rule)
                                    <li @class(['flex gap-2.5', 'rounded-lg bg-highlight-400/10 p-2 -m-2 font-medium text-highlight-600 dark:text-highlight-400' => $rule['highlight'] ?? false])>
                                        <flux:icon :name="$rule['icon']" variant="mini" class="mt-px shrink-0 {{ ($rule['highlight'] ?? false) ? '' : 'text-zinc-400' }}" />
                                        <span>{{ $rule['text'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            <div class="mt-5 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                                <flux:checkbox wire:model="accept" label="Li e aceito as regras" />
                                <flux:error name="accept" />
                                <p class="mt-3 text-xs text-zinc-500">
                                    Os seus dados são usados só para gerir esta marcação. Veja a
                                    <a href="{{ route('legal.privacy') }}" target="_blank" class="underline hover:text-brand-600">Política de privacidade</a>.
                                </p>
                            </div>
                        </div>
                    </form>
                </section>
            @endif
        </div>

        {{-- Resumo (fixo ao lado no computador, barra em baixo no telemóvel) --}}
        <aside class="lg:col-span-1">
            <div class="card hidden p-5 lg:sticky lg:top-6 lg:block animate-fade-up [animation-delay:120ms]">
                @include('livewire.booking.partials.summary', ['chosen' => $this->chosen, 'total' => $this->total, 'duration' => $this->duration, 'staff' => $this->chosenStaff, 'showStaff' => $step > 1 && $this->staffOptions->count() > 1])
            </div>
        </aside>
    </div>

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-zinc-200 bg-white/90 p-4 backdrop-blur-lg lg:hidden dark:border-zinc-800 dark:bg-zinc-900/90">
        <div class="mx-auto flex max-w-5xl items-center gap-3">
            @if ($step > 1)
                <flux:button variant="ghost" icon="arrow-left" wire:click="back" aria-label="Voltar" />
            @endif
            <div class="min-w-0 flex-1 text-sm leading-tight">
                @if ($this->chosen->count())
                    <div class="font-bold">{{ format_kz($this->total) }}</div>
                    <div class="truncate text-zinc-500">
                        {{ format_duration($this->duration) }}@if ($time) · {{ CarbonImmutable::parse($date)->translatedFormat('D, j M') }} às {{ $time }}@endif
                    </div>
                @else
                    <span class="text-zinc-500">Escolha um ou mais serviços</span>
                @endif
            </div>
            @include('livewire.booking.partials.next-button', ['chosen' => $this->chosen])
        </div>
    </div>
</div>
