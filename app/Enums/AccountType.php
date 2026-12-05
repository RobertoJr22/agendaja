<?php

namespace App\Enums;

/** Tipo de conta: o dono de um negócio (Empresa) ou quem marca serviços (Cliente). */
enum AccountType: string
{
    case Business = 'business';
    case Client = 'client';

    public function label(): string
    {
        return match ($this) {
            self::Business => 'Empresa',
            self::Client => 'Cliente',
        };
    }
}
