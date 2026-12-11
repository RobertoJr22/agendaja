<?php

namespace App\Support;

use App\Notifications\ShowsInApp;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Envia uma notificação sem deixar que uma falha de email estrague a ação principal:
 * a marcação fica feita mesmo que o servidor de email esteja em baixo.
 */
class Notify
{
    public static function send(mixed $notifiable, Notification $notification): void
    {
        if (! $notifiable) {
            return;
        }

        try {
            $notifiable->notify($notification);
        } catch (Throwable $e) {
            report($e);
        }

        // Sininho do app (e push no telemóvel).
        if ($notification instanceof ShowsInApp) {
            try {
                if ($entry = $notification->inApp($notifiable)) {
                    Inbox::add($notification->inAppUser($notifiable), $entry);
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
