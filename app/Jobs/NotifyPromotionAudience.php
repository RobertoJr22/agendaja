<?php

namespace App\Jobs;

use App\Enums\AccountType;
use App\Models\Promotion;
use App\Models\User;
use App\Notifications\PromotionPublished;
use App\Support\Notify;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/**
 * O negócio publicou uma promoção: avisa quem o segue e quem já lá marcou
 * (cada pessoa uma vez). Corre na fila.
 */
class NotifyPromotionAudience implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Promotion $promotion) {}

    public function handle(): void
    {
        if (! $this->promotion->isLive()) {
            return;
        }

        self::audience($this->promotion->business_id, $this->promotion->mechanic === 'first_visit')
            ->lazyById(200)
            ->each(fn (User $user) => Notify::send($user, new PromotionPublished($this->promotion)));
    }

    /** Clientes que seguem o negócio ou já lá marcaram (na primeira visita: só quem segue e nunca marcou). */
    public static function audience(int $businessId, bool $newOnly = false): Builder
    {
        $follows = fn ($f) => $f->where('business_id', $businessId)->whereNull('service_id');
        $booked = fn ($b) => $b->where('business_id', $businessId);

        return User::query()
            ->where('account_type', AccountType::Client)
            ->when($newOnly,
                fn (Builder $q) => $q->whereHas('favorites', $follows)->whereDoesntHave('bookings', $booked),
                fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereHas('favorites', $follows)->orWhereHas('bookings', $booked)));
    }
}
