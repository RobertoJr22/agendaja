<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Para o cliente: o negócio passou a marcação para outro profissional. */
class BookingStaffChanged extends BookingNotification
{
    protected string $icon = 'user';

    protected function inAppTitle(object $notifiable): string
    {
        return 'Mudança de profissional';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->details((new MailMessage)
            ->subject('Novo profissional na sua marcação · '.$this->booking->business->name)
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line('O dia e a hora mantêm-se, mas vai ser atendido por **'.$this->booking->staffMember->name.'**.'))
            ->action('Ver a marcação', $this->customerLink());
    }

    public function toText(object $notifiable): ?string
    {
        return "{$this->booking->business->name}: na sua marcação de {$this->when()} vai ser atendido por {$this->booking->staffMember->name}. {$this->customerLink()}";
    }
}
