<?php

namespace App\Enums;

enum ComplaintStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Aberta',
            self::Resolved => 'Resolvida',
        };
    }
}
