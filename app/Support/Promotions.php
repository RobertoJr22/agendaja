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
 * Que promoção vale para uma marcação (no máximo uma): aniversário, primeira visita ou tempo limitado.
 * O desconto não muda o preço: fica apontado na marcação e o dono aplica-o ao receber.
 */
class Promotions
{
    /** Ordem de prioridade quando valem várias. */
    private const PRIORITY = ['birthday', 'first_visit', 'limited'];

    /** As promoções a valer de um negócio (com o tipo carregado). */
    public static function live(Business $business): Collection
    {
        return $business->promotions()->live()->with('type')->get()
            ->sortBy(fn (Promotion $p) => array_search($p->mechanic(), self::PRIORITY, true))
            ->values();
    }

    public static function forBooking(Business $business, ?Customer $customer, ?User $user, CarbonInterface $at): ?Promotion
    {
        $firstVisit = ! $customer?->exists || ! $customer->bookings()->where('status', '!=', BookingStatus::Cancelled)->exists();

        return self::live($business)->first(fn (Promotion $p) => match ($p->mechanic()) {
            'birthday' => $user && self::inBirthdayWindow($user, $at, $p->valid_days ?: 7),
            'first_visit' => $firstVisit,
            'limited' => (! $p->starts_on || $p->starts_on->startOfDay() <= $at) && (! $p->ends_on || $p->ends_on->endOfDay() >= $at),
            default => false,
        });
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
