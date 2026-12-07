<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\BookingReminder;
use App\Notifications\BookingReminderSoon;
use App\Support\Notify;
use Illuminate\Console\Command;

/**
 * Lembretes das marcações (cada um só uma vez por marcação):
 * - na véspera, por email e SMS/WhatsApp;
 * - umas horas antes, só por SMS/WhatsApp.
 */
class SendBookingReminders extends Command
{
    protected $signature = 'bookings:send-reminders';

    protected $description = 'Envia os lembretes da véspera e os de umas horas antes';

    public function handle(): int
    {
        $eve = 0;
        $soon = 0;

        Booking::query()
            ->with(['business', 'customer', 'items'])
            ->where('status', BookingStatus::Confirmed)
            ->whereNull('reminder_sent_at')
            ->whereBetween('starts_at', [now()->addDay()->startOfDay(), now()->addDay()->endOfDay()])
            ->each(function (Booking $booking) use (&$eve) {
                Notify::send($booking->customer, new BookingReminder($booking));
                $booking->update(['reminder_sent_at' => now()]);
                $eve++;
            });

        // Umas horas antes; não para quem marcou há pouco (já tem tudo fresco na memória).
        $hours = BookingReminderSoon::HOURS_BEFORE;

        Booking::query()
            ->with(['business', 'customer', 'items'])
            ->where('status', BookingStatus::Confirmed)
            ->whereNull('reminder_soon_sent_at')
            ->whereBetween('starts_at', [now(), now()->addHours($hours)])
            ->where('created_at', '<=', now()->subHours($hours))
            ->each(function (Booking $booking) use (&$soon) {
                Notify::send($booking->customer, new BookingReminderSoon($booking));
                $booking->update(['reminder_soon_sent_at' => now()]);
                $soon++;
            });

        $this->info("Lembretes da véspera: {$eve}. Lembretes de hoje: {$soon}.");

        return self::SUCCESS;
    }
}
