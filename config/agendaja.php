<?php

return [

    /*
    | Negócio de demonstração (/demo, demo@agendaja.test / demo1234).
    | Por defeito só existe fora de produção. Em produção fica desligado,
    | a não ser que AGENDAJA_DEMO=true.
    */
    'demo' => (bool) env('AGENDAJA_DEMO', env('APP_ENV', 'production') !== 'production'),

    /*
    | Entidade responsável pela plataforma, mostrada nos Termos e na
    | Política de Privacidade.
    */
    'operator' => [
        'name' => env('AGENDAJA_OPERATOR_NAME', 'AgendaJá'),
        'email' => env('AGENDAJA_CONTACT_EMAIL', env('MAIL_FROM_ADDRESS', 'hello@example.com')),
        'address' => env('AGENDAJA_OPERATOR_ADDRESS', 'Luanda, Angola'),
    ],

    // Data da última revisão dos Termos e da Política de Privacidade.
    'legal_updated_at' => '2026-12-05',

    /*
    | Municípios onde os negócios se podem localizar (filtro do Explorar).
    | Lista de Luanda; ajustar quando a plataforma chegar a outras províncias.
    */
    'municipalities' => [
        'Belas', 'Cacuaco', 'Camama', 'Cazenga', 'Hoji ya Henda', 'Ingombota',
        'Kilamba', 'Kilamba Kiaxi', 'Maianga', 'Mulenvos', 'Mussulo', 'Rangel',
        'Samba', 'Sambizanga', 'Talatona', 'Viana',
    ],

];
