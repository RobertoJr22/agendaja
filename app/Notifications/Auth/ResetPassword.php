<?php

namespace App\Notifications\Auth;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/** Recuperação da palavra-passe, em português e enviada pela fila. */
class ResetPassword extends BaseResetPassword implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    protected function buildMailMessage($url): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject('Redefinir a palavra-passe · '.config('app.name'))
            ->greeting('Olá!')
            ->line('Recebemos um pedido para redefinir a palavra-passe da sua conta.')
            ->action('Escolher nova palavra-passe', $url)
            ->line("O link é válido durante {$minutes} minutos.")
            ->line('Se não fez este pedido, pode ignorar este email: a palavra-passe continua a mesma.');
    }
}
