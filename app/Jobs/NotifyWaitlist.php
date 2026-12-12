<?php

namespace App\Jobs;

use App\Models\Business;
use App\Models\WaitlistEntry;
use App\Notifications\WaitlistSlotOpened;
use App\Support\Notify;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Abriu uma hora num dia (cancelamento ou remarcação): avisa quem está à espera
 * nesse dia e cabe nas horas livres. Cada aviso sai uma só vez.
 */
class NotifyWaitlist implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Business $business, public string $date) {}

    public function handle(): void
    {
        WaitlistEntry::query()
            ->where('business_id', $this->business->id)
            ->whereDate('date', $this->date)
            ->waiting()
            ->with(['user', 'business', 'staffMember'])
            ->orderBy('id')
            ->each(function (WaitlistEntry $entry) {
                $times = $entry->freeTimes();

                if ($times->isEmpty() || ! $entry->user) {
                    return;
                }

                $entry->update(['notified_at' => now()]);
                Notify::send($entry->user, new WaitlistSlotOpened($entry, $times->take(6)->map->format('H:i')->all()));
            });
    }
}
