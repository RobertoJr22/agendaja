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
 * A equipa publicou uma promoção de tempo limitado: avisa quem segue o negócio
 * e quem já lá marcou (cada pessoa uma vez). Corre na fila.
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

        self::audience($this->promotion->business_id)
            ->lazyById(200)
            ->each(fn (User $user) => Notify::send($user, new PromotionPublished($this->promotion)));
    }

    /** Clientes que seguem o negócio ou já lá marcaram. */
    public static function audience(int $businessId): Builder
    {
        return User::query()
            ->where('account_type', AccountType::Client)
            ->where(fn (Builder $q) => $q
                ->whereHas('favorites', fn ($f) => $f->where('business_id', $businessId)->whereNull('service_id'))
                ->orWhereHas('bookings', fn ($b) => $b->where('business_id', $businessId)));
    }
}
