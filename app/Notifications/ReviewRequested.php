<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Para o cliente, depois de ser atendido: "Como correu?" com o link para avaliar. */
class ReviewRequested extends BookingNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $business = $this->booking->business;

        return (new MailMessage)
            ->subject('Como correu em '.$business->name.'?')
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line('Obrigado por ter escolhido '.$business->name.'. Leva 10 segundos a deixar a sua avaliação, e ajuda outras pessoas a escolher.')
            ->action('Avaliar', $this->customerLink())
            ->line('Se algo correu mal e prefere que só o dono saiba, na mesma página pode fazer uma reclamação privada.');
    }

    public function toText(object $notifiable): ?string
    {
        return 'Como correu em '.$this->booking->business->name.'? Avalie em 10 segundos: '.$this->customerLink();
    }
}
