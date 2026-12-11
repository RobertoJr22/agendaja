<?php

namespace App\Notifications;

use App\Actions\HandleQueue;
use App\Models\QueueEntry;
use App\Models\User;
use App\Notifications\Channels\TextChannel;
use App\Support\Inbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Fila virtual: «Está quase» (2 pessoas à frente) ou «É a sua vez». Email e SMS/WhatsApp. */
class QueueTurn extends Notification implements ShouldQueue, ShowsInApp
{
    use Queueable;

    public int $tries = 3;

    /** @param  'soon'|'now'  $kind */
    public function __construct(public QueueEntry $entry, public string $kind)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        $channels = filled($notifiable->email ?? null) ? ['mail'] : [];

        // Se já recebe no telemóvel pelo app, poupa-se o SMS.
        if (config('messaging.notifications') && filled($notifiable->routeNotificationFor('text', $this)) && ! Inbox::reachesPhone($this->inAppUser($notifiable), 'queue')) {
            $channels[] = TextChannel::class;
        }

        return $channels;
    }

    public function inAppUser(object $notifiable): ?User
    {
        return $notifiable instanceof User ? $notifiable : null;
    }

    public function inApp(object $notifiable): ?array
    {
        return [
            'category' => 'queue',
            'icon' => 'users',
            'title' => $this->kind === 'now' ? 'É a sua vez!' : 'Está quase a sua vez',
            'body' => $this->kind === 'now'
                ? 'Senha '.$this->entry->number.' em '.$this->entry->business->name.'. Dirija-se ao balcão.'
                : 'Senha '.$this->entry->number.' em '.$this->entry->business->name.'. Venha a caminho.',
            'url' => route('queue.show', $this->entry->token),
        ];
    }

    public function toText(object $notifiable): string
    {
        $name = $this->entry->business->name;

        return $this->kind === 'now'
            ? "AgendaJá: é a sua vez em {$name} (senha {$this->entry->number}). Dirija-se ao balcão."
            : "AgendaJá: está quase a sua vez em {$name} (senha {$this->entry->number}). Venha a caminho. ".route('queue.show', $this->entry->token);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $entry = $this->entry->loadMissing('business');

        return (new MailMessage)
            ->subject(($this->kind === 'now' ? 'É a sua vez' : 'Está quase a sua vez').' em '.$entry->business->name)
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line($this->kind === 'now'
                ? 'Chegou a sua vez (senha **'.$entry->number.'**). Dirija-se ao balcão.'
                : 'Faltam só '.HandleQueue::SOON_AHEAD.' pessoas à sua frente (senha **'.$entry->number.'**). Venha a caminho.')
            ->action('Ver a fila', route('queue.show', $entry->token));
    }
}
