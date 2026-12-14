<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\UnitType;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Notifications\NewBookingForOwner;
use App\Services\StayAvailability;
use App\Support\Notify;
use App\Support\Promotions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aluguer reservado pelo cliente na página pública (docs/PLANO-NEGOCIOS.md, Fases C e D):
 * por horas, por dias (ou noites) ou por meses.
 *
 * Numa transação com o negócio bloqueado, para que duas pessoas nunca fiquem
 * com a mesma unidade ao mesmo tempo. O preço (quantidade × preço do tipo nesse
 * período) fica guardado na reserva; paga-se no local, no início.
 */
class CreateStay
{
    /**
     * Por dias: $in e $out são as datas. Por meses: $in é o primeiro dia e $qty os meses.
     * Por horas: $in é o dia, $time a hora de início e $qty as horas ($out não conta).
     *
     * @param  array{name: string, phone: string, email: ?string, notes?: ?string}  $customerData
     */
    public function handle(Business $business, int $typeId, CarbonImmutable $in, CarbonImmutable $out, int $guests, array $customerData, bool $rulesAccepted, ?User $user = null, string $period = 'day', int $qty = 0, ?string $time = null): Booking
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

        $availability = new StayAvailability($business);
        $quote = $availability->quote($period, $in, $out, $qty, $time);
        $availability->check($quote);

        $type = $business->unitTypes()->active()->whereNotNull(UnitType::PRICE_COLUMNS[$quote['period']])->find($typeId);

        if (! $type) {
            throw ValidationException::withMessages(['unitType' => 'Escolha um tipo.']);
        }

        if ($guests < 1 || $guests > $type->max_guests) {
            throw ValidationException::withMessages(['guests' => $type->name.' é para '.$type->guestsLabel().'.']);
        }

        $phone = CreateBooking::normalizePhone($customerData['phone']);

        $booking = DB::transaction(function () use ($business, $type, $quote, $guests, $customerData, $phone, $user) {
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

            $unit = $availability->freeFor($type, $quote)->first();

            if (! $unit) {
                throw ValidationException::withMessages([
                    'unitType' => 'Já não há '.$type->name.' livre '.($quote['period'] === 'hour' ? 'a essa hora' : 'nestas datas').'. Escolha outro tipo ou outra altura.',
                ]);
            }

            $amount = (float) $type->priceFor($quote['period']) * $quote['qty'];
            $promo = Promotions::best($business, $customer, $user, $quote['startsAt'], null, $amount);

            $booking = $business->bookings()->create([
                'customer_id' => $customer->id,
                'user_id' => $user?->id,
                'promotion_id' => $promo['promotion']->id ?? null,
                'promo_discount' => $promo['discount'] ?? 0,
                'unit_type_id' => $type->id,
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
                'notes' => ($customerData['notes'] ?? null) ?: null,
                'rules_accepted_at' => now(),
                'total_price' => $amount - ($promo['discount'] ?? 0),
            ]);

            $booking->fill(HandleDeposit::fieldsFor($business, (float) $booking->total_price, $booking->starts_at))->save();

            return $booking;
        });

        $booking->load(['business.owner', 'customer', 'items', 'unit', 'unitType']);
        Notify::send($booking->customer, new BookingConfirmed($booking));
        Notify::send($booking->business->owner, new NewBookingForOwner($booking));

        return $booking;
    }
}
