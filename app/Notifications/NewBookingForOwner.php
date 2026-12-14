<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Para o dono: chegou uma marcação nova pela página pública. */
class NewBookingForOwner extends BookingNotification
{
    protected string $icon = 'calendar-days';

    protected function inAppTitle(object $notifiable): string
    {
        return 'Nova '.$this->booking->word();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->details((new MailMessage)
            ->subject('Nova '.$this->booking->word().': '.$this->booking->customer->name.' · '.$this->booking->starts_at->format('d/m H:i'))
            ->greeting('Nova '.$this->booking->word().'!')
            ->line('**Cliente:** '.$this->booking->customer->name.' ('.$this->booking->customer->phone.')')
            ->when($this->booking->promotion, fn ($m, $promo) => $m->line('**Promoção:** '.$promo->title().($this->booking->promo_discount > 0 ? ' (−'.format_kz($this->booking->promo_discount).', já tirado do total)' : '')))
            ->when($this->booking->depositAwaiting(), fn ($m) => $m->line('**Sinal:** '.format_kz($this->booking->deposit_amount).' — à espera do comprovativo.')))
            ->action('Abrir agenda', $this->ownerLink());
    }

    public function toText(object $notifiable): ?string
    {
        $b = $this->booking;

        return "Nova {$b->word()}: {$b->customer->name} ({$b->customer->phone}), {$this->when()} - {$b->summary()}."
            .($b->depositAwaiting() ? ' À espera do sinal de '.format_kz($b->deposit_amount).'.' : '');
    }
}
