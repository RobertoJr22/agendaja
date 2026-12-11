<?php

namespace App\Notifications;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Para quem segue o negócio: saiu uma vaga de última hora. Só por email (o SMS custa dinheiro). */
class DealPublished extends Notification implements ShouldQueue, ShowsInApp
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public Deal $deal)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return filled($notifiable->email ?? null) ? ['mail'] : [];
    }

    public function inAppUser(object $notifiable): ?User
    {
        return $notifiable instanceof User ? $notifiable : null;
    }

    public function inApp(object $notifiable): ?array
    {
        $deal = $this->deal->loadMissing(['business', 'service']);

        return [
            'category' => 'promos',
            'icon' => 'bolt',
            'title' => $deal->headline().' · '.$deal->business->name,
            'body' => trim(($deal->service?->name ? $deal->service->name.', ' : '').mb_strtolower((string) $deal->whenLine())
                .($deal->discount_percent ? ' · '.$deal->discount_percent.'% de desconto' : '').'. Só uma pessoa a pode marcar.'),
            'url' => $deal->url(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $deal = $this->deal->loadMissing(['business', 'service', 'staffMember']);
        $mail = (new MailMessage)
            ->subject($deal->headline().' em '.$deal->business->name)
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line($deal->business->name.' tem uma vaga: **'.$deal->service?->name.'**, '.mb_strtolower((string) $deal->whenLine()).($deal->staffMember ? ', com '.$deal->staffMember->name : '').'.');

        if ($deal->discount_percent) {
            $mail->line('Com '.$deal->discount_percent.'% de desconto: '.format_kz($deal->dealPrice()).' em vez de '.format_kz($deal->service?->price).'.');
        }

        return $mail->action('Marcar esta vaga', $deal->url())
            ->line('Só uma pessoa a pode marcar. Recebe este email porque segue '.$deal->business->name.'.');
    }
}
