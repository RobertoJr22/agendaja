<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Base comum: todas as notificações são por email e falam de uma marcação. */
abstract class BookingNotification extends Notification
{
    public function __construct(public Booking $booking) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    abstract public function toMail(object $notifiable): MailMessage;

    /** Bloco com os detalhes da marcação, igual em todos os emails. */
    protected function details(MailMessage $mail): MailMessage
    {
        $b = $this->booking->loadMissing(['business', 'items', 'customer', 'staffMember']);

        $mail = $mail
            ->line('**Código:** '.$b->code)
            ->line('**Quando:** '.ucfirst($b->starts_at->translatedFormat('l, j \d\e F')).', '.$b->starts_at->format('H:i').'–'.$b->ends_at->format('H:i'))
            ->line('**Serviços:** '.$b->items->pluck('name')->join(' + ').' · '.format_kz($b->total_price));

        if ($b->staffMember) {
            $mail->line('**Com:** '.$b->staffMember->name);
        }

        return $mail
            ->line('**Onde:** '.$b->business->name.($b->business->address ? ' — '.$b->business->address : ''));
    }

    protected function customerLink(): string
    {
        return route('booking.show', $this->booking->manage_token);
    }

    protected function ownerLink(): string
    {
        return route('bookings.index', ['dia' => $this->booking->starts_at->toDateString()]);
    }
}
