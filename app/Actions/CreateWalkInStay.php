<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Notifications\BookingConfirmed;
use App\Services\StayAvailability;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Estadia registada pelo dono (o cliente ligou, escreveu ou chegou ao balcão).
 *
 * O dono pode reservar fora das regras online (estadia mínima, reservas desligadas,
 * mais hóspedes); só não pode pôr duas estadias na mesma unidade nas mesmas noites.
 */
class CreateWalkInStay
{
    /**
     * @param  array{name: string, phone: string, email?: ?string, notes?: ?string}  $customerData
     * @param  ?int  $unitId  unidade escolhida; null = a primeira livre onde cabem
     */
    public function handle(Business $business, CarbonImmutable $in, CarbonImmutable $out, int $guests, array $customerData, ?int $unitId = null): Booking
    {
        $availability = new StayAvailability($business);
        [$from, $to, $nights] = $availability->range($in, $out);

        if ($nights < 1) {
            throw ValidationException::withMessages(['wiOut' => $business->chargesPerDay()
                ? 'O último dia não pode ser antes do primeiro.'
                : 'A saída tem de ser depois da entrada.']);
        }

        if ($guests < 1) {
            throw ValidationException::withMessages(['wiGuests' => 'Indique quantas pessoas são.']);
        }

        $booking = DB::transaction(function () use ($business, $from, $to, $nights, $guests, $customerData, $unitId) {
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);
            $availability = new StayAvailability($business);
            $free = $availability->freeUnitsAny($availability->quote('day', $from, $business->chargesPerDay() ? $to->subDay() : $to), $guests);
            $word = $business->stayWords()['unit'];

            $unit = $unitId !== null
                ? $free->firstWhere('id', $unitId)
                : $free->first(fn ($u) => $u->type->max_guests >= $guests);

            if (! $unit) {
                throw ValidationException::withMessages(['wiUnit' => $unitId !== null
                    ? 'Esse '.$word.' não está livre nessas datas.'
                    : 'Não há '.$word.' livre para '.$guests.' pessoas nessas datas. Escolha à mão ou outras datas.']);
            }

            $customer = $business->customers()->firstOrNew(['phone' => CreateBooking::normalizePhone($customerData['phone'])]);
            $customer->name = $customerData['name'];
            $customer->email = ($customerData['email'] ?? null) ?: $customer->email;
            $customer->save();

            [$startsAt, $endsAt] = $availability->moments($from, $to);

            return $business->bookings()->create([
                'customer_id' => $customer->id,
                'unit_type_id' => $unit->unit_type_id,
                'unit_id' => $unit->id,
                'guests' => $guests,
                'stay_from' => $from,
                'stay_to' => $to,
                'nights' => $nights,
                'code' => CreateBooking::uniqueCode(),
                'manage_token' => Str::random(48),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'occupied_until' => $endsAt,
                'status' => BookingStatus::Confirmed,
                'is_walk_in' => true,
                'notes' => ($customerData['notes'] ?? null) ?: null,
                'total_price' => (float) $unit->type->price * $nights,
            ]);
        });

        // Se o cliente deu email, recebe a confirmação com o link para gerir a reserva.
        $booking->load(['business', 'customer', 'unit', 'unitType']);
        Notify::send($booking->customer, new BookingConfirmed($booking));

        return $booking;
    }
}
