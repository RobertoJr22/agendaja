<?php

namespace App\Support;

use App\Enums\BookingStatus;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Promotion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Que promoção vale para uma marcação (no máximo uma, a que dá mais ao cliente) e quanto desconta.
 * Aniversário e primeira visita dependem do cliente; as outras, da data, dos dias e das horas.
 */
class Promotions
{
    /** Ordem quando duas dão o mesmo. */
    private const PRIORITY = ['birthday', 'first_visit', 'limited', 'weekdays', 'custom'];

    /** As promoções a valer de um negócio. */
    public static function live(Business $business): Collection
    {
        return $business->promotions()->live()->with('type')->get()
            ->sortBy(fn (Promotion $p) => array_search($p->mechanic, self::PRIORITY, true))
            ->values();
    }

    /**
     * A melhor promoção para esta marcação.
     *
     * @param  Collection|null  $services  serviços escolhidos (marcações por serviço)
     * @param  float|null  $amount  valor a pagar (estadias); sem serviços nem valor (mesas) só contam as ofertas
     * @return array{promotion: Promotion, discount: float}|null
     */
    public static function best(Business $business, ?Customer $customer, ?User $user, CarbonInterface $at, ?Collection $services = null, ?float $amount = null): ?array
    {
        $firstVisit = ! $customer?->exists || ! $customer->bookings()->where('status', '!=', BookingStatus::Cancelled)->exists();
        $best = null;

        foreach (self::live($business) as $p) {
            $who = match ($p->mechanic) {
                'birthday' => $user && self::inBirthdayWindow($user, $at, $p->valid_days ?: 7),
                'first_visit' => $firstVisit,
                default => true,
            };

            if (! $who || ! $p->fitsTime($at)) {
                continue;
            }

            if ($services !== null) {
                if (! $p->coversServices($services)) {
                    continue;
                }
                $discount = $p->discountOn($p->eligibleAmount($services));
            } elseif ($amount !== null) {
                $discount = $p->discountOn($amount);
            } else {
                if ($p->benefit !== 'gift') {
                    continue;
                }
                $discount = 0.0;
            }

            if (! $best || $discount > $best['discount']) {
                $best = ['promotion' => $p, 'discount' => $discount];
            }
        }

        return $best;
    }

    /** A data está entre o dia dos anos e os dias seguintes que a oferta vale? */
    public static function inBirthdayWindow(User $user, CarbonInterface $at, int $days): bool
    {
        if (! $user->birthday) {
            return false;
        }

        $at = CarbonImmutable::parse($at)->startOfDay();

        // Os anos deste ano ou do ano passado (uma oferta de 31 dez que vale até janeiro).
        foreach ([$at->year, $at->year - 1] as $year) {
            $start = self::birthdayIn($user, $year);
            if ($at >= $start && $at < $start->addDays(max(1, $days))) {
                return true;
            }
        }

        return false;
    }

    /** O dia dos anos num certo ano (29 de fevereiro passa a 28 nos anos comuns). */
    public static function birthdayIn(User $user, int $year): CarbonImmutable
    {
        $month = (int) $user->birthday->format('n');
        $day = min((int) $user->birthday->format('j'), CarbonImmutable::create($year, $month, 1)->daysInMonth);

        return CarbonImmutable::create($year, $month, $day)->startOfDay();
    }
}
