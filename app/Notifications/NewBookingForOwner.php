<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Para o dono: chegou uma marcação nova pela página pública. */
class NewBookingForOwner extends BookingNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->details((new MailMessage)
            ->subject('Nova marcação: '.$this->booking->customer->name.' · '.$this->booking->starts_at->format('d/m H:i'))
            ->greeting('Nova marcação!')
            ->line('**Cliente:** '.$this->booking->customer->name.' ('.$this->booking->customer->phone.')'))
            ->action('Abrir agenda', $this->ownerLink());
    }

    public function toText(object $notifiable): ?string
    {
        $b = $this->booking;

        return "Nova marcação: {$b->customer->name} ({$b->customer->phone}), {$this->when()} - {$b->items->pluck('name')->join(' + ')}.";
    }
}
