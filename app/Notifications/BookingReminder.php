<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Para o cliente: lembrete na véspera. */
class BookingReminder extends BookingNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;

        return $this->details((new MailMessage)
            ->subject('Lembrete: amanhã às '.$b->starts_at->format('H:i').' · '.$b->business->name)
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line('Lembramos a sua marcação de amanhã.'))
            ->line('Tolerância para atrasos: '.$b->business->tolerance_minutes.' min.')
            ->action('Ver, cancelar ou avisar atraso', $this->customerLink());
    }
}
