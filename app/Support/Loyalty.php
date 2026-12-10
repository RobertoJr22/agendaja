<?php

namespace App\Support;

use App\Enums\BookingStatus;
use App\Models\Business;
use App\Models\Customer;

/**
 * Cartão de fidelidade (opcional, ligado pelo dono): a cada N visitas concluídas, um prémio.
 * Conta as visitas concluídas; os prémios já oferecidos ficam em customers.loyalty_redeemed.
 */
class Loyalty
{
    /**
     * Estado do cartão de um cliente, ou null se o negócio não tem cartão.
     *
     * @return array{visits: int, every: int, stamps: int, ready: bool, reward: string}|null
     */
    public static function card(Business $business, ?Customer $customer): ?array
    {
        $every = (int) $business->loyalty_visits;

        if ($every < 2 || ! $customer) {
            return null;
        }

        $visits = $customer->bookings()->where('status', BookingStatus::Completed)->count();
        $stamps = max(0, $visits - (int) $customer->loyalty_redeemed * $every);

        return [
            'visits' => $visits,
            'every' => $every,
            'stamps' => min($stamps, $every),
            'ready' => $stamps >= $every,
            'reward' => $business->loyalty_reward ?: 'Prémio do negócio',
        ];
    }

    /** O dono deu o prémio: o cartão recomeça. */
    public static function redeem(Business $business, Customer $customer): void
    {
        if (! (self::card($business, $customer)['ready'] ?? false)) {
            abort(422, 'Este cliente ainda não tem direito ao prémio.');
        }

        $customer->increment('loyalty_redeemed');
    }
}
