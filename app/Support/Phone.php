<?php

namespace App\Support;

/** Números de telefone para SMS/WhatsApp. */
class Phone
{
    /** "923 111 222" → "+244923111222"; números já internacionais ficam como estão. */
    public static function e164(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $digits = preg_replace('/^00/', '', $digits);
        $cc = (string) config('messaging.country_code', '244');

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 9) {
            return '+'.$cc.$digits;
        }

        return strlen($digits) >= 10 ? '+'.$digits : null;
    }

    /** Telemóvel angolano válido (9 dígitos a começar por 9), com ou sem indicativo. */
    public static function isMobile(?string $phone): bool
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $digits = preg_replace('/^(00)?244/', '', $digits);

        return (bool) preg_match('/^9\d{8}$/', $digits);
    }
}
