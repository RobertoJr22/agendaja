<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\TextChannel;
use App\Support\Inbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Para o dono, à segunda de manhã: o que aconteceu na semana passada
 * (marcações, atendidos, faltas, o que recebeu e as avaliações novas).
 *
 * @phpstan-type Stats array{business: string, bookings: int, completed: int, no_shows: int, received: float, reviews: int, rating: ?float, link: string}
 */
class WeeklySummary extends Notification implements ShouldQueue, ShowsInApp
{
    use Queueable;

    public int $tries = 3;

    /** @param  Stats  $stats */
    public function __construct(public array $stats) {}

    public function via(object $notifiable): array
    {
        $channels = filled($notifiable->email ?? null) ? ['mail'] : [];

        if (config('messaging.notifications') && config('messaging.notify_owner') && filled($notifiable->routeNotificationFor('text', $this)) && ! Inbox::reachesPhone($this->inAppUser($notifiable), 'summary')) {
            $channels[] = TextChannel::class;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $s = $this->stats;
        $mail = (new MailMessage)
            ->subject('A sua semana: '.$s['bookings'].' '.($s['bookings'] === 1 ? 'marcação' : 'marcações').' · '.$s['business'])
            ->greeting('Bom dia!')
            ->line('Resumo da semana passada em '.$s['business'].':')
            ->line('**Marcações:** '.$s['bookings'])
            ->line('**Atendidos:** '.$s['completed'])
            ->line('**Faltas:** '.$s['no_shows'])
            ->line('**Recebido (apontado):** '.format_kz($s['received']));

        if ($s['reviews'] > 0) {
            $mail->line('**Avaliações novas:** '.$s['reviews'].' · média '.number_format((float) $s['rating'], 1, ',', '').' estrelas');
        }

        return $mail->action('Abrir o painel', $s['link'])
            ->line('Para não receber este resumo, desligue-o em Negócio → Clientes que voltam.');
    }

    public function inAppUser(object $notifiable): ?User
    {
        return $notifiable instanceof User ? $notifiable : null;
    }

    public function inApp(object $notifiable): ?array
    {
        return ['category' => 'summary', 'icon' => 'chart-bar', 'title' => 'A sua semana', 'body' => (string) $this->toText($notifiable), 'url' => route('dashboard')];
    }

    public function toText(object $notifiable): ?string
    {
        $s = $this->stats;

        return "{$s['business']} na semana passada: {$s['bookings']} marcações, {$s['completed']} atendidos, {$s['no_shows']} faltas, ".format_kz($s['received']).' recebidos.'
            .($s['reviews'] > 0 ? " {$s['reviews']} avaliações novas." : '');
    }
}
