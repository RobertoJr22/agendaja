<?php

namespace App\Services\Messaging;

/** Envia uma mensagem de texto (SMS ou WhatsApp) para um telefone. */
interface Messenger
{
    /**
     * @param  string  $to  número em formato internacional (+244923000000)
     */
    public function send(string $to, string $text): void;
}
