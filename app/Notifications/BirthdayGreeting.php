<?php

namespace App\Notifications;

use App\Models\Promotion;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * Parabéns da equipa do AgendaJá no dia dos anos, com as ofertas de aniversário dos negócios
 * onde a pessoa já foi ou que segue. Sem ofertas, só os parabéns e um convite para se mimar.
 */
class BirthdayGreeting extends Notification implements ShouldQueue, ShowsInApp
{
    use Queueable;

    public int $tries = 3;

    /** @param  Collection<int, Promotion>  $offers */
    public function __construct(public Collection $offers)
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
        $first = $this->offers->first();
        $name = str($notifiable->name)->before(' ');

        return [
            'category' => 'promos',
            'icon' => 'cake',
            'title' => 'Parabéns, '.$name.'! 🎉',
            'body' => match ($this->offers->count()) {
                0 => 'A equipa do AgendaJá deseja-lhe um ótimo dia. Que tal mimar-se hoje?',
                1 => $first->business->name.' oferece-lhe: '.$first->offer.' ('.mb_strtolower($first->whenLine()).').',
                default => 'Tem '.$this->offers->count().' ofertas de aniversário à sua espera, de '.$this->offers->pluck('business.name')->take(2)->join(', ', ' e ').'.',
            },
            'url' => $this->offers->count() === 1 ? url($first->business->slug) : route('client.offers'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Parabéns, '.str($notifiable->name)->before(' ').'! 🎉')
            ->greeting('Parabéns, '.str($notifiable->name)->before(' ').'! 🎉')
            ->line('Toda a equipa do AgendaJá lhe deseja um ótimo dia de anos.');

        if ($this->offers->isEmpty()) {
            return $mail->line('Que tal mimar-se hoje?')->action('Explorar', route('explore'));
        }

        $mail->line('Os seus negócios preparam-lhe uma oferta:');
        foreach ($this->offers as $offer) {
            $mail->line('🎁 **'.$offer->business->name.'**: '.$offer->offer.' ('.mb_strtolower($offer->whenLine()).')'.($offer->conditions ? '. '.$offer->conditions : '').'.');
        }

        return $mail->action('Ver as minhas ofertas', route('client.offers'))
            ->line('Ao marcar no AgendaJá, a oferta fica apontada na marcação.');
    }
}
