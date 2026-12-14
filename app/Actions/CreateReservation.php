<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Notifications\NewBookingForOwner;
use App\Services\TableAvailability;
use App\Support\Notify;
use App\Support\Promotions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reserva de mesa/lugar feita pelo cliente na página pública (docs/PLANO-NEGOCIOS.md, Fase B).
 *
 * Como nas marcações (CreateBooking): numa transação com o negócio bloqueado,
 * para que dois grupos nunca fiquem com a mesma mesa à mesma hora.
 * A reserva é uma marcação (tabela bookings) com nº de pessoas, zona e lugar, sem preço.
 */
class CreateReservation
{
    /**
     * @param  array{name: string, phone: string, email: ?string, notes?: ?string}  $customerData
     * @param  ?int  $zoneId  zona escolhida pelo cliente; null = "Qualquer uma"
     */
    public function handle(Business $business, int $people, CarbonImmutable $startsAt, array $customerData, bool $rulesAccepted, ?int $zoneId = null, ?User $user = null): Booking
    {
        if ($user && ! $user->isClient()) {
            throw ValidationException::withMessages(['account' => 'Está a usar uma conta Empresa. Para reservar, entre com uma conta Cliente.']);
        }

        if (! $business->takesReservations()) {
            throw ValidationException::withMessages(['party' => 'Este negócio não está a aceitar reservas online. Fale com eles por WhatsApp ou chamada.']);
        }

        if (! $rulesAccepted) {
            throw ValidationException::withMessages(['rules' => 'Tem de aceitar as regras do negócio para reservar.']);
        }

        if ($people < 1) {
            throw ValidationException::withMessages(['party' => 'Indique quantas pessoas são.']);
        }

        if ($people > $business->max_party_online) {
            throw ValidationException::withMessages(['party' => "Para grupos de mais de {$business->max_party_online} pessoas, fale diretamente com o negócio."]);
        }

        $phone = CreateBooking::normalizePhone($customerData['phone']);
        $startsAt = $startsAt->second(0);

        $booking = DB::transaction(function () use ($business, $people, $startsAt, $customerData, $phone, $zoneId, $user) {
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);

            $customer = $business->customers()->firstOrNew(['phone' => $phone]);

            if ($customer->is_blocked) {
                throw ValidationException::withMessages([
                    'phone' => 'Não é possível reservar online com este número. Por favor contacte o negócio.',
                ]);
            }

            $customer->fill(['name' => $customerData['name'], 'email' => $customerData['email'] ?? null])->save();

            $active = $customer->bookings()
                ->where('status', BookingStatus::Confirmed)
                ->where('starts_at', '>=', now())
                ->count();

            if ($active >= $business->max_active_bookings_per_phone) {
                throw ValidationException::withMessages([
                    'phone' => "Já tem {$active} reserva(s) ativa(s), o máximo permitido. Cancele uma ou contacte o negócio.",
                ]);
            }

            $availability = new TableAvailability($business);
            $spot = $availability->pickSpot($startsAt, $people, $zoneId);

            if (! $spot) {
                throw ValidationException::withMessages([
                    'slot' => 'Esta hora acabou de ficar ocupada. Por favor escolha outra.',
                ]);
            }

            $endsAt = $startsAt->addMinutes($availability->duration());

            $booking = $business->bookings()->create([
                'customer_id' => $customer->id,
                'user_id' => $user?->id,
                'promotion_id' => Promotions::best($business, $customer, $user, $startsAt)['promotion']->id ?? null,
                'party_size' => $people,
                'spot_id' => $spot->id,
                'zone_id' => $spot->zone_id,
                'zone_requested' => $zoneId !== null,
                'code' => CreateBooking::uniqueCode(),
                'manage_token' => Str::random(48),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'occupied_until' => $endsAt,
                'status' => BookingStatus::Confirmed,
                'notes' => ($customerData['notes'] ?? null) ?: null,
                'rules_accepted_at' => now(),
                'total_price' => 0, // paga-se o que se consome, no local
            ]);

            // Sinal (só valor fixo: numa reserva de mesa não há preço).
            $booking->fill(HandleDeposit::fieldsFor($business, 0, $startsAt))->save();

            return $booking;
        });

        $booking->load(['business.owner', 'customer', 'items', 'spot', 'zone']);
        Notify::send($booking->customer, new BookingConfirmed($booking));
        Notify::send($booking->business->owner, new NewBookingForOwner($booking));

        return $booking;
    }
}
