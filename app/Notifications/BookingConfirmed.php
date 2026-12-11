<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Para o cliente: confirmação da marcação. */
class BookingConfirmed extends BookingNotification
{
    protected bool $textEvenWithPush = true;

    protected string $icon = 'check-circle';

    protected function inAppTitle(object $notifiable): string
    {
        return ucfirst($this->booking->word()).' confirmada';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $word = $this->booking->word();

        return $this->details((new MailMessage)
            ->subject(ucfirst($word).' confirmada · '.$this->booking->business->name)
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line("A sua {$word} está confirmada."))
            ->action("Ver ou cancelar a {$word}", $this->customerLink())
            ->line(match (true) {
                $this->booking->isStay() => 'Paga no local, '.($this->booking->business->stayWords()['unit'] === 'viatura' ? 'no levantamento' : 'à chegada').': '.format_kz($this->booking->total_price).'.',
                $this->booking->isReservation() => 'Paga o que consumir, no local.',
                default => 'O pagamento é feito no local, depois do atendimento.',
            });
    }

    public function toText(object $notifiable): ?string
    {
        $b = $this->booking;

        return ucfirst($b->word())." confirmada em {$b->business->name}: {$this->when()} ({$b->summary()}). Ver ou cancelar: {$this->customerLink()}";
    }
}
