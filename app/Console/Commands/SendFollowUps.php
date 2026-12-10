<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Notifications\RebookNudge;
use App\Notifications\ReviewRequested;
use App\Notifications\WeeklySummary;
use App\Support\Notify;
use Illuminate\Console\Command;

/**
 * Avisos que trazem os clientes de volta (cada um só uma vez):
 * - reviews:  "Como correu?" umas horas depois do atendimento (até 3 dias depois);
 * - rebook:   "Está na altura de voltar?", X dias depois da última visita (se o dono ligou);
 * - weekly:   resumo da semana passada para o dono (à segunda).
 */
class SendFollowUps extends Command
{
    protected $signature = 'bookings:send-follow-ups {what : reviews, rebook ou weekly}';

    protected $description = 'Pedidos de avaliação, lembretes para voltar e o resumo semanal do dono';

    /** Espera depois do atendimento antes de pedir a avaliação. */
    public const REVIEW_AFTER_HOURS = 2;

    public function handle(): int
    {
        $sent = match ($this->argument('what')) {
            'reviews' => $this->reviews(),
            'rebook' => $this->rebook(),
            'weekly' => $this->weekly(),
            default => null,
        };

        if ($sent === null) {
            $this->error('Use: reviews, rebook ou weekly.');

            return self::INVALID;
        }

        $this->info("Enviados: {$sent}.");

        return self::SUCCESS;
    }

    private function reviews(): int
    {
        $sent = 0;

        Booking::query()
            ->with(['business', 'customer'])
            ->where('status', BookingStatus::Completed)
            ->whereNull('review_requested_at')
            ->whereDoesntHave('review')
            ->whereBetween('ends_at', [now()->subDays(3), now()->subHours(self::REVIEW_AFTER_HOURS)])
            ->each(function (Booking $booking) use (&$sent) {
                $booking->update(['review_requested_at' => now()]);
                Notify::send($booking->customer, new ReviewRequested($booking));
                $sent++;
            });

        return $sent;
    }

    private function rebook(): int
    {
        $sent = 0;

        Business::query()->whereNotNull('rebook_days')->where('rebook_days', '>', 0)->each(function (Business $business) use (&$sent) {
            $days = (int) $business->rebook_days;

            // A última visita de cada cliente, se foi há $days dias (com uma semana de margem).
            $business->bookings()
                ->with(['business', 'customer'])
                ->where('status', BookingStatus::Completed)
                ->whereNull('rebook_nudged_at')
                ->whereBetween('ends_at', [now()->subDays($days + 7), now()->subDays($days)])
                ->each(function (Booking $booking) use (&$sent) {
                    $later = Booking::query()
                        ->where('customer_id', $booking->customer_id)
                        ->whereKeyNot($booking->id)
                        ->where('starts_at', '>', $booking->starts_at)
                        ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])
                        ->exists();

                    $booking->update(['rebook_nudged_at' => now()]);

                    // Já voltou ou já tem marcação: não incomoda.
                    if (! $later && ! $booking->customer?->is_blocked) {
                        Notify::send($booking->customer, new RebookNudge($booking));
                        $sent++;
                    }
                });
        });

        return $sent;
    }

    private function weekly(): int
    {
        $sent = 0;
        $from = now()->subWeek()->startOfWeek();
        $to = $from->copy()->endOfWeek();

        Business::query()->where('weekly_summary', true)->where('mode', '!=', 'contacto')->with('owner')->each(function (Business $business) use ($from, $to, &$sent) {
            $week = $business->bookings()->whereBetween('starts_at', [$from, $to]);
            $bookings = (clone $week)->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::NoShow])->count();

            if ($bookings === 0) {
                return; // Semana vazia: não manda nada.
            }

            $reviews = $business->reviews()->whereBetween('created_at', [$from, $to]);

            Notify::send($business->owner, new WeeklySummary([
                'business' => $business->name,
                'bookings' => $bookings,
                'completed' => (clone $week)->where('status', BookingStatus::Completed)->count(),
                'no_shows' => (clone $week)->where('status', BookingStatus::NoShow)->count(),
                'received' => (float) (clone $week)->where('status', BookingStatus::Completed)->sum('amount_paid'),
                'reviews' => (clone $reviews)->count(),
                'rating' => (clone $reviews)->avg('rating') !== null ? round((float) (clone $reviews)->avg('rating'), 1) : null,
                'link' => route('dashboard'),
            ]));
            $sent++;
        });

        return $sent;
    }
}
