<?php

namespace App\Notifications;

use App\Models\Complaint;
use Illuminate\Notifications\Messages\MailMessage;

/** Para o cliente: o negócio respondeu à reclamação. */
class ComplaintReplied extends BookingNotification
{
    protected string $icon = 'chat-bubble-left-ellipsis';

    protected function inAppTitle(object $notifiable): string
    {
        return 'Responderam à sua reclamação';
    }

    public function __construct(public Complaint $complaint)
    {
        parent::__construct($complaint->booking);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;

        return (new MailMessage)
            ->subject('Resposta à sua reclamação · '.$b->business->name)
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line($b->business->name.' respondeu à sua reclamação sobre a marcação '.$b->code.' ('.$b->starts_at->translatedFormat('j \d\e F').'):')
            ->line('“'.$this->complaint->reply.'”')
            ->line($this->complaint->isOpen() ? 'A reclamação continua aberta.' : 'O negócio marcou a reclamação como resolvida.')
            ->action('Ver a marcação', $this->customerLink());
    }

    public function toText(object $notifiable): ?string
    {
        return "{$this->booking->business->name} respondeu à sua reclamação: {$this->customerLink()}";
    }
}
