<?php

namespace App\Enums;

enum LateFeeType: string
{
    case Fixed = 'fixed';
    case Percent = 'percent';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Valor fixo',
            self::Percent => 'Percentagem',
        };
    }
}
