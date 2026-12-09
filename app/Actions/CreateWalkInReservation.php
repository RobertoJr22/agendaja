<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Notifications\BookingConfirmed;
use App\Services\TableAvailability;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reserva de mesa feita pelo dono (o cliente ligou, escreveu ou chegou sem reserva).
 *
 * O dono pode reservar fora das regras online (horário, grupo máximo, zonas
 * "só por telefone"); só não pode pôr dois grupos na mesma mesa à mesma hora.
 */
class CreateWalkInReservation
{
    /**
     * @param  array{name: string, phone: string, email?: ?string, notes?: ?string}  $customerData
     * @param  ?int  $spotId  mesa escolhida pelo dono; null = a mais pequena livre onde o grupo cabe
     */
    public function handle(Business $business, int $people, CarbonImmutable $startsAt, array $customerData, ?int $spotId = null): Booking
    {
        if ($people < 1) {
            throw ValidationException::withMessages(['wiParty' => 'Indique quantas pessoas são.']);
        }

        $startsAt = $startsAt->second(0);

        $booking = DB::transaction(function () use ($business, $people, $startsAt, $customerData, $spotId) {
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);
            $availability = new TableAvailability($business);
            $free = $availability->freeSpotsAt($startsAt, $people);

            if ($spotId !== null) {
                $spot = $free->firstWhere('id', $spotId);

                if (! $spot) {
                    throw ValidationException::withMessages(['wiSpot' => 'Essa '.$business->spotWord().' não está livre a essa hora.']);
                }
            } else {
                $spot = $free->first(fn ($s) => $s->fits($people));

                if (! $spot) {
                    throw ValidationException::withMessages(['wiSpot' => 'Não há '.$business->spotWord().' livre para '.$people.' pessoas a essa hora. Escolha uma à mão ou outra hora.']);
                }
            }

            $customer = $business->customers()->firstOrNew(['phone' => CreateBooking::normalizePhone($customerData['phone'])]);
            $customer->name = $customerData['name'];
            $customer->email = ($customerData['email'] ?? null) ?: $customer->email;
            $customer->save();

            $endsAt = $startsAt->addMinutes($availability->duration());

            return $business->bookings()->create([
                'customer_id' => $customer->id,
                'party_size' => $people,
                'spot_id' => $spot->id,
                'zone_id' => $spot->zone_id,
                'zone_requested' => $spotId !== null,
                'code' => CreateBooking::uniqueCode(),
                'manage_token' => Str::random(48),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'occupied_until' => $endsAt,
                'status' => BookingStatus::Confirmed,
                'is_walk_in' => true,
                'notes' => ($customerData['notes'] ?? null) ?: null,
                'total_price' => 0,
            ]);
        });

        // Se o cliente deu email, recebe a confirmação com o link para gerir a reserva.
        $booking->load(['business', 'customer', 'spot', 'zone']);
        Notify::send($booking->customer, new BookingConfirmed($booking));

        return $booking;
    }
}
