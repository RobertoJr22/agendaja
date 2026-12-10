<?php

namespace App\Support;

use App\Enums\BookingStatus;
use App\Enums\BusinessCategory;
use App\Enums\Party;
use App\Models\Booking;
use App\Models\BookingMessage;
use App\Models\Business;
use Illuminate\Support\Facades\Cache;

/**
 * Selos dos negócios (aparecem na página do negócio, no Explorar e no feed):
 * - «Nº 1 em Talatona»: entre os 3 mais bem avaliados do mesmo tipo e município (mín. 5 avaliações, média ≥ 4,5);
 * - «Responde rápido»: metade das respostas às mensagens chega em menos de 1 hora (mín. 3, últimos 90 dias);
 * - «Muito procurado»: 20 ou mais marcações nos últimos 30 dias;
 * - «Clientes voltam»: 40% ou mais dos clientes atendidos voltaram (mín. 10 clientes);
 * - «Novo»: entrou no AgendaJá há menos de 30 dias.
 * As contas ficam em cache 1 hora.
 */
class Badges
{
    public const TOP_MIN_REVIEWS = 5;

    public const TOP_MIN_RATING = 4.5;

    public const FAST_REPLY_MINUTES = 60;

    public const POPULAR_BOOKINGS = 20;

    public const RETURNING_SHARE = 0.4;

    public const RETURNING_MIN_CUSTOMERS = 10;

    /**
     * Todos os selos, ganhos ou não, com a explicação de como se ganham (para o painel do dono).
     *
     * @return list<array{key: string, label: string, icon: string, hint: string, earned: bool}>
     */
    public static function all(Business $business): array
    {
        return Cache::remember('badges:'.$business->id, 3600, function () use ($business) {
            $rank = self::rank($business);

            return [
                ['key' => 'top', 'label' => $rank ? 'Nº '.$rank.' em '.$business->municipality : 'Top 3 da zona', 'icon' => 'trophy',
                    'hint' => 'Fique entre os 3 mais bem avaliados do seu tipo no município (mín. '.self::TOP_MIN_REVIEWS.' avaliações, média 4,5).', 'earned' => $rank !== null],
                ['key' => 'fast', 'label' => 'Responde rápido', 'icon' => 'bolt',
                    'hint' => 'Responda às mensagens dos clientes em menos de 1 hora.', 'earned' => self::repliesFast($business)],
                ['key' => 'popular', 'label' => 'Muito procurado', 'icon' => 'fire',
                    'hint' => 'Receba '.self::POPULAR_BOOKINGS.' marcações ou reservas em 30 dias.', 'earned' => self::isPopular($business)],
                ['key' => 'returning', 'label' => 'Clientes voltam', 'icon' => 'arrow-path',
                    'hint' => 'Faça com que 4 em cada 10 clientes voltem (cartão de fidelidade ajuda).', 'earned' => self::customersReturn($business)],
                ['key' => 'new', 'label' => 'Novo', 'icon' => 'sparkles',
                    'hint' => 'Nos primeiros 30 dias no AgendaJá.', 'earned' => $business->created_at?->gt(now()->subDays(30)) ?? false],
            ];
        });
    }

    /** Só os ganhos, por ordem de importância. */
    public static function for(Business $business): array
    {
        return array_values(array_filter(self::all($business), fn ($b) => $b['earned']));
    }

    /** Lugar (1 a 3) entre os do mesmo tipo e município, ou null. */
    public static function rank(Business $business): ?int
    {
        if (! $business->category || ! $business->municipality) {
            return null;
        }

        $categories = array_map(fn ($c) => $c->value, BusinessCategory::inGroup($business->category->group()));

        $top = Cache::remember('ranking:'.md5($business->municipality.'|'.$business->category->group()), 3600, fn () => Business::query()
            ->listed()
            ->where('municipality', $business->municipality)
            ->whereIn('category', $categories)
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->get(['id'])
            ->filter(fn (Business $b) => $b->reviews_count >= self::TOP_MIN_REVIEWS && (float) $b->reviews_avg_rating >= self::TOP_MIN_RATING)
            ->sortBy([['reviews_avg_rating', 'desc'], ['reviews_count', 'desc']])
            ->take(3)
            ->pluck('id')
            ->all());

        $i = array_search($business->id, $top, true);

        return $i === false ? null : $i + 1;
    }

    private static function repliesFast(Business $business): bool
    {
        $messages = BookingMessage::query()
            ->whereHas('booking', fn ($q) => $q->where('business_id', $business->id))
            ->where('created_at', '>=', now()->subDays(90))
            ->orderBy('booking_id')->orderBy('created_at')
            ->get(['booking_id', 'sender', 'created_at']);

        $waits = [];

        foreach ($messages->groupBy('booking_id') as $thread) {
            $asked = null;

            foreach ($thread as $m) {
                if ($m->sender === Party::Customer) {
                    $asked ??= $m->created_at;
                } elseif ($asked) {
                    $waits[] = $asked->diffInMinutes($m->created_at);
                    $asked = null;
                }
            }
        }

        if (count($waits) < 3) {
            return false;
        }

        sort($waits);

        return $waits[intdiv(count($waits), 2)] < self::FAST_REPLY_MINUTES;
    }

    private static function isPopular(Business $business): bool
    {
        return $business->bookings()
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])
            ->where('created_at', '>=', now()->subDays(30))
            ->count() >= self::POPULAR_BOOKINGS;
    }

    private static function customersReturn(Business $business): bool
    {
        $visits = Booking::query()
            ->where('business_id', $business->id)
            ->where('status', BookingStatus::Completed)
            ->selectRaw('customer_id, count(*) as visits')
            ->groupBy('customer_id')
            ->pluck('visits');

        return $visits->count() >= self::RETURNING_MIN_CUSTOMERS
            && $visits->filter(fn ($v) => $v >= 2)->count() / $visits->count() >= self::RETURNING_SHARE;
    }
}
