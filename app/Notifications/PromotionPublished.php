<?php

namespace App\Notifications;

use App\Models\Promotion;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Para quem segue o negócio ou já lá foi: o negócio publicou uma promoção. */
class PromotionPublished extends Notification implements ShouldQueue, ShowsInApp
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
        $p = $this->promotion->loadMissing('business');

        return [
            'category' => 'promos',
            'icon' => 'gift',
            'title' => $p->title().' · '.$p->business->name,
            'body' => $p->body(),
            'url' => url($p->business->slug),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->promotion->loadMissing('business');

        return (new MailMessage)
            ->subject($p->title().' · '.$p->business->name)
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line($p->business->name.' tem uma promoção para si:')
            ->line('**'.$p->title().'**')
            ->line($p->body())
            ->action('Ver e marcar', url($p->business->slug))
            ->line('Recebe este email porque segue '.$p->business->name.' ou já lá marcou.');
    }
}
