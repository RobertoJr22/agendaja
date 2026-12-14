<?php

namespace App\Notifications;

use App\Models\Promotion;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Para o dono: a equipa do AgendaJá tirou uma promoção do ar, com o motivo. */
class PromotionRemoved extends Notification implements ShouldQueue, ShowsInApp
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public Promotion $promotion)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return filled($notifiable->email ?? null) ? ['mail'] : [];
    }

    public function inAppUser(object $notifiable): ?User
    {
        return $notifiable instanceof User ? $notifiable : null;
    }

    public function inApp(object $notifiable): ?array
    {
        return [
            'category' => 'agendaja',
            'icon' => 'x-circle',
            'title' => 'Promoção tirada do ar: '.$this->promotion->title(),
            'body' => 'Motivo: '.$this->promotion->removed_reason,
            'url' => route('promotions.index'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Promoção tirada do ar · '.$this->promotion->title())
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line('A equipa do AgendaJá tirou do ar a sua promoção «'.$this->promotion->title().'».')
            ->line('**Motivo:** '.$this->promotion->removed_reason)
            ->line('Se tiver dúvidas, use «Reportar um problema».')
            ->action('Ver as minhas promoções', route('promotions.index'));
    }
}
