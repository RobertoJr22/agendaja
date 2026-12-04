<?php

namespace App\Actions;

use App\Models\Booking;
use App\Models\Business;
use App\Notifications\BookingRescheduled;
use App\Services\Availability;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Remarcação pelo cliente, até ao prazo de cancelamento (REGRAS.md §6).
 * A marcação mantém o código e o link; só muda o horário.
 */
class RescheduleBooking
{
    public function handle(Booking $booking, CarbonImmutable $newStart): Booking
    {
        if (! (new ManageBooking)->customerCanChange($booking)) {
            throw ValidationException::withMessages(['reschedule' => 'Já passou o prazo para remarcar online. Por favor contacte o negócio.']);
        }

        $newStart = $newStart->second(0);
        $duration = (int) $booking->items()->sum('duration_minutes');
        $previous = ucfirst($booking->starts_at->translatedFormat('l, j \d\e F')).' às '.$booking->starts_at->format('H:i');

        DB::transaction(function () use ($booking, $newStart, $duration) {
            $business = Business::query()->lockForUpdate()->findOrFail($booking->business_id);

            if (! (new Availability($business))->isAvailable($newStart, $duration, ignoreBookingId: $booking->id)) {
                throw ValidationException::withMessages(['reschedule' => 'Este horário já não está livre. Escolha outro.']);
            }

            $booking->update([
                'starts_at' => $newStart,
                'ends_at' => $newStart->addMinutes($duration),
                'occupied_until' => $newStart->addMinutes($duration + $business->buffer_minutes),
                'reminder_sent_at' => null,
            ]);
        });

        $booking->refresh()->load(['business.owner', 'customer']);
        Notify::send($booking->customer, new BookingRescheduled($booking, $previous));
        Notify::send($booking->business->owner, new BookingRescheduled($booking, $previous, forOwner: true));

        return $booking;
    }
}
