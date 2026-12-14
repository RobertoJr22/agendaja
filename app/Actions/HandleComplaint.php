<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\ComplaintAbout;
use App\Enums\ComplaintStatus;
use App\Models\Booking;
use App\Models\Complaint;
use App\Notifications\ComplaintReplied;
use App\Notifications\NewComplaintForOwner;
use App\Support\ContentFilter;
use App\Support\Notify;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Reclamações privadas (REGRAS.md §12):
 * - o cliente reclama no link privado, depois de a marcação estar concluída, até 7 dias depois;
 * - uma reclamação por marcação, sobre o serviço, o profissional ou os dois;
 * - só o dono vê; responde e o cliente recebe a resposta por email.
 */
class HandleComplaint
{
    public const DAYS_TO_COMPLAIN = 7;

    public const MIN_LENGTH = 10;

    public const MAX_LENGTH = 1000;

    /** Último momento em que o cliente ainda pode reclamar. */
    public static function deadline(Booking $booking): CarbonInterface
    {
        return $booking->ends_at->copy()->addDays(self::DAYS_TO_COMPLAIN);
    }

    public static function canComplain(Booking $booking): bool
    {
        return $booking->status === BookingStatus::Completed
            && now()->lte(self::deadline($booking))
            && ! $booking->complaint()->exists();
    }

    public function submit(Booking $booking, string $about, string $body): Complaint
    {
        $body = trim($body);
        $aboutEnum = ComplaintAbout::tryFrom($about);

        if ($booking->status !== BookingStatus::Completed) {
            throw ValidationException::withMessages(['complaint' => 'Só é possível reclamar depois de a marcação estar concluída.']);
        }

        if (now()->gt(self::deadline($booking))) {
            throw ValidationException::withMessages(['complaint' => 'Já passaram mais de '.self::DAYS_TO_COMPLAIN.' dias desde a marcação.']);
        }

        if ($booking->complaint()->exists()) {
            throw ValidationException::withMessages(['complaint' => 'Já fez uma reclamação sobre esta marcação.']);
        }

        if (! $aboutEnum || ($aboutEnum->involvesStaff() && ! $booking->staff_member_id)) {
            throw ValidationException::withMessages(['complaintAbout' => 'Escolha do que se quer queixar.']);
        }

        if (! ContentFilter::isClean($body)) {
            throw ValidationException::withMessages(['complaintBody' => ContentFilter::MESSAGE]);
        }

        if (mb_strlen($body) < self::MIN_LENGTH || mb_strlen($body) > self::MAX_LENGTH) {
            throw ValidationException::withMessages(['complaintBody' => 'Descreva o que aconteceu (entre '.self::MIN_LENGTH.' e '.self::MAX_LENGTH.' caracteres).']);
        }

        $complaint = new Complaint([
            'booking_id' => $booking->id,
            'staff_member_id' => $booking->staff_member_id,
            'about' => $aboutEnum,
            'body' => $body,
        ]);
        $complaint->business_id = $booking->business_id;
        $complaint->save();

        Notify::send($booking->business->owner, new NewComplaintForOwner($complaint));

        return $complaint;
    }

    public function reply(Complaint $complaint, string $reply, bool $resolve): Complaint
    {
        $reply = trim($reply);

        if (! ContentFilter::isClean($reply)) {
            throw ValidationException::withMessages(['reply' => ContentFilter::MESSAGE]);
        }

        if (mb_strlen($reply) < 2 || mb_strlen($reply) > self::MAX_LENGTH) {
            throw ValidationException::withMessages(['reply' => 'Escreva a resposta (até '.self::MAX_LENGTH.' caracteres).']);
        }

        $complaint->update([
            'reply' => $reply,
            'replied_at' => now(),
        ] + ($resolve ? ['status' => ComplaintStatus::Resolved, 'resolved_at' => now()] : []));

        $customer = $complaint->booking->customer;
        Notify::send($customer, new ComplaintReplied($complaint));

        return $complaint;
    }

    public function resolve(Complaint $complaint): void
    {
        $complaint->update(['status' => ComplaintStatus::Resolved, 'resolved_at' => now()]);
    }

    public function reopen(Complaint $complaint): void
    {
        $complaint->update(['status' => ComplaintStatus::Open, 'resolved_at' => null]);
    }
}
