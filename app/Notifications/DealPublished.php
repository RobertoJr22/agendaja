<?php

namespace App\Notifications;

use App\Models\Deal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Para quem segue o negócio: saiu uma vaga de última hora. Só por email (o SMS custa dinheiro). */
class DealPublished extends Notification implements ShouldQueue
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
