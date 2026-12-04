<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Remarcação feita pelo cliente: confirmação para o cliente e aviso para o dono. */
class BookingRescheduled extends BookingNotification
{
    public function __construct(\App\Models\Booking $booking, public string $previous, public bool $forOwner = false)
    {
        parent::__construct($booking);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(($this->forOwner ? 'Marcação remarcada: '.$this->booking->customer->name : 'Marcação remarcada · '.$this->booking->business->name))
            ->greeting($this->forOwner ? 'Marcação remarcada' : 'Olá, '.str($this->booking->customer->name)->before(' ').'!')
            ->line('Antes: '.$this->previous.'. Novo horário:');

        return $this->details($mail)
            ->action($this->forOwner ? 'Abrir agenda' : 'Ver a marcação', $this->forOwner ? $this->ownerLink() : $this->customerLink());
    }
}
