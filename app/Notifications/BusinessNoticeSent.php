<?php

namespace App\Notifications;

use App\Models\BusinessNotice;
use App\Models\User;
use App\Notifications\Channels\TextChannel;
use App\Support\Inbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Para o dono: a equipa do AgendaJá deixou-lhe um aviso no painel. */
class BusinessNoticeSent extends Notification implements ShouldQueue, ShowsInApp
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public BusinessNotice $notice)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        $channels = filled($notifiable->email ?? null) ? ['mail'] : [];

        if (config('messaging.notifications') && config('messaging.notify_owner') && filled($notifiable->routeNotificationFor('text', $this)) && ! Inbox::reachesPhone($this->inAppUser($notifiable), 'agendaja')) {
            $channels[] = TextChannel::class;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $n = $this->notice;

        return (new MailMessage)
            ->subject($n->levelLabel().' da equipa do AgendaJá · '.$n->business->name)
            ->greeting('Olá!')
            ->line('A equipa do AgendaJá deixou um aviso para '.$n->business->name.':')
            ->line('**'.$n->levelLabel().'**')
            ->line($n->body)
            ->action('Ver no painel', route('notices.index'))
            ->line($n->level === 'final'
                ? 'Se a situação se repetir, o negócio pode ser suspenso e deixar de aparecer aos clientes.'
                : 'Obrigado por ajudar a manter o AgendaJá um sítio de confiança.');
    }

    public function inAppUser(object $notifiable): ?User
    {
        return $notifiable instanceof User ? $notifiable : null;
    }

    public function inApp(object $notifiable): ?array
    {
        return [
            'category' => 'agendaja',
            'icon' => 'megaphone',
            'title' => $this->notice->levelLabel().' da equipa do AgendaJá',
            'body' => $this->notice->body,
            'url' => route('notices.index'),
        ];
    }

    public function toText(object $notifiable): ?string
    {
        return 'AgendaJá: tem um aviso da equipa ('.mb_strtolower($this->notice->levelLabel()).') para '.$this->notice->business->name.'. Veja no painel: '.route('notices.index');
    }
}
