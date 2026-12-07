<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Log;

/** Desenvolvimento: não envia; escreve a mensagem em storage/logs/laravel.log. */
class LogMessenger implements Messenger
{
    public function send(string $to, string $text): void
    {
        Log::info('['.strtoupper(config('messaging.channel')).' para '.$to.'] '.$text);
    }
}
