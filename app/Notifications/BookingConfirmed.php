<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Para o cliente: confirmação da marcação. */
class BookingConfirmed extends BookingNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->details((new MailMessage)
            ->subject('Marcação confirmada · '.$this->booking->business->name)
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line('A sua marcação está confirmada.'))
            ->action('Ver ou cancelar a marcação', $this->customerLink())
            ->line('O pagamento é feito no local, depois do atendimento.');
    }
}
