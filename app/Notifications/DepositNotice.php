<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Avisos do sinal (App\Actions\HandleDeposit):
 *  sent      → dono: chegou um comprovativo para ver
 *  received  → cliente: o sinal foi confirmado
 *  rejected  → cliente: o negócio não recebeu o dinheiro, a marcação foi cancelada
 *  expired   → cliente e dono: não chegou comprovativo a tempo, a vaga ficou livre
 *  refund_to → dono: o cliente disse para onde devolver o sinal
 *  refunded  → cliente: o negócio devolveu o sinal
 */
class DepositNotice extends BookingNotification
{
    protected string $icon = 'banknotes';

    public function __construct(Booking $booking, public string $event)
    {
        parent::__construct($booking);
        $this->textEvenWithPush = in_array($event, ['rejected', 'expired'], true);
    }

    protected function inAppTitle(object $notifiable): string
    {
        return match ($this->event) {
            'sent' => 'Comprovativo do sinal',
            'received' => 'Sinal confirmado',
            'rejected' => 'Sinal não recebido',
            'expired' => ucfirst($this->booking->word()).' cancelada: sem sinal',
            'refund_to' => 'Para onde devolver o sinal',
            'refunded' => 'Sinal devolvido',
            default => $this->booking->business->name,
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;
        $mail = (new MailMessage)->subject($this->inAppTitle($notifiable).' · '.$b->business->name);

        return match (true) {
            $this->forOwner($notifiable) => $this->details($mail->greeting($this->inAppTitle($notifiable))->line($this->toText($notifiable)))
                ->action('Abrir agenda', $this->ownerLink()),
            $this->event === 'rejected', $this->event === 'expired' => $this->details($mail->greeting('Olá, '.str($b->customer->name)->before(' ').'.')->line($this->toText($notifiable)))
                ->action('Marcar outra vez', route('booking.public', $b->business)),
            default => $this->details($mail->greeting('Olá, '.str($b->customer->name)->before(' ').'!')->line($this->toText($notifiable)))
                ->action('Ver a '.$b->word(), $this->customerLink()),
        };
    }

    public function toText(object $notifiable): ?string
    {
        $b = $this->booking;
        $amount = format_kz($b->deposit_amount);

        if ($this->forOwner($notifiable)) {
            return match ($this->event) {
                'sent' => "{$b->customer->name} enviou o comprovativo do sinal ({$amount}) da {$b->word()} de {$this->when()}. Veja se o dinheiro chegou e confirme.",
                'expired' => "A {$b->word()} de {$b->customer->name} ({$this->when()}) foi cancelada: o sinal não foi pago a tempo. A vaga ficou livre.",
                'refund_to' => "{$b->customer->name} pede a devolução do sinal ({$amount}) para: {$b->deposit_refund_to}.",
                default => null,
            };
        }

        return match ($this->event) {
            'received' => "{$b->business->name} confirmou o sinal de {$amount}. A sua {$b->word()} de {$this->when()} está garantida. Ver: {$this->customerLink()}",
            'rejected' => "{$b->business->name} não recebeu o sinal de {$amount}, por isso a {$b->word()} de {$this->when()} foi cancelada. Se já pagou, fale com o negócio.",
            'expired' => "A sua {$b->word()} em {$b->business->name} ({$this->when()}) foi cancelada porque o sinal não foi pago a tempo. Pode marcar outra vez: ".route('booking.public', $b->business),
            'refunded' => "{$b->business->name} devolveu o sinal de {$amount}.",
            default => null,
        };
    }
}
