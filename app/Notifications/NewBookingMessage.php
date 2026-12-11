<?php

namespace App\Notifications;

use App\Enums\Party;
use App\Models\BookingMessage;
use Illuminate\Notifications\Messages\MailMessage;

/** Mensagem nova numa marcação, para a outra parte. */
class NewBookingMessage extends BookingNotification
{
    protected string $category = 'messages';

    protected string $icon = 'chat-bubble-left-right';

    protected function inAppCategory(object $notifiable): string
    {
        return 'messages';
    }

    protected function inAppTitle(object $notifiable): string
    {
        return $this->message->sender === Party::Customer ? 'Mensagem de '.$this->booking->customer->name : 'Mensagem de '.$this->booking->business->name;
    }

    public function inApp(object $notifiable): ?array
    {
        $entry = parent::inApp($notifiable);

        if ($entry) {
            $entry['body'] = filled($this->message->body) ? $this->message->body : '🎤 Nota de voz';
        }

        return $entry;
    }

    public function __construct(public BookingMessage $message)
    {
        parent::__construct($message->booking);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;
        $fromCustomer = $this->message->sender === Party::Customer;

        return (new MailMessage)
            ->subject($fromCustomer
                ? 'Mensagem de '.$b->customer->name.' ('.$b->starts_at->format('d/m H:i').')'
                : 'Mensagem de '.$b->business->name)
            ->greeting($fromCustomer ? 'Nova mensagem do cliente' : 'Olá, '.str($b->customer->name)->before(' ').'!')
            ->line('“'.$this->message->body.'”')
            ->line('Marcação '.$b->code.' · '.$b->starts_at->translatedFormat('j \d\e F').' às '.$b->starts_at->format('H:i'))
            ->action($fromCustomer ? 'Responder' : 'Ver e responder', $fromCustomer ? $this->ownerLink() : $this->customerLink());
    }

    public function toText(object $notifiable): ?string
    {
        $b = $this->booking;

        return $this->message->sender === Party::Customer
            ? "{$b->customer->name} ({$b->starts_at->format('H:i')}): \"{$this->message->body}\""
            : "{$b->business->name}: \"{$this->message->body}\" Responder: {$this->customerLink()}";
    }
}
