<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Notifications\BookingConfirmed;
use App\Services\Availability;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Marcação registada pelo dono (ao balcão ou por telefone) — REGRAS.md §9.
 *
 * Diferenças para a marcação online: sem antecedência mínima, sem limite de
 * marcações ativas, cliente bloqueado pode ser atendido, email opcional e
 * pode ser fora do horário. Continua proibido sobrepor outra marcação do
 * mesmo funcionário. Sem funcionário indicado, fica com o menos ocupado.
 */
class CreateWalkInBooking
{
    /**
     * @param  array<int>  $serviceIds
     * @param  array{name: string, phone: string, email?: ?string, notes?: ?string}  $customerData
     */
    public function handle(Business $business, array $serviceIds, CarbonImmutable $startsAt, array $customerData, ?int $staffId = null): Booking
    {
        $services = $business->services()->whereIn('id', $serviceIds)->get();

        if ($services->isEmpty() || $services->count() !== count(array_unique($serviceIds))) {
            throw ValidationException::withMessages(['services' => 'Escolha pelo menos um serviço.']);
        }

        $duration = (int) $services->sum('duration_minutes');
        $startsAt = $startsAt->second(0);
        $endsAt = $startsAt->addMinutes($duration);
        $occupiedUntil = $endsAt->addMinutes($business->buffer_minutes);

        $booking = DB::transaction(function () use ($business, $services, $startsAt, $endsAt, $occupiedUntil, $customerData, $staffId) {
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);
            $availability = new Availability($business);

            if ($staffId !== null) {
                $candidates = $business->staffMembers()->active()->whereKey($staffId)->get();

                if ($candidates->isEmpty()) {
                    throw ValidationException::withMessages(['staff' => 'Escolha um profissional ativo da equipa.']);
                }
            } else {
                // O dono pode pôr qualquer profissional a fazer o serviço; prefere quem o faz habitualmente.
                $candidates = $business->eligibleStaff($services->pluck('id')->all());
                $candidates = $candidates->isNotEmpty() ? $candidates : $business->eligibleStaff();
            }

            $free = $candidates->reject(fn ($member) => $availability->conflictsWithBookings($startsAt, $occupiedUntil, member: $member))->values();

            if ($free->isEmpty()) {
                throw ValidationException::withMessages(['slot' => $staffId !== null
                    ? $candidates->first()->name.' já tem uma marcação nesse horário.'
                    : 'Não há nenhum profissional livre nesse horário.']);
            }

            $customer = $business->customers()->firstOrNew(['phone' => CreateBooking::normalizePhone($customerData['phone'])]);
            $customer->name = $customerData['name'];
            $customer->email = ($customerData['email'] ?? null) ?: $customer->email;
            $customer->save();

            $booking = $business->bookings()->create([
                'customer_id' => $customer->id,
                'staff_member_id' => $availability->pickLeastBusy($free, $startsAt)->id,
                'staff_requested' => $staffId !== null,
                'code' => CreateBooking::uniqueCode(),
                'manage_token' => Str::random(48),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'occupied_until' => $occupiedUntil,
                'status' => BookingStatus::Confirmed,
                'is_walk_in' => true,
                'notes' => ($customerData['notes'] ?? null) ?: null,
                'total_price' => $services->sum('price'),
            ]);

            $booking->items()->createMany($services->map(fn ($s) => [
                'service_id' => $s->id,
                'name' => $s->name,
                'duration_minutes' => $s->duration_minutes,
                'price' => $s->price,
            ])->all());

            return $booking;
        });

        // Se o cliente deu email, recebe a confirmação com o link para gerir a marcação.
        $booking->load(['business', 'customer', 'items']);
        Notify::send($booking->customer->email ? $booking->customer : null, new BookingConfirmed($booking));

        return $booking;
    }
}
