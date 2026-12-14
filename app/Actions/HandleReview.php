<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Review;
use App\Support\Alerts;
use App\Support\ContentFilter;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Avaliações públicas:
 * - só quem foi atendido (marcação concluída) avalia, uma vez por marcação, até 30 dias depois;
 * - 1 a 5 estrelas e um comentário opcional; aparecem na página do negócio e no Explorar;
 * - o dono não apaga nem muda: pode responder publicamente, uma vez (e corrigir a resposta).
 */
class HandleReview
{
    public const DAYS_TO_REVIEW = 30;

    public const MAX_LENGTH = 500;

    public static function deadline(Booking $booking): CarbonInterface
    {
        return $booking->ends_at->copy()->addDays(self::DAYS_TO_REVIEW);
    }

    public static function canReview(Booking $booking): bool
    {
        return $booking->status === BookingStatus::Completed
            && now()->lte(self::deadline($booking))
            && ! $booking->review()->exists();
    }

    public function submit(Booking $booking, int $rating, ?string $comment): Review
    {
        $comment = trim((string) $comment) ?: null;

        if ($booking->status !== BookingStatus::Completed) {
            throw ValidationException::withMessages(['rating' => 'Só pode avaliar depois de ser atendido.']);
        }

        if (now()->gt(self::deadline($booking))) {
            throw ValidationException::withMessages(['rating' => 'Já passaram mais de '.self::DAYS_TO_REVIEW.' dias.']);
        }

        if ($booking->review()->exists()) {
            throw ValidationException::withMessages(['rating' => 'Já avaliou esta marcação.']);
        }

        if ($rating < 1 || $rating > 5) {
            throw ValidationException::withMessages(['rating' => 'Escolha de 1 a 5 estrelas.']);
        }

        if (! ContentFilter::isClean($comment)) {
            throw ValidationException::withMessages(['reviewComment' => ContentFilter::MESSAGE]);
        }

        if ($comment !== null && mb_strlen($comment) > self::MAX_LENGTH) {
            throw ValidationException::withMessages(['reviewComment' => 'O comentário pode ter até '.self::MAX_LENGTH.' caracteres.']);
        }

        $review = $booking->review()->create([
            'business_id' => $booking->business_id,
            'customer_id' => $booking->customer_id,
            'rating' => $rating,
            'comment' => $comment,
        ]);

        Alerts::reviewReceived($review->load(['business.owner', 'customer']));

        return $review;
    }

    /** Resposta pública do dono (pode corrigi-la; vazia apaga a resposta). */
    public function reply(Review $review, ?string $reply): Review
    {
        $reply = trim((string) $reply) ?: null;

        if (! ContentFilter::isClean($reply)) {
            throw ValidationException::withMessages(['reply' => ContentFilter::MESSAGE]);
        }

        if ($reply !== null && mb_strlen($reply) > self::MAX_LENGTH) {
            throw ValidationException::withMessages(['reply' => 'A resposta pode ter até '.self::MAX_LENGTH.' caracteres.']);
        }

        $hadReply = filled($review->reply);
        $review->update(['reply' => $reply, 'replied_at' => $reply ? now() : null]);

        // Só na primeira resposta (corrigir o texto não volta a avisar).
        if ($reply && ! $hadReply) {
            Alerts::reviewReplied($review->load(['business', 'booking.user']));
        }

        return $review;
    }
}
