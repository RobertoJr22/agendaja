<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\BookingReminder;
use App\Support\Notify;
use Illuminate\Console\Command;

/** Envia o lembrete da véspera a quem tem marcação amanhã (uma só vez por marcação). */
class SendBookingReminders extends Command
{
    protected $signature = 'bookings:send-reminders';

    protected $description = 'Envia por email o lembrete das marcações de amanhã';

    public function handle(): int
    {
        $sent = 0;

        Booking::query()
            ->with(['business', 'customer', 'items'])
            ->where('status', BookingStatus::Confirmed)
            ->whereNull('reminder_sent_at')
            ->whereBetween('starts_at', [now()->addDay()->startOfDay(), now()->addDay()->endOfDay()])
            ->each(function (Booking $booking) use (&$sent) {
                if ($booking->customer->email) {
                    Notify::send($booking->customer, new BookingReminder($booking));
                    $sent++;
                }

                $booking->update(['reminder_sent_at' => now()]);
            });

        $this->info("Lembretes enviados: {$sent}");

        return self::SUCCESS;
    }
}
