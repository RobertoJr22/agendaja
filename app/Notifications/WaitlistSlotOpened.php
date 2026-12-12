<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** «Avisa-me se abrir vaga»: abriu uma hora no dia que o cliente queria. No app (push) e por email. */
class WaitlistSlotOpened extends Notification implements ShouldQueue, ShowsInApp
{
    use Queueable;

    public int $tries = 3;

    /** @param  list<string>  $times  "13:00", "14:30"… */
    public function __construct(public WaitlistEntry $entry, public array $times)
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

    /** "seg, 14/12 às 13:00 ou 14:30" */
    private function whenLine(): string
    {
        $times = $this->times;
        $last = array_pop($times);

        return $this->entry->date->translatedFormat('D, j/n').' às '.($times ? implode(', ', $times).' ou ' : '').$last;
    }

    public function inApp(object $notifiable): ?array
    {
        $e = $this->entry->loadMissing('business');

        return [
            'category' => 'bookings',
            'icon' => 'bell-alert',
            'title' => 'Abriu vaga em '.$e->business->name,
            'body' => $e->what().': '.$this->whenLine().'. Quem marcar primeiro fica com ela.',
            'url' => $e->bookingUrl(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $e = $this->entry->loadMissing('business');

        return (new MailMessage)
            ->subject('Abriu vaga em '.$e->business->name)
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'!')
            ->line('Pediu para ser avisado: abriu vaga para **'.$e->what().'**, '.$this->whenLine().'.')
            ->action('Marcar agora', $e->bookingUrl())
            ->line('Quem marcar primeiro fica com ela.');
    }
}
