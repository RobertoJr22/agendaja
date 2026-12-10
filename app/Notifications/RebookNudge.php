<?php

namespace App\Notifications;

use App\Support\Loyalty;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Para o cliente, X dias depois da última visita (o dono escolhe X; ver businesses.rebook_days):
 * "Está na altura de voltar?", com o link para marcar. Só uma vez por visita.
 */
class RebookNudge extends BookingNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $business = $this->booking->business;
        $mail = (new MailMessage)
            ->subject('Está na altura de voltar a '.$business->name.'?')
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line('Já passaram '.$this->booking->ends_at->diffInDays(now()).' dias desde a sua última visita a '.$business->name.'.');

        if ($line = $this->loyaltyLine()) {
            $mail->line($line);
        }

        return $mail->action('Marcar de novo', url($business->slug));
    }

    public function toText(object $notifiable): ?string
    {
        $business = $this->booking->business;

        return trim('Está na altura de voltar a '.$business->name.'? '.($this->loyaltyLine() ?? '').' Marque aqui: '.url($business->slug));
    }

    private function loyaltyLine(): ?string
    {
        $card = Loyalty::card($this->booking->business, $this->booking->customer);

        if (! $card) {
            return null;
        }

        $left = $card['every'] - $card['stamps'];

        return $card['ready'] ? 'Tem um prémio à sua espera: '.$card['reward'].'.' : 'Faltam '.$left.' '.($left === 1 ? 'visita' : 'visitas').' para o prémio: '.$card['reward'].'.';
    }
}
