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
        return $this->booking->depositAwaiting()
            ? 'Falta o sinal para confirmar'
            : ucfirst($this->booking->word()).' confirmada';
    }

    /** "Pague o sinal de 2.000 Kz até 14:30 e envie o comprovativo." */
    private function depositLine(): string
    {
        $b = $this->booking;
        $due = $b->deposit_due_at->isToday() ? 'hoje às '.$b->deposit_due_at->format('H:i') : $b->deposit_due_at->translatedFormat('j/n \à\s H:i');

        return 'Para a garantir, pague o sinal de '.format_kz($b->deposit_amount)." até {$due} e envie o comprovativo. Sem isso, é cancelada.";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $word = $this->booking->word();

        if ($this->booking->depositAwaiting()) {
            return $this->details((new MailMessage)
                ->subject('Falta o sinal · '.$this->booking->business->name)
                ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
                ->line("A sua {$word} está reservada. ".$this->depositLine()))
                ->action('Pagar o sinal e enviar o comprovativo', $this->customerLink());
        }

        return $this->withCalendar($this->details((new MailMessage)
            ->subject(ucfirst($word).' confirmada · '.$this->booking->business->name)
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line("A sua {$word} está confirmada."))
            ->action("Ver ou cancelar a {$word}", $this->customerLink())
            ->line(match (true) {
                $this->booking->isStay() => 'Paga no local, '.($this->booking->business->stayWords()['unit'] === 'viatura' ? 'no levantamento' : 'à chegada').': '.format_kz($this->booking->total_price).'.',
                $this->booking->isReservation() => 'Paga o que consumir, no local.',
                default => 'O pagamento é feito no local, depois do atendimento.',
            }));
    }

    public function toText(object $notifiable): ?string
    {
        $b = $this->booking;

        if ($b->depositAwaiting()) {
            return ucfirst($b->word())." em {$b->business->name}: {$this->when()} ({$b->summary()}). {$this->depositLine()} Pagar: {$this->customerLink()}";
        }

        return ucfirst($b->word())." confirmada em {$b->business->name}: {$this->when()} ({$b->summary()}). Ver ou cancelar: {$this->customerLink()}";
    }
}
