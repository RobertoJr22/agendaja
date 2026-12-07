<?php

namespace App\Services\Messaging;

/** Testes: guarda as mensagens em memória. */
class ArrayMessenger implements Messenger
{
    /** @var array<int, array{to: string, text: string}> */
    public array $sent = [];

    public function send(string $to, string $text): void
    {
        $this->sent[] = ['to' => $to, 'text' => $text];
    }

    /** @return array<int, string> */
    public function to(string $phone): array
    {
        return collect($this->sent)->where('to', $phone)->pluck('text')->all();
    }
}
