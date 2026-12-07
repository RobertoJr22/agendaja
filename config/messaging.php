<?php

return [

    /*
    | Avisos por SMS ou WhatsApp (confirmações, lembretes, códigos de entrada).
    |
    | driver:
    |   log    – não envia nada; escreve a mensagem no log (desenvolvimento)
    |   twilio – envia pela Twilio (SMS ou WhatsApp)
    |   array  – guarda em memória (testes)
    |
    | channel: sms | whatsapp. O código de entrada vai sempre pelo canal escolhido.
    */
    'driver' => env('MESSAGING_DRIVER', 'log'),

    'channel' => env('MESSAGING_CHANNEL', 'sms'),

    // Desligar para enviar só emails (os códigos de entrada continuam a sair).
    'notifications' => (bool) env('MESSAGING_NOTIFICATIONS', true),

    // Avisos ao dono (nova marcação, cancelamento, mensagem do cliente).
    'notify_owner' => (bool) env('MESSAGING_NOTIFY_OWNER', true),

    // Indicativo usado para números locais de 9 dígitos.
    'country_code' => env('MESSAGING_COUNTRY_CODE', '244'),

    /*
    | SMS sem acentos: com acentos cada SMS leva só 70 caracteres em vez de 160,
    | e a mesma mensagem custa duas ou três vezes mais.
    */
    'sms_plain_text' => (bool) env('MESSAGING_SMS_PLAIN_TEXT', true),

    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_TOKEN'),
        // Número ou nome de remetente para SMS (ex.: +15005550006 ou AgendaJa)
        'sms_from' => env('TWILIO_SMS_FROM'),
        // Número de WhatsApp Business aprovado (ex.: +14155238886)
        'whatsapp_from' => env('TWILIO_WHATSAPP_FROM'),
    ],

];
