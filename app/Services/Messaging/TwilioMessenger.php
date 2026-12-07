<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SMS e WhatsApp pela Twilio (API REST, sem SDK).
 *
 * Nota sobre o WhatsApp: fora da janela de 24 h de conversa, a Meta só deixa
 * enviar mensagens a partir de modelos aprovados. Em produção, os textos destes
 * avisos têm de ser registados como modelos na Twilio.
 */
class TwilioMessenger implements Messenger
{
    public function __construct(private array $config, private string $channel, private bool $plainSms) {}

    public function send(string $to, string $text): void
    {
        $sid = $this->config['sid'] ?? null;
        $whatsapp = $this->channel === 'whatsapp';
        $from = $whatsapp ? ($this->config['whatsapp_from'] ?? null) : ($this->config['sms_from'] ?? null);

        if (! $sid || ! ($this->config['token'] ?? null) || ! $from) {
            throw new RuntimeException('Twilio sem configuração: defina TWILIO_SID, TWILIO_TOKEN e o remetente.');
        }

        Http::asForm()
            ->withBasicAuth($sid, $this->config['token'])
            ->timeout(15)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'To' => ($whatsapp ? 'whatsapp:' : '').$to,
                'From' => ($whatsapp ? 'whatsapp:' : '').$from,
                'Body' => $whatsapp || ! $this->plainSms ? $text : Str::ascii($text),
            ])
            ->throw();
    }
}
