<?php

namespace App\Actions;

use App\Models\Booking;
use App\Models\Business;
use App\Models\StaffMember;
use App\Notifications\BookingRescheduled;
use App\Services\Availability;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Remarcação pelo cliente, até ao prazo de cancelamento (REGRAS.md §7).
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

            $availability = (new Availability($business))->withTravel((int) $booking->travel_minutes);
            $free = $availability->freeStaffAt($newStart, $duration, self::candidateStaff($booking), $booking->id);

            if ($free->isEmpty()) {
                throw ValidationException::withMessages(['reschedule' => 'Este horário já não está livre. Escolha outro.']);
            }

            $booking->update([
                'staff_member_id' => $free->contains('id', $booking->staff_member_id)
                    ? $booking->staff_member_id
                    : $availability->pickLeastBusy($free, $newStart, $booking->id)->id,
                'starts_at' => $newStart,
                'ends_at' => $newStart->addMinutes($duration),
                'occupied_until' => $availability->occupancy($newStart, $duration)[1],
                'reminder_sent_at' => null,
                'reminder_soon_sent_at' => null,
            ]);
        });

        $booking->refresh()->load(['business.owner', 'customer', 'staffMember']);
        Notify::send($booking->customer, new BookingRescheduled($booking, $previous));
        Notify::send($booking->business->owner, new BookingRescheduled($booking, $previous, forOwner: true));

        return $booking;
    }

    /**
     * Quem pode atender a marcação remarcada: o mesmo funcionário, se o cliente o
     * escolheu; senão, qualquer funcionário ativo que faça os serviços.
     *
     * @return Collection<int, StaffMember>
     */
    public static function candidateStaff(Booking $booking): Collection
    {
        $booking->loadMissing(['items', 'staffMember', 'business']);
        $current = $booking->staffMember;

        if ($booking->staff_requested && $current?->is_active) {
            return collect([$current]);
        }

        $serviceIds = $booking->serviceIds();
        $staff = count($serviceIds) === $booking->items->count()
            ? $booking->business->eligibleStaff($serviceIds)
            : collect();

        // Serviços entretanto apagados: mantém o mesmo funcionário.
        return $staff->isNotEmpty() ? $staff->values() : collect([$current])->filter(fn ($m) => $m?->is_active)->values();
    }
}
