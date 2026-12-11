<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Para o cliente: aviso de falta (e de bloqueio, se atingiu o limite). */
class NoShowRecorded extends BookingNotification
{
    protected string $icon = 'exclamation-circle';

    protected function inAppTitle(object $notifiable): string
    {
        return 'Falta registada';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;
        $limit = $b->business->no_show_block_threshold;

        $mail = (new MailMessage)
            ->subject('Registámos uma falta · '.$b->business->name)
            ->greeting('Olá, '.str($notifiable->name)->before(' ').'.')
            ->line('Registámos que não compareceu à marcação de '.$b->starts_at->translatedFormat('j \d\e F').' às '.$b->starts_at->format('H:i').'.');

        return $notifiable->is_blocked
            ? $mail->line("Atingiu {$limit} faltas e já não pode marcar online em {$b->business->name}. Para voltar a marcar, contacte o negócio".($b->business->phone ? " pelo {$b->business->phone}" : '').'.')
            : $mail->line("Faltas registadas: {$notifiable->no_show_count} de {$limit}. Ao atingir o limite, deixa de poder marcar online.")
                ->line('Se não puder ir, cancele com antecedência — é rápido e liberta o horário para outra pessoa.');
    }

    public function toText(object $notifiable): ?string
    {
        $b = $this->booking;
        $limit = $b->business->no_show_block_threshold;

        return "{$b->business->name} registou uma falta na marcação de {$this->when()}. Faltas: {$notifiable->no_show_count} de {$limit}. Se não puder ir, cancele com antecedência.";
    }
}
