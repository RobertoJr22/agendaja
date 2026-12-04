<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => 'Confirmada',
            self::Completed => 'Concluída',
            self::Cancelled => 'Cancelada',
            self::NoShow => 'Não compareceu',
        };
    }

    /** Estados que ocupam espaço na agenda. */
    public function occupiesSlot(): bool
    {
        return $this === self::Confirmed || $this === self::Completed;
    }
}
