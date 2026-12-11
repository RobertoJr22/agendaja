<?php

namespace App\Notifications;

use App\Enums\Party;
use Illuminate\Notifications\Messages\MailMessage;

/** Cancelamento: vai para a outra parte (cliente se foi o dono, dono se foi o cliente). */
class BookingCancelled extends BookingNotification
{
    protected bool $textEvenWithPush = true;

    protected string $icon = 'x-circle';

    protected function inAppTitle(object $notifiable): string
    {
        return ucfirst($this->booking->word()).' cancelada';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;

        if ($b->cancelled_by === Party::Owner) {
            return $this->details((new MailMessage)
                ->subject('Marcação cancelada · '.$b->business->name)
                ->greeting('Olá, '.str($b->customer->name)->before(' ').'.')
                ->line($b->business->name.' teve de cancelar a sua marcação. Pedimos desculpa pelo incómodo.')
                ->line('Não há qualquer penalização para si.'))
                ->action('Escolher outro horário', route('booking.public', $b->business));
        }

        return $this->details((new MailMessage)
            ->subject('Marcação cancelada pelo cliente: '.$b->customer->name)
            ->greeting('Marcação cancelada')
            ->line($b->customer->name.' cancelou a marcação. O horário ficou livre.'))
            ->action('Abrir agenda', $this->ownerLink());
    }

    public function toText(object $notifiable): ?string
    {
        $b = $this->booking;

        return $b->cancelled_by === Party::Owner
            ? "{$b->business->name} teve de cancelar a sua marcação de {$this->when()}. Pedimos desculpa. Marque outro horário: ".route('booking.public', $b->business)
            : "{$b->customer->name} cancelou a marcação de {$this->when()}. O horário ficou livre.";
    }
}
