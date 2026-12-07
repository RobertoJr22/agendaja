<?php

namespace App\Notifications\Channels;

use App\Services\Messaging\Messenger;
use App\Support\Phone;
use Illuminate\Notifications\Notification;

/** Canal de notificação por SMS ou WhatsApp (o que estiver configurado). */
class TextChannel
{
    public function __construct(private Messenger $messenger) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $to = Phone::e164($notifiable->routeNotificationFor('text', $notification));
        $text = method_exists($notification, 'toText') ? $notification->toText($notifiable) : null;

        if ($to && $text) {
            $this->messenger->send($to, $text);
        }
    }
}
