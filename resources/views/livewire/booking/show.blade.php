<?php

use App\Enums\BookingStatus;
use App\Livewire\Concerns\ManagesBookingAsCustomer;
use App\Models\Booking;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.public')] class extends Component {
    use ManagesBookingAsCustomer;

    public Booking $booking;

    /** Acabou de ser criada (mostra a animação de sucesso). */
    #[Url(as: 'nova')]
    public bool $isNew = false;

    public function mount(string $token): void
    {
        $this->booking = Booking::where('manage_token', $token)
            ->with(['business.owner', 'customer', 'items', 'staffMember', 'complaint', 'review'])
            ->firstOrFail();

        // Cliente com conta: a marcação abre na área «Marcações», onde estão todas.
        if (auth()->check() && auth()->user()->isClient() && auth()->id() === $this->booking->user_id) {
            $past = $this->booking->status !== BookingStatus::Confirmed || $this->booking->ends_at->isPast();

            $this->redirectRoute('client.home', array_filter(['ver' => $this->booking->id, 'tab' => $past ? 'historico' : null]));
        }
    }

    public function rendering($view): void
    {
        $view->title('Marcação '.$this->booking->code);
    }

    protected function afterCustomerChange(): void
    {
        $this->isNew = false;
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
    @if ($isNew && $status === BookingStatus::Confirmed && $booking->depositAwaiting())
        <div class="mb-8 text-center">
            <div class="mx-auto mb-4 flex size-20 items-center justify-center rounded-full bg-highlight-500 text-white shadow-[var(--shadow-lift)] animate-pop">
                <flux:icon.banknotes class="size-10" />
            </div>
            <h1 class="text-2xl font-extrabold tracking-tight animate-fade-up [animation-delay:150ms] sm:text-3xl">Falta só o sinal</h1>
            <p class="mt-1 text-zinc-500 animate-fade-up [animation-delay:220ms]">A vaga está guardada para si. Pague o sinal e envie o comprovativo, aqui em baixo.</p>
        </div>
    @elseif ($isNew && $status === BookingStatus::Confirmed)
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

    @if ($justRescheduled)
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
            @if ($status === BookingStatus::Confirmed && $booking->depositPending())
                <span class="rounded-full bg-highlight-400/15 px-3 py-1 text-xs font-semibold text-highlight-600 dark:text-highlight-400">{{ $booking->depositLabel() }}</span>
            @else
                <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $statusStyle }}">{{ $status->label() }}</span>
            @endif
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
                    <div class="text-zinc-600 dark:text-zinc-400">{{ $booking->timeLine() }}</div>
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

            {{-- Grupo --}}
            @if ($booking->group_code && ($mates = $booking->groupMates())->isNotEmpty())
                <div class="flex gap-3 text-sm">
                    <flux:icon.user-group variant="mini" class="mt-0.5 shrink-0 text-zinc-400" />
                    <div>
                        <div class="font-semibold">Grupo de {{ $mates->count() + 1 }} pessoas</div>
                        @foreach ($mates as $mate)
                            <div wire:key="mate-{{ $mate->id }}" class="text-zinc-500">{{ $mate->guest_name ?? $booking->customer->name }}{{ $mate->staffMember ? ' com '.$mate->staffMember->name : '' }}{{ $mate->status !== BookingStatus::Confirmed ? ' · '.mb_strtolower($mate->status->label()) : '' }}</div>
                        @endforeach
                        @if (! $booking->guest_name && $status === BookingStatus::Confirmed)
                            <div class="mt-1 text-xs text-zinc-400">Se cancelar, cancela a marcação de todo o grupo.</div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Onde --}}
            <div class="flex gap-3 text-sm">
                <flux:icon.building-storefront variant="mini" class="mt-0.5 shrink-0 text-zinc-400" />
                <div>
                    <a href="{{ route('booking.public', $business) }}" class="font-semibold hover:text-brand-600">{{ $business->name }}</a>
                    @if ($booking->isAtHome())
                        <div class="font-medium text-brand-700 dark:text-brand-300">Ao domicílio: {{ $booking->homeAddressLine() }}</div>
                        @if ($booking->home_landmark) <div class="text-zinc-500">Referência: {{ $booking->home_landmark }}</div> @endif
                    @elseif ($business->address || $business->locationLine())
                        <div class="text-zinc-500">{{ collect([$business->address, $business->locationLine()])->filter()->implode(' · ') }}</div>
                    @endif
                    @if ($business->phone) <a href="tel:{{ preg_replace('/\s+/', '', $business->phone) }}" class="text-zinc-500 hover:text-brand-600">{{ $business->phone }}</a> @endif
                </div>
            </div>

            {{-- O quê --}}
            @if ($booking->isStay())
                @include('livewire.booking.partials.stay-box')
            @elseif ($booking->isReservation())
                @include('livewire.booking.partials.reservation-box')
            @else
            <div class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/50">
                <ul class="space-y-1.5 text-sm">
                    @foreach ($booking->items as $item)
                        <li class="flex justify-between gap-3">
                            <span>{{ $item->name }} <span class="text-zinc-400">· {{ format_duration($item->duration_minutes) }}</span></span>
                            <span class="font-medium">{{ format_kz($item->price) }}</span>
                        </li>
                    @endforeach
                    @if ($booking->travel_fee > 0)
                        <li class="flex justify-between gap-3"><span>Deslocação</span><span class="font-medium">{{ format_kz($booking->travel_fee) }}</span></li>
                    @endif
                </ul>
                <div class="mt-3 flex justify-between border-t border-zinc-200 pt-3 font-bold dark:border-zinc-700">
                    <span>Total <span class="text-xs font-normal text-zinc-500">(pago no local)</span></span>
                    <span>{{ format_kz($booking->total_price) }}</span>
                </div>
            </div>
            @endif

            <x-promo-note :booking="$booking" />
            @if ($booking->notes)
                <div class="text-sm"><span class="text-zinc-500">Observações:</span> {{ $booking->notes }}</div>
            @endif
        </div>
    </div>

    @include('livewire.booking.partials.customer-deposit')

    @if (\App\Support\CalendarEvent::available($booking))
        <div class="mt-4 flex justify-center animate-fade-up [animation-delay:300ms]">
            @include('livewire.booking.partials.add-to-calendar')
        </div>
    @endif

    {{-- Onde voltar a ver a marcação (sem ter de guardar links) --}}
    @if ($status === BookingStatus::Confirmed)
        <div class="mt-4 flex flex-wrap items-center gap-3 rounded-2xl border border-brand-200 bg-brand-50 p-4 text-sm animate-fade-up [animation-delay:340ms] dark:border-brand-900 dark:bg-brand-950/50">
            <flux:icon.calendar-days variant="mini" class="shrink-0 text-brand-600" />
            @if ($booking->user_id)
                <span class="min-w-0 flex-1 text-brand-900 dark:text-brand-100">Esta {{ $booking->word() }} fica sempre na sua conta, em <strong>Marcações</strong>. É lá que pode {{ $this->canCancel() ? 'avisar de um atraso, remarcar ou cancelar' : 'avisar de um atraso' }}.</span>
                <flux:button size="sm" variant="primary" :href="route('client.home', ['ver' => $booking->id])">Abrir as minhas marcações</flux:button>
            @else
                <span class="min-w-0 flex-1 text-brand-900 dark:text-brand-100">Para voltar aqui, abra a mensagem que lhe enviámos. Ou crie uma conta grátis e veja todas as suas marcações num só lugar.</span>
                <flux:button size="sm" variant="primary" :href="route('register')">Criar conta</flux:button>
            @endif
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

    @include('livewire.booking.partials.customer-messages')
    @include('livewire.booking.partials.customer-review')
    @include('livewire.booking.partials.customer-complaint')
    @include('livewire.booking.partials.customer-reschedule')
    @include('livewire.booking.partials.customer-actions')
</div>
