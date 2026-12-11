<?php

namespace App\Notifications;

use App\Models\User;

/** Uma notificação que também aparece no sininho do app (e no telemóvel, por push). */
interface ShowsInApp
{
    /** A conta que a recebe no app (null = ninguém com conta). */
    public function inAppUser(object $notifiable): ?User;

    /** @return array{category: string, title: string, body: string, url?: ?string, icon?: ?string}|null */
    public function inApp(object $notifiable): ?array;
}
