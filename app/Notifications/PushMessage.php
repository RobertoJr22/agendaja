<?php

namespace App\Notifications;

use App\Models\AppNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/** Leva uma notificação do sininho ao telemóvel/computador (Web Push). */
class PushMessage extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public AppNotification $item)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->item->title)
            ->body($this->item->body)
            ->icon(asset('icons/icon-192.png'))
            ->badge(asset('icons/badge-96.png'))
            ->tag('aj-'.$this->item->id)
            ->data(['url' => route('notifications.open', $this->item)])
            ->options(['TTL' => 86400, 'urgency' => in_array($this->item->category, ['queue', 'bookings'], true) ? 'high' : 'normal']);
    }
}
