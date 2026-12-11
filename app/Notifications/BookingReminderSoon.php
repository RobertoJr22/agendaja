<?php

namespace App\Notifications;

use App\Notifications\Channels\TextChannel;
use Illuminate\Notifications\Messages\MailMessage;

/** Para o cliente: lembrete curto umas horas antes, só por SMS/WhatsApp. */
class BookingReminderSoon extends BookingNotification
{
    protected bool $textEvenWithPush = true;

    protected string $icon = 'bell-alert';

    protected function inAppTitle(object $notifiable): string
    {
        return 'É daqui a pouco';
    }

    /** Quantas horas antes. */
    public const HOURS_BEFORE = 2;

    public function via(object $notifiable): array
    {
        return $this->sendsText($notifiable) ? [TextChannel::class] : [];
    }

    public function toText(object $notifiable): ?string
    {
        $b = $this->booking;
        $where = $b->isAtHome() ? 'O profissional vai ao seu encontro' : 'Esperamos por si em '.$b->business->name;

        return "Hoje às {$b->starts_at->format('H:i')}: {$where}. Se se atrasar ou não puder ir, avise aqui: {$this->customerLink()}";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->line((string) $this->toText($notifiable));
    }
}
