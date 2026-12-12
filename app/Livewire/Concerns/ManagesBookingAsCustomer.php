<?php

namespace App\Livewire\Concerns;

use App\Actions\HandleComplaint;
use App\Actions\HandleDeposit;
use App\Actions\HandleReview;
use App\Actions\ManageBooking;
use App\Actions\RescheduleBooking;
use App\Actions\SendBookingMessage;
use App\Enums\Party;
use App\Models\Booking;
use App\Services\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\WithFileUploads;

/**
 * O que o cliente pode fazer com uma marcação (REGRAS.md §7, §11 e §12):
 * cancelar, remarcar, mandar mensagens e reclamar.
 *
 * Usado na página do link privado e nos cartões da área do cliente.
 * O componente define $booking e, se precisar, authorizeCustomer().
 *
 * @property Booking $booking
 */
trait ManagesBookingAsCustomer
{
    use WithFileUploads;

    public string $message = '';

    // Remarcar
    public bool $rescheduling = false;

    public ?string $newDate = null;

    public ?string $newTime = null;

    public bool $justRescheduled = false;

    // Avaliação pública
    public int $reviewRating = 0;

    public string $reviewComment = '';

    // Reclamação privada
    public bool $complaining = false;

    public string $complaintAbout = 'service';

    public string $complaintBody = '';

    /** Confirma que quem está a usar o componente pode mexer nesta marcação. */
    protected function authorizeCustomer(): void {}

    /** Depois de cancelar ou remarcar (por exemplo, para esconder a animação de "nova"). */
    protected function afterCustomerChange(): void {}

    // ── Cancelar ────────────────────────────────────────────────────

    /** O cliente pode cancelar ou remarcar até ao prazo definido pelo negócio (REGRAS.md §7). */
    public function canCancel(): bool
    {
        return app(ManageBooking::class)->customerCanChange($this->booking);
    }

    public function cancel(ManageBooking $manage): void
    {
        $this->authorizeCustomer();
        $manage->cancelByCustomer($this->booking);
        $this->rescheduling = false;
        $this->afterCustomerChange();
    }

    // ── Sinal (App\Actions\HandleDeposit) ─────────────────────────

    /** Foto ou PDF do comprovativo do sinal. */
    public $depositProof = null;

    /** Para onde o negócio devolve o sinal (IBAN ou número Multicaixa Express). */
    public string $refundTo = '';

    public function sendDepositProof(HandleDeposit $deposits): void
    {
        $this->authorizeCustomer();
        $this->validate(
            ['depositProof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192']],
            ['depositProof.required' => 'Escolha a foto ou o PDF do comprovativo.', 'depositProof.mimes' => 'Envie uma foto (JPG ou PNG) ou um PDF.'],
            ['depositProof' => 'comprovativo'],
        );

        $deposits->sendProof($this->booking, $this->depositProof);
        $this->depositProof = null;
    }

    public function saveRefundTo(HandleDeposit $deposits): void
    {
        $this->authorizeCustomer();
        $deposits->setRefundTo($this->booking, $this->refundTo);
        $this->refundTo = '';
    }

    // ── Mensagens ───────────────────────────────────────────────────

    #[Computed]
    public function messages()
    {
        return $this->booking->messages()->get();
    }

    /** Nota de voz gravada no browser (componente x-voice-recorder). */
    public $voice = null;

    public function sendVoice(SendBookingMessage $send, int $seconds): void
    {
        $this->authorizeCustomer();
        $key = 'msg:'.$this->booking->id;

        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('message', 'Enviou muitas mensagens seguidas. Tente daqui a pouco.');

            return;
        }

        $this->validate(['voice' => ['required', 'file', 'max:3072']], [], ['voice' => 'nota de voz']);
        RateLimiter::hit($key, 3600);

        $send->voice($this->booking, Party::Customer, $this->voice, $seconds);
        $this->voice = null;
        unset($this->messages);
    }

    public function sendMessage(SendBookingMessage $send, ?int $late = null): void
    {
        $this->authorizeCustomer();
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

    // ── Remarcar ────────────────────────────────────────────────────

    public function startReschedule(): void
    {
        // Reservas de mesa e estadias não se remarcam online: cancela-se e reserva-se de novo.
        if ($this->booking->cannotReschedule()) {
            return;
        }

        $this->rescheduling = true;
        $this->justRescheduled = false;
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
            ->withTravel((int) $this->booking->travel_minutes)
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
        $this->authorizeCustomer();

        if ($this->booking->cannotReschedule()) {
            $this->addError('reschedule', 'Para mudar uma reserva, cancele-a e faça outra.');

            return;
        }

        if (! $this->newDate || ! $this->newTime) {
            $this->addError('reschedule', 'Escolha o novo dia e hora.');

            return;
        }

        $this->booking = $action->handle($this->booking, CarbonImmutable::parse("{$this->newDate} {$this->newTime}"));
        $this->rescheduling = false;
        $this->justRescheduled = true;
        $this->afterCustomerChange();
    }

    // ── Reclamação privada (REGRAS.md §12) ──────────────────────────

    public function canReview(): bool
    {
        return HandleReview::canReview($this->booking);
    }

    public function submitReview(HandleReview $action): void
    {
        $this->authorizeCustomer();
        $action->submit($this->booking, $this->reviewRating, $this->reviewComment);

        $this->booking->load('review');
        $this->reviewComment = '';
    }

    public function canComplain(): bool
    {
        return HandleComplaint::canComplain($this->booking);
    }

    public function submitComplaint(HandleComplaint $action): void
    {
        $this->authorizeCustomer();
        $action->submit($this->booking, $this->complaintAbout, $this->complaintBody);

        $this->booking->load('complaint');
        $this->complaining = false;
        $this->complaintBody = '';
    }
}
