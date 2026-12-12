<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Messages\MailMessage;

/** Remarcação feita pelo cliente: confirmação para o cliente e aviso para o dono. */
class BookingRescheduled extends BookingNotification
{
    protected bool $textEvenWithPush = true;

    protected string $icon = 'arrow-path';

    protected function inAppTitle(object $notifiable): string
    {
        return ucfirst($this->booking->word()).' alterada';
    }

    public function __construct(Booking $booking, public string $previous, public bool $forOwner = false)
    {
        parent::__construct($booking);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(($this->forOwner ? 'Marcação remarcada: '.$this->booking->customer->name : 'Marcação remarcada · '.$this->booking->business->name))
            ->greeting($this->forOwner ? 'Marcação remarcada' : 'Olá, '.str($this->booking->customer->name)->before(' ').'!')
            ->line('Antes: '.$this->previous.'. Novo horário:');

        $mail = $this->details($mail)
            ->action($this->forOwner ? 'Abrir agenda' : 'Ver a marcação', $this->forOwner ? $this->ownerLink() : $this->customerLink());

        return $this->forOwner ? $mail : $this->withCalendar($mail);
    }

    public function toText(object $notifiable): ?string
    {
        $b = $this->booking;

        return $this->forOwner
            ? "{$b->customer->name} remarcou de {$this->previous} para {$this->when()}."
            : "A sua marcação em {$b->business->name} passou para {$this->when()}. {$this->customerLink()}";
    }
}
