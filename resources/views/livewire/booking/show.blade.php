<?php

use App\Actions\HandleComplaint;
use App\Actions\ManageBooking;
use App\Actions\RescheduleBooking;
use App\Actions\SendBookingMessage;
use App\Enums\BookingStatus;
use App\Enums\ComplaintAbout;
use App\Enums\Party;
use App\Models\Booking;
use App\Services\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.public')] class extends Component {
    public Booking $booking;

    /** Acabou de ser criada (mostra a animação de sucesso). */
    #[Url(as: 'nova')]
    public bool $isNew = false;

    public string $message = '';

    // Reclamação privada
    public bool $complaining = false;
    public string $complaintAbout = 'service';
    public string $complaintBody = '';

    // Remarcar
    public bool $rescheduling = false;
    public ?string $newDate = null;
    public ?string $newTime = null;

    public function mount(string $token): void
    {
        $this->booking = Booking::where('manage_token', $token)
            ->with(['business.owner', 'customer', 'items', 'staffMember', 'complaint'])
            ->firstOrFail();
    }

    public function rendering($view): void
    {
        $view->title('Marcação '.$this->booking->code);
    }

    /** O cliente pode cancelar ou remarcar até ao prazo definido pelo negócio (REGRAS.md §7). */
    public function canCancel(): bool
    {
        return app(ManageBooking::class)->customerCanChange($this->booking);
    }

    public function cancel(ManageBooking $manage): void
    {
        $manage->cancelByCustomer($this->booking);
        $this->isNew = false;
        $this->rescheduling = false;
    }

    // ── Mensagens ───────────────────────────────────────────────────

    #[Computed]
    public function messages()
    {
        return $this->booking->messages()->get();
    }

    public function sendMessage(SendBookingMessage $send, ?int $late = null): void
    {
        $key = 'msg:'.$this->booking->id;

        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('message', 'Enviou muitas mensagens seguidas. Tente daqui a pouco.');

            return;
        }

        RateLimiter::hit($key, 3600);

        $send->handle($this->booking, Party::Customer, $late ? '' : $this->message, $late);
        $this->message = '';
        unset($this->messages);
    }

    // ── Reclamação privada (REGRAS.md §12) ──────────────────────────

    public function canComplain(): bool
    {
        return HandleComplaint::canComplain($this->booking);
    }

    public function submitComplaint(HandleComplaint $action): void
    {
        $action->submit($this->booking, $this->complaintAbout, $this->complaintBody);

        $this->booking->load('complaint');
        $this->complaining = false;
        $this->complaintBody = '';
    }

    // ── Remarcar ────────────────────────────────────────────────────

    public function startReschedule(): void
    {
        $this->rescheduling = true;
        $this->newDate = $this->booking->starts_at->toDateString();
        $this->newTime = null;
    }

    #[Computed]
    public function rescheduleDays(): array
    {
        $availability = new Availability($this->booking->business);
        [$first, $last] = $availability->bookingWindow();
        $open = $availability->openWeekdays();
        $days = [];

        for ($d = $first; $d->lte($last); $d = $d->addDay()) {
            $days[] = ['date' => $d->toDateString(), 'day' => $d, 'open' => in_array($d->dayOfWeek, $open, true)];
        }

        return $days;
    }

    #[Computed]
    public function rescheduleTimes(): array
    {
        if (! $this->newDate) {
            return [];
        }

        $duration = (int) $this->booking->items->sum('duration_minutes');

        return (new Availability($this->booking->business))
            ->slotsFor(CarbonImmutable::parse($this->newDate), $duration, $this->booking->id, RescheduleBooking::candidateStaff($this->booking))
            ->reject(fn ($slot) => $slot->equalTo($this->booking->starts_at))
            ->map->format('H:i')
            ->values()
            ->all();
    }

    public function pickDate(string $date): void
    {
        $this->newDate = $date;
        $this->newTime = null;
    }

    public function reschedule(RescheduleBooking $action): void
    {
        if (! $this->newDate || ! $this->newTime) {
            $this->addError('reschedule', 'Escolha o novo dia e hora.');

            return;
        }

        $this->booking = $action->handle($this->booking, CarbonImmutable::parse("{$this->newDate} {$this->newTime}"));
        $this->rescheduling = false;
        $this->isNew = false;
        session()->flash('rescheduled', true);
    }
}; ?>

@php
    $business = $booking->business;
    $status = $booking->status;
    $statusStyle = match ($status) {
        BookingStatus::Confirmed => 'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300',
        BookingStatus::Completed => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
        default => 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300',
    };
@endphp

<div class="mx-auto w-full max-w-lg px-4 pb-12 pt-8 sm:pt-14">
    @if ($isNew && $status === BookingStatus::Confirmed)
        <div class="mb-8 text-center">
            <div class="mx-auto mb-4 flex size-20 items-center justify-center rounded-full bg-brand-600 text-white shadow-[var(--shadow-lift)] animate-pop">
                <flux:icon.check class="size-10" />
            </div>
            <h1 class="text-2xl font-extrabold tracking-tight animate-fade-up [animation-delay:150ms] sm:text-3xl">Marcação confirmada!</h1>
            <p class="mt-1 text-zinc-500 animate-fade-up [animation-delay:220ms]">Até breve, {{ str($booking->customer->name)->before(' ') }}. Enviámos os detalhes para {{ $booking->customer->email }}.</p>
        </div>
    @else
        <h1 class="mb-6 text-2xl font-extrabold tracking-tight animate-fade-up">A sua marcação</h1>
    @endif

    @if (session('rescheduled'))
        <div class="mb-4 flex items-center gap-2 rounded-2xl bg-brand-50 p-4 text-sm font-medium text-brand-800 animate-fade-in dark:bg-brand-950/60 dark:text-brand-200">
            <flux:icon.check-circle variant="mini" class="animate-pop" /> Marcação remarcada. O negócio foi avisado.
        </div>
    @endif

    <div class="card overflow-hidden animate-fade-up [animation-delay:280ms]">
        {{-- Código --}}
        <div class="flex items-center justify-between gap-3 border-b border-dashed border-zinc-200 bg-zinc-50/60 px-5 py-4 dark:border-zinc-700 dark:bg-zinc-800/40">
            <div>
                <div class="text-xs font-medium uppercase tracking-wide text-zinc-500">Código</div>
                <div class="font-mono text-xl font-bold tracking-wider">{{ $booking->code }}</div>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $statusStyle }}">{{ $status->label() }}</span>
        </div>

        <div class="space-y-5 p-5">
            {{-- Quando --}}
            <div class="flex gap-4">
                <div class="flex size-14 shrink-0 flex-col items-center justify-center rounded-xl bg-brand-600 text-white">
                    <span class="text-[11px] font-semibold uppercase leading-none">{{ $booking->starts_at->translatedFormat('M') }}</span>
                    <span class="text-2xl font-extrabold leading-none">{{ $booking->starts_at->format('j') }}</span>
                </div>
                <div>
                    <div class="font-bold first-letter:uppercase">{{ $booking->starts_at->translatedFormat('l, j \d\e F') }}</div>
                    <div class="text-zinc-600 dark:text-zinc-400">{{ $booking->starts_at->format('H:i') }} – {{ $booking->ends_at->format('H:i') }}</div>
                </div>
            </div>

            {{-- Com quem --}}
            @if ($booking->staffMember && $business->staffMembers()->active()->count() > 1)
                <div class="flex items-center gap-3 text-sm">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold text-white {{ $booking->staffMember->colorClasses() }}">{{ $booking->staffMember->initials() }}</span>
                    <div>
                        <div class="text-zinc-500">{{ match ($status) {
                            BookingStatus::Confirmed => 'Vai ser atendido por',
                            BookingStatus::Completed => 'Atendido por',
                            default => 'Profissional',
                        } }}</div>
                        <div class="font-semibold">{{ $booking->staffMember->name }}</div>
                    </div>
                </div>
            @endif

            {{-- Onde --}}
            <div class="flex gap-3 text-sm">
                <flux:icon.building-storefront variant="mini" class="mt-0.5 shrink-0 text-zinc-400" />
                <div>
                    <a href="{{ route('booking.public', $business) }}" class="font-semibold hover:text-brand-600">{{ $business->name }}</a>
                    @if ($business->address) <div class="text-zinc-500">{{ $business->address }}</div> @endif
                    @if ($business->phone) <a href="tel:{{ preg_replace('/\s+/', '', $business->phone) }}" class="text-zinc-500 hover:text-brand-600">{{ $business->phone }}</a> @endif
                </div>
            </div>

            {{-- O quê --}}
            <div class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/50">
                <ul class="space-y-1.5 text-sm">
                    @foreach ($booking->items as $item)
                        <li class="flex justify-between gap-3">
                            <span>{{ $item->name }} <span class="text-zinc-400">· {{ format_duration($item->duration_minutes) }}</span></span>
                            <span class="font-medium">{{ format_kz($item->price) }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-3 flex justify-between border-t border-zinc-200 pt-3 font-bold dark:border-zinc-700">
                    <span>Total <span class="text-xs font-normal text-zinc-500">(pago no local)</span></span>
                    <span>{{ format_kz($booking->total_price) }}</span>
                </div>
            </div>

            @if ($booking->notes)
                <div class="text-sm"><span class="text-zinc-500">Observações:</span> {{ $booking->notes }}</div>
            @endif
        </div>
    </div>

    {{-- Guardar o link --}}
    @if ($status === BookingStatus::Confirmed)
        <div class="mt-4 flex items-center gap-3 rounded-2xl border border-brand-200 bg-brand-50 p-4 text-sm animate-fade-up [animation-delay:340ms] dark:border-brand-900 dark:bg-brand-950/50"
             x-data="{ copied: false }">
            <flux:icon.bookmark variant="mini" class="shrink-0 text-brand-600" />
            <span class="flex-1 text-brand-900 dark:text-brand-100">Guarde este link para ver a marcação, avisar de um atraso{{ $this->canCancel() ? ', remarcar ou cancelar' : '' }}. Também o enviámos por email.</span>
            <flux:button size="sm" x-on:click="navigator.clipboard.writeText(window.location.href.split('?')[0]); copied = true; setTimeout(() => copied = false, 2000)">
                <span x-show="!copied">Copiar link</span>
                <span x-show="copied" x-cloak>Copiado!</span>
            </flux:button>
        </div>
    @endif

    {{-- Regras --}}
    <details class="card mt-4 p-5 animate-fade-up [animation-delay:400ms]">
        <summary class="cursor-pointer font-semibold">Regras do negócio</summary>
        <ul class="mt-3 space-y-2 text-sm">
            @foreach ($business->publicRules((float) $booking->total_price) as $rule)
                <li class="flex gap-2.5 {{ ($rule['highlight'] ?? false) ? 'font-medium text-highlight-600 dark:text-highlight-400' : '' }}">
                    <flux:icon :name="$rule['icon']" variant="mini" class="mt-px shrink-0 {{ ($rule['highlight'] ?? false) ? '' : 'text-zinc-400' }}" />
                    <span>{{ $rule['text'] }}</span>
                </li>
            @endforeach
        </ul>
    </details>

    {{-- Mensagens --}}
    @if ($status === BookingStatus::Confirmed || $this->messages->isNotEmpty())
        <section class="card mt-4 p-5 animate-fade-up [animation-delay:440ms]">
            <h2 class="mb-1 font-semibold">Mensagens com {{ $business->name }}</h2>
            <p class="mb-4 text-sm text-zinc-500">Para imprevistos. O negócio recebe a mensagem por email.</p>

            @if ($this->messages->isNotEmpty())
                <div class="mb-4 space-y-2">
                    @foreach ($this->messages as $msg)
                        <div wire:key="msg-{{ $msg->id }}" @class([
                            'max-w-[85%] rounded-2xl px-3.5 py-2 text-sm animate-fade-in',
                            'ml-auto rounded-br-md bg-brand-600 text-white' => $msg->sender === Party::Customer,
                            'rounded-bl-md bg-zinc-100 dark:bg-zinc-800' => $msg->sender === Party::Owner,
                        ])>
                            <p>{{ $msg->body }}</p>
                            <p @class(['mt-0.5 text-[11px]', 'text-white/70' => $msg->sender === Party::Customer, 'text-zinc-500' => $msg->sender === Party::Owner])>
                                {{ $msg->sender === Party::Owner ? $business->name.' · ' : '' }}{{ $msg->created_at->format('d/m H:i') }}
                            </p>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($status === BookingStatus::Confirmed)
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <span class="text-sm font-medium text-zinc-600 dark:text-zinc-300">Vou atrasar:</span>
                    @foreach (SendBookingMessage::LATE_OPTIONS as $min)
                        <flux:button size="xs" wire:click="sendMessage({{ $min }})" wire:key="late-{{ $min }}">{{ $min }} min</flux:button>
                    @endforeach
                </div>
                <form wire:submit="sendMessage" class="flex gap-2">
                    <div class="flex-1"><flux:input wire:model="message" placeholder="Escreva uma mensagem…" maxlength="500" /></div>
                    <flux:button type="submit" variant="primary" icon="paper-airplane" aria-label="Enviar" />
                </form>
                <flux:error name="message" />
            @endif
        </section>
    @endif

    {{-- Reclamação privada --}}
    @if ($booking->complaint)
        @php($complaint = $booking->complaint)
        <section class="card mt-4 p-5 animate-fade-up">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="font-semibold">A sua reclamação</h2>
                <span @class([
                    'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                    'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300' => $complaint->isOpen(),
                    'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300' => ! $complaint->isOpen(),
                ])>{{ $complaint->status->label() }}</span>
            </div>
            <p class="text-xs text-zinc-500">Sobre: {{ $complaint->about->label() }} · {{ $complaint->created_at->format('d/m H:i') }}</p>
            <p class="mt-2 whitespace-pre-line text-sm">{{ $complaint->body }}</p>

            @if ($complaint->reply)
                <div class="mt-4 rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/50">
                    <div class="mb-1 text-xs font-semibold text-zinc-500">Resposta de {{ $business->name }} · {{ $complaint->replied_at->format('d/m H:i') }}</div>
                    <p class="whitespace-pre-line">{{ $complaint->reply }}</p>
                </div>
            @else
                <p class="mt-4 text-sm text-zinc-500">O negócio ainda não respondeu.{{ $booking->customer->email ? ' Vai receber a resposta por email.' : '' }}</p>
            @endif
        </section>
    @elseif ($this->canComplain())
        <section class="card mt-4 p-5 animate-fade-up">
            @unless ($complaining)
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-semibold">Algo correu mal?</h2>
                        <p class="text-sm text-zinc-500">Pode fazer uma reclamação privada até {{ HandleComplaint::deadline($booking)->translatedFormat('j \d\e F') }}.</p>
                    </div>
                    <flux:button size="sm" icon="chat-bubble-left-ellipsis" wire:click="$set('complaining', true)">Fazer reclamação</flux:button>
                </div>
            @else
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="font-semibold">Reclamação privada</h2>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('complaining', false)" aria-label="Fechar" />
                </div>
                <form wire:submit="submitComplaint" class="space-y-4">
                    <flux:radio.group wire:model="complaintAbout" label="Do que se quer queixar?">
                        <flux:radio value="{{ ComplaintAbout::Service->value }}" label="{{ ComplaintAbout::Service->label() }}" />
                        @if ($booking->staffMember)
                            <flux:radio value="{{ ComplaintAbout::Staff->value }}" label="{{ ComplaintAbout::Staff->label() }} ({{ $booking->staffMember->name }})" />
                            <flux:radio value="{{ ComplaintAbout::Both->value }}" label="{{ ComplaintAbout::Both->label() }}" />
                        @endif
                    </flux:radio.group>
                    <flux:error name="complaintAbout" />

                    <flux:textarea wire:model="complaintBody" label="O que aconteceu?" rows="4" maxlength="{{ HandleComplaint::MAX_LENGTH }}" placeholder="Conte o que correu mal, com o máximo de detalhe possível." />
                    <flux:error name="complaintBody" />

                    <p class="flex gap-2 text-xs text-zinc-500">
                        <flux:icon.lock-closed variant="micro" class="mt-px shrink-0" />
                        Só o dono de {{ $business->name }} vê esta reclamação. Não é pública e o profissional não a vê.
                    </p>

                    <flux:error name="complaint" />
                    <flux:button type="submit" variant="primary" class="w-full">Enviar reclamação</flux:button>
                </form>
            @endunless
        </section>
    @endif

    {{-- Remarcar --}}
    @if ($rescheduling)
        <section class="card mt-4 p-5 animate-scale-in">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="font-semibold">Escolha o novo horário</h2>
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('rescheduling', false)" aria-label="Fechar" />
            </div>

            <div class="-mx-5 mb-4 flex gap-2 overflow-x-auto px-5 pb-2">
                @foreach ($this->rescheduleDays as $day)
                    <button type="button" wire:key="rd-{{ $day['date'] }}" wire:click="pickDate('{{ $day['date'] }}')" @disabled(! $day['open'])
                        @class([
                            'flex w-14 shrink-0 flex-col items-center rounded-xl border py-2 text-sm transition',
                            'border-brand-600 bg-brand-600 text-white' => $newDate === $day['date'],
                            'border-zinc-200 hover:border-brand-400 dark:border-zinc-700' => $newDate !== $day['date'] && $day['open'],
                            'cursor-not-allowed border-transparent text-zinc-300 dark:text-zinc-700' => ! $day['open'],
                        ])>
                        <span class="text-[11px] uppercase">{{ $day['day']->translatedFormat('D') }}</span>
                        <span class="font-bold">{{ $day['day']->format('j') }}</span>
                    </button>
                @endforeach
            </div>

            <div class="grid grid-cols-4 gap-2" wire:loading.class="opacity-50" wire:target="pickDate">
                @forelse ($this->rescheduleTimes as $t)
                    <button type="button" wire:key="rt-{{ $newDate }}-{{ $t }}" wire:click="$set('newTime', '{{ $t }}')"
                        @class([
                            'rounded-xl border py-2 text-sm font-semibold tabular-nums transition active:scale-95',
                            'border-brand-600 bg-brand-600 text-white' => $newTime === $t,
                            'border-zinc-200 hover:border-brand-400 dark:border-zinc-700' => $newTime !== $t,
                        ])>{{ $t }}</button>
                @empty
                    <p class="col-span-4 py-4 text-center text-sm text-zinc-500">Sem horários livres neste dia.</p>
                @endforelse
            </div>

            <flux:error name="reschedule" class="mt-3" />
            <flux:button variant="primary" class="mt-4 w-full" wire:click="reschedule" :disabled="! $newTime">Confirmar novo horário</flux:button>
        </section>
    @endif

    {{-- Cancelar / remarcar --}}
    @if ($status === BookingStatus::Confirmed)
        <div class="mt-6 flex flex-col items-center gap-2">
            @if ($this->canCancel())
                <div class="flex gap-2">
                    @unless ($rescheduling)
                        <flux:button size="sm" icon="calendar-days" wire:click="startReschedule">Remarcar</flux:button>
                    @endunless
                    <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="cancel" wire:confirm="Tem a certeza que quer cancelar esta marcação?">
                        Cancelar marcação
                    </flux:button>
                </div>
            @else
                <p class="text-center text-sm text-zinc-500">Já passou o prazo para cancelar ou remarcar online. Para alterações, contacte o negócio.</p>
            @endif
            <flux:error name="cancel" />
        </div>
    @elseif ($status === BookingStatus::Cancelled)
        <div class="mt-6 text-center">
            <flux:button variant="primary" :href="route('booking.public', $business)" icon="calendar-days">Fazer nova marcação</flux:button>
        </div>
    @endif
</div>
