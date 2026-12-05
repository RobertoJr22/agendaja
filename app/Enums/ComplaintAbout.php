<?php

namespace App\Enums;

/** Do que o cliente se queixa. */
enum ComplaintAbout: string
{
    case Service = 'service';
    case Staff = 'staff';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Service => 'O serviço',
            self::Staff => 'O profissional',
            self::Both => 'O serviço e o profissional',
        };
    }

    public function involvesStaff(): bool
    {
        return $this !== self::Service;
    }
}
