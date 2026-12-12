<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Business;
use App\Notifications\DepositNotice;
use App\Support\ImageUpload;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Sinal para confirmar a marcação, com comprovativo.
 *
 * O cliente paga por transferência ou Multicaixa Express diretamente para a conta
 * do negócio e envia a foto ou o PDF do comprovativo. O dono confirma («Sinal recebido»)
 * ou recusa («Não recebi»). Sem comprovativo dentro do prazo, a marcação é cancelada
 * e a vaga fica livre. O AgendaJá nunca toca no dinheiro.
 *
 * Estados (bookings.deposit_status):
 *  awaiting  → falta pagar e enviar o comprovativo (até deposit_due_at)
 *  sent      → comprovativo enviado, o dono ainda não confirmou
 *  received  → o dono confirmou; é descontado no valor final
 *  to_refund → cancelada dentro do prazo (ou pelo dono): o dono tem de devolver
 *  refunded  → o dono devolveu
 *  kept      → o cliente faltou: o negócio fica com o sinal
 *  expired   → não enviou o comprovativo a tempo (marcação cancelada)
 *  rejected  → o dono não recebeu o dinheiro (marcação cancelada)
 *  void      → cancelada antes de pagar (não há nada a devolver)
 */
class HandleDeposit
{
    /** Campos a juntar a uma marcação nova (vazio = o negócio não pede sinal). */
    public static function fieldsFor(Business $business, float $total, CarbonInterface $startsAt): array
    {
        $amount = $business->depositFor($total);

        if ($amount === null) {
            return [];
        }

        // O prazo nunca passa da hora marcada.
        $due = CarbonImmutable::now()->addHours(max(1, (int) $business->deposit_hours))->second(0);
        $due = $due->gt($startsAt) ? CarbonImmutable::parse($startsAt) : $due;

        return ['deposit_amount' => $amount, 'deposit_status' => 'awaiting', 'deposit_due_at' => $due];
    }

    /** O cliente envia (ou troca) o comprovativo: foto ou PDF. */
    public function sendProof(Booking $booking, UploadedFile $file): Booking
    {
        if ($booking->status !== BookingStatus::Confirmed || ! $booking->depositPending()) {
            throw ValidationException::withMessages(['proof' => 'Esta marcação já não está à espera do sinal.']);
        }

        // Fotos ficam mais leves (e sem dados escondidos); PDFs ficam como vieram.
        try {
            $path = str_starts_with((string) $file->getMimeType(), 'image/')
                ? ImageUpload::store($file, 'comprovativos', 1600, disk: 'local')
                : $file->store('comprovativos', 'local');
        } catch (\RuntimeException) {
            $path = $file->store('comprovativos', 'local');
        }

        if ($booking->deposit_proof_path) {
            Storage::disk('local')->delete($booking->deposit_proof_path);
        }

        $first = $booking->deposit_status === 'awaiting';

        $booking->update(['deposit_proof_path' => $path, 'deposit_status' => 'sent', 'deposit_sent_at' => now()]);

        if ($first) {
            Notify::send($booking->business->owner, new DepositNotice($booking, 'sent'));
        }

        return $booking;
    }

    /** O dono confirma que o dinheiro chegou. */
    public function accept(Booking $booking): Booking
    {
        if ($booking->status !== BookingStatus::Confirmed || ! $booking->depositPending()) {
            throw ValidationException::withMessages(['deposit' => 'Esta marcação não está à espera do sinal.']);
        }

        $booking->update(['deposit_status' => 'received', 'deposit_received_at' => now()]);

        // Estadias: o sinal fica apontado como um pagamento e desconta no aluguer.
        if ($booking->isStay()) {
            $booking->payments()->create(['kind' => 'deposit', 'amount' => $booking->deposit_amount, 'method' => PaymentMethod::Transfer]);
            $booking->update(['amount_paid' => (float) $booking->payments()->sum('amount')]);
            $booking->unsetRelation('payments');
        }

        Notify::send($booking->customer, new DepositNotice($booking, 'received'));

        return $booking;
    }

    /** O dono não recebeu o dinheiro: a marcação é cancelada e a vaga fica livre. */
    public function reject(Booking $booking): Booking
    {
        if ($booking->status !== BookingStatus::Confirmed || ! $booking->depositPending()) {
            throw ValidationException::withMessages(['deposit' => 'Esta marcação não está à espera do sinal.']);
        }

        $this->cancel($booking, Party::Owner, 'rejected');
        Notify::send($booking->customer, new DepositNotice($booking, 'rejected'));

        return $booking;
    }

    /** O cliente diz para onde devolver o sinal (IBAN ou número Multicaixa Express). */
    public function setRefundTo(Booking $booking, string $to): Booking
    {
        if ($booking->deposit_status !== 'to_refund') {
            throw ValidationException::withMessages(['refundTo' => 'Não há sinal por devolver.']);
        }

        $to = trim(preg_replace('/\s+/', ' ', $to));

        if (mb_strlen($to) < 9) {
            throw ValidationException::withMessages(['refundTo' => 'Indique o IBAN ou o número Multicaixa Express.']);
        }

        $booking->update(['deposit_refund_to' => mb_substr($to, 0, 60)]);
        Notify::send($booking->business->owner, new DepositNotice($booking, 'refund_to'));

        return $booking;
    }

    /** O dono já devolveu o sinal. */
    public function refunded(Booking $booking): Booking
    {
        if ($booking->deposit_status !== 'to_refund') {
            throw ValidationException::withMessages(['deposit' => 'Não há sinal por devolver.']);
        }

        $booking->update(['deposit_status' => 'refunded']);

        if ($booking->isStay()) {
            $booking->payments()->where('kind', 'deposit')->delete();
            $booking->update(['amount_paid' => (float) $booking->payments()->sum('amount')]);
            $booking->unsetRelation('payments');
        }

        Notify::send($booking->customer, new DepositNotice($booking, 'refunded'));

        return $booking;
    }

    /**
     * Depois de cancelar (pelo cliente dentro do prazo, ou pelo dono): se já pagou,
     * o sinal tem de ser devolvido; se ainda não pagou, não há nada a fazer.
     */
    public function afterCancel(Booking $booking): void
    {
        match ($booking->deposit_status) {
            'awaiting' => $booking->update(['deposit_status' => 'void']),
            'sent', 'received' => $booking->update(['deposit_status' => 'to_refund']),
            default => null,
        };
    }

    /** O cliente faltou: o negócio fica com o sinal. */
    public function afterNoShow(Booking $booking): void
    {
        match ($booking->deposit_status) {
            'awaiting' => $booking->update(['deposit_status' => 'void']),
            'sent', 'received' => $booking->update(['deposit_status' => 'kept']),
            default => null,
        };
    }

    /** Marcações sem comprovativo depois do prazo: são canceladas e a vaga fica livre. */
    public function expireOverdue(): int
    {
        $count = 0;

        Booking::query()
            ->where('deposit_status', 'awaiting')
            ->where('deposit_due_at', '<=', now())
            ->where('status', BookingStatus::Confirmed)
            ->with(['business.owner', 'customer', 'user'])
            ->each(function (Booking $booking) use (&$count) {
                $this->cancel($booking, Party::Customer, 'expired');
                Notify::send($booking->customer, new DepositNotice($booking, 'expired'));
                Notify::send($booking->business->owner, new DepositNotice($booking, 'expired'));
                $count++;
            });

        return $count;
    }

    /** Cancela a marcação (e as do grupo) e liberta a vaga. */
    private function cancel(Booking $booking, Party $by, string $depositStatus): void
    {
        $values = ['status' => BookingStatus::Cancelled, 'cancelled_by' => $by, 'cancelled_at' => now()];

        $booking->update($values + ['deposit_status' => $depositStatus]);

        $booking->groupMates()->where('status', BookingStatus::Confirmed)->each(fn (Booking $mate) => $mate->update($values));

        app(PublishDeal::class)->fromCancellation($booking);
    }
}
