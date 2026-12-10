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
 * Aluguer registado pelo dono (o cliente ligou, escreveu ou chegou ao balcão):
 * por horas, dias (ou noites) ou meses.
 *
 * O dono pode reservar fora das regras online (mínimos, horário, reservas desligadas,
 * mais hóspedes); só não pode pôr dois alugueres na mesma unidade ao mesmo tempo.
 */
class CreateWalkInStay
{
    /**
     * Por dias: $in e $out são as datas. Por meses: $in e $qty meses. Por horas: $in, $time e $qty horas.
     *
     * @param  array{name: string, phone: string, email?: ?string, notes?: ?string}  $customerData
     * @param  ?int  $unitId  unidade escolhida; null = a primeira livre onde cabem
     */
    public function handle(Business $business, CarbonImmutable $in, CarbonImmutable $out, int $guests, array $customerData, ?int $unitId = null, string $period = 'day', int $qty = 0, ?string $time = null): Booking
    {
        $quote = (new StayAvailability($business))->quote($period, $in, $out, $qty, $time);

        if ($quote['qty'] < 1) {
            throw ValidationException::withMessages(['wiOut' => match ($quote['period']) {
                'hour' => 'Indique quantas horas.',
                'month' => 'Indique quantos meses.',
                default => $business->chargesPerDay() ? 'O último dia não pode ser antes do primeiro.' : 'A saída tem de ser depois da entrada.',
            }]);
        }

        if ($guests < 1) {
            throw ValidationException::withMessages(['wiGuests' => 'Indique quantas pessoas são.']);
        }

        $booking = DB::transaction(function () use ($business, $quote, $guests, $customerData, $unitId) {
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);
            $free = (new StayAvailability($business))->freeUnitsAny($quote, $guests);
            $word = $business->stayWords()['unit'];
            $when = $quote['period'] === 'hour' ? 'a essa hora' : 'nessas datas';

            $unit = $unitId !== null
                ? $free->firstWhere('id', $unitId)
                : $free->first(fn ($u) => $u->type->max_guests >= $guests && $u->type->priceFor($quote['period']) !== null);

            if (! $unit) {
                throw ValidationException::withMessages(['wiUnit' => $unitId !== null
                    ? 'Esse '.$word.' não está livre '.$when.'.'
                    : 'Não há '.$word.' livre para '.$guests.' pessoas '.$when.'. Escolha à mão ou outra altura.']);
            }

            $customer = $business->customers()->firstOrNew(['phone' => CreateBooking::normalizePhone($customerData['phone'])]);
            $customer->name = $customerData['name'];
            $customer->email = ($customerData['email'] ?? null) ?: $customer->email;
            $customer->save();

            return $business->bookings()->create([
                'customer_id' => $customer->id,
                'unit_type_id' => $unit->unit_type_id,
                'unit_id' => $unit->id,
                'guests' => $guests,
                'stay_from' => $quote['from'],
                'stay_to' => $quote['to'],
                'nights' => $quote['qty'],
                'rent_period' => $quote['period'],
                'code' => CreateBooking::uniqueCode(),
                'manage_token' => Str::random(48),
                'starts_at' => $quote['startsAt'],
                'ends_at' => $quote['endsAt'],
                'occupied_until' => $quote['occupiedUntil'],
                'status' => BookingStatus::Confirmed,
                'is_walk_in' => true,
                'notes' => ($customerData['notes'] ?? null) ?: null,
                'total_price' => (float) ($unit->type->priceFor($quote['period']) ?? 0) * $quote['qty'],
            ]);
        });

        // Se o cliente deu email, recebe a confirmação com o link para gerir a reserva.
        $booking->load(['business', 'customer', 'unit', 'unitType']);
        Notify::send($booking->customer, new BookingConfirmed($booking));

        return $booking;
    }
}
