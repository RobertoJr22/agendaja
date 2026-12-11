<?php

namespace App\Support;

use App\Models\AppNotification;
use App\Models\User;
use App\Notifications\PushMessage;
use Throwable;

/**
 * Põe uma notificação no sininho de uma pessoa e, se ela tiver ligado as notificações
 * no telemóvel (e não tiver desligado esta categoria), envia também o push.
 */
class Inbox
{
    /** @param  array{category: string, title: string, body: string, url?: ?string, icon?: ?string}  $entry */
    public static function add(?User $user, array $entry): ?AppNotification
    {
        if (! $user || $user->blocked_at) {
            return null;
        }

        $item = $user->appNotifications()->create([
            'category' => $entry['category'],
            'icon' => $entry['icon'] ?? null,
            'title' => mb_substr($entry['title'], 0, 120),
            'body' => mb_substr(trim(preg_replace('/\s+/', ' ', $entry['body'])), 0, 300),
            'url' => isset($entry['url']) ? mb_substr($entry['url'], 0, 500) : null,
        ]);

        // Guarda só as mais recentes.
        $old = $user->appNotifications()->latest('id')->skip(AppNotification::KEEP)->take(50)->pluck('id');
        if ($old->isNotEmpty()) {
            AppNotification::query()->whereIn('id', $old)->delete();
        }

        if (self::wantsPush($user, $entry['category'])) {
            try {
                $user->notify(new PushMessage($item));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $item;
    }

    /** Tem o telemóvel ligado e não desligou esta categoria? */
    public static function wantsPush(User $user, string $category): bool
    {
        return in_array($category, AppNotification::isEssential($category) ? [$category] : array_diff([$category], $user->push_muted ?? []), true)
            && $user->pushSubscriptions()->exists();
    }

    /** Recebe estas notificações no telemóvel? (para poupar SMS) */
    public static function reachesPhone(?User $user, string $category): bool
    {
        return $user !== null && self::wantsPush($user, $category);
    }
}
