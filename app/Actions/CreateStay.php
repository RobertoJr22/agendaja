<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Notifications\NewBookingForOwner;
use App\Services\StayAvailability;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Estadia reservada pelo cliente na página pública (docs/PLANO-NEGOCIOS.md, Fase C).
 *
 * Numa transação com o negócio bloqueado, para que duas pessoas nunca fiquem
 * com a mesma unidade nas mesmas noites. O preço (noites × preço do tipo) fica
 * guardado na reserva; paga-se no local.
 */
class CreateStay
{
    /**
     * @param  array{name: string, phone: string, email: ?string, notes?: ?string}  $customerData
     */
    public function handle(Business $business, int $typeId, CarbonImmutable $in, CarbonImmutable $out, int $guests, array $customerData, bool $rulesAccepted, ?User $user = null): Booking
    {
        if ($user && ! $user->isClient()) {
            throw ValidationException::withMessages(['account' => 'Está a usar uma conta Empresa. Para reservar, entre com uma conta Cliente.']);
        }

        if (! $business->takesStays()) {
            throw ValidationException::withMessages(['dates' => 'Este negócio não está a aceitar reservas online. Fale com eles por WhatsApp ou chamada.']);
        }

        if (! $rulesAccepted) {
            throw ValidationException::withMessages(['rules' => 'Tem de aceitar as regras do negócio para reservar.']);
        }

        $type = $business->unitTypes()->active()->whereNotNull('price')->find($typeId);

        if (! $type) {
            throw ValidationException::withMessages(['unitType' => 'Escolha um tipo.']);
        }

        if ($guests < 1 || $guests > $type->max_guests) {
            throw ValidationException::withMessages(['guests' => $type->name.' é para '.$type->guestsLabel().'.']);
        }

        $availability = new StayAvailability($business);
        [$from, $to, $nights] = $availability->range($in, $out);
        $availability->validate($from, $to, $nights);

        $phone = CreateBooking::normalizePhone($customerData['phone']);

        $booking = DB::transaction(function () use ($business, $type, $from, $to, $nights, $guests, $customerData, $phone, $user) {
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);
            $availability = new StayAvailability($business);

            $customer = $business->customers()->firstOrNew(['phone' => $phone]);

            if ($customer->is_blocked) {
                throw ValidationException::withMessages([
                    'phone' => 'Não é possível reservar online com este número. Por favor contacte o negócio.',
                ]);
            }

            $customer->fill(['name' => $customerData['name'], 'email' => $customerData['email'] ?? null])->save();

            $active = $customer->bookings()
                ->where('status', BookingStatus::Confirmed)
                ->where('ends_at', '>=', now())
                ->count();

            if ($active >= $business->max_active_bookings_per_phone) {
                throw ValidationException::withMessages([
                    'phone' => "Já tem {$active} reserva(s) ativa(s), o máximo permitido. Cancele uma ou contacte o negócio.",
                ]);
            }

            $unit = $availability->freeUnits($type, $from, $to)->first();

            if (! $unit) {
                throw ValidationException::withMessages([
                    'unitType' => 'Já não há '.$type->name.' livre nestas datas. Escolha outro tipo ou outras datas.',
                ]);
            }

            [$startsAt, $endsAt] = $availability->moments($from, $to);

            return $business->bookings()->create([
                'customer_id' => $customer->id,
                'user_id' => $user?->id,
                'unit_type_id' => $type->id,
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
                'notes' => ($customerData['notes'] ?? null) ?: null,
                'rules_accepted_at' => now(),
                'total_price' => (float) $type->price * $nights,
            ]);
        });

        $booking->load(['business.owner', 'customer', 'items', 'unit', 'unitType']);
        Notify::send($booking->customer, new BookingConfirmed($booking));
        Notify::send($booking->business->owner, new NewBookingForOwner($booking));

        return $booking;
    }
}
