<?php

namespace App\Notifications;

use App\Models\Promotion;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Para o dono: a equipa do AgendaJá aprovou (e publicou) ou recusou a sua promoção. */
class PromotionReviewed extends Notification implements ShouldQueue, ShowsInApp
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

    private function approved(): bool
    {
        return $this->promotion->status === 'active';
    }

    public function inApp(object $notifiable): ?array
    {
        $p = $this->promotion->loadMissing('type');

        return [
            'category' => 'business',
            'icon' => $this->approved() ? 'gift' : 'x-circle',
            'title' => $this->approved() ? 'Promoção aprovada: '.$p->type->name : 'Promoção recusada: '.$p->type->name,
            'body' => $this->approved()
                ? 'Já aparece aos clientes: «'.$p->title().'».'
                : 'Motivo: '.$p->reject_reason.' Pode corrigir e enviar outra vez.',
            'url' => route('promotions.index'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->promotion->loadMissing('type');
        $mail = (new MailMessage)->greeting('Olá, '.str($notifiable->name)->before(' ').'!');

        if ($this->approved()) {
            return $mail->subject('Promoção aprovada · '.$p->type->name)
                ->line('A equipa do AgendaJá aprovou a sua promoção «'.$p->type->name.'». Os clientes já a veem assim:')
                ->line('**'.$p->title().'**'.($p->text ? ' — '.$p->text : ''))
                ->action('Ver as minhas promoções', route('promotions.index'));
        }

        return $mail->subject('Promoção recusada · '.$p->type->name)
            ->line('A equipa do AgendaJá não pôde aprovar a sua promoção «'.$p->type->name.'».')
            ->line('**Motivo:** '.$p->reject_reason)
            ->action('Corrigir e enviar outra vez', route('promotions.index'));
    }
}
