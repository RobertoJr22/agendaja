<?php

namespace App\Notifications\Auth;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/** Confirmação do email da conta, em português e enviada pela fila. */
class VerifyEmail extends BaseVerifyEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirme o seu email · '.config('app.name'))
            ->greeting('Bem-vindo ao '.config('app.name').'!')
            ->line('Para começar a usar a sua conta, confirme que este email é seu.')
            ->action('Confirmar email', $url)
            ->line('O link é válido durante '.config('auth.verification.expire', 60).' minutos.')
            ->line('Se não criou uma conta, pode ignorar este email.');
    }
}
