<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Tpa = 'tpa';
    case Transfer = 'transfer';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Dinheiro',
            self::Tpa => 'TPA',
            self::Transfer => 'Transferência',
        };
    }
}
