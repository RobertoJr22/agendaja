<?php

namespace App\Notifications;

use App\Models\Complaint;
use Illuminate\Notifications\Messages\MailMessage;

/** Para o dono: um cliente fez uma reclamação privada. */
class NewComplaintForOwner extends BookingNotification
{
    protected string $icon = 'exclamation-triangle';

    protected function inAppTitle(object $notifiable): string
    {
        return 'Nova reclamação';
    }

    public function __construct(public Complaint $complaint)
    {
        parent::__construct($complaint->booking);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;

        return $this->details((new MailMessage)
            ->subject('Reclamação de '.$b->customer->name.' · '.$b->code)
            ->greeting('Nova reclamação')
            ->line('**Sobre:** '.$this->complaint->about->label())
            ->line('“'.$this->complaint->body.'”')
            ->line('Só você vê esta reclamação. Responda pelo painel: o cliente recebe a resposta por email.'))
            ->action('Ver reclamações', route('complaints.index'));
    }

    public function toText(object $notifiable): ?string
    {
        return "Nova reclamação de {$this->booking->customer->name} (marcação {$this->booking->code}). Veja no painel do AgendaJá.";
    }
}
