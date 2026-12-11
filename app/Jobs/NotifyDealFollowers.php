<?php

namespace App\Jobs;

use App\Models\Deal;
use App\Models\User;
use App\Notifications\DealPublished;
use App\Support\Notify;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Avisa quem segue o negócio que saiu uma vaga ou novidade.
 * Corre na fila: com muitos seguidores, o dono não fica à espera ao publicar.
 */
class NotifyDealFollowers implements ShouldQueue
{
    use Queueable;

    /** Se a novidade for apagada antes de a fila chegar aqui, não há nada a avisar. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Deal $deal) {}

    public function handle(): void
    {
        User::query()
            ->whereHas('favorites', fn ($q) => $q->where('business_id', $this->deal->business_id)->whereNull('service_id'))
            ->whereNotNull('email')
            ->lazyById(200)
            ->each(fn (User $user) => Notify::send($user, new DealPublished($this->deal)));
    }
}
