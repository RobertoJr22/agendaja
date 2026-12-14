<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/** Denúncia com o motivo «Outro»: a pessoa tem de escrever porquê (5 a 300 letras, sem palavrões). */
class ReportNote
{
    public const MIN = 5;

    public const MAX = 300;

    public static function check(string $reason, ?string $note, string $field): ?string
    {
        if ($reason !== 'other') {
            return null;
        }

        $note = trim((string) $note);

        if (mb_strlen($note) < self::MIN || mb_strlen($note) > self::MAX) {
            throw ValidationException::withMessages([$field => 'Diga-nos o que se passa (entre '.self::MIN.' e '.self::MAX.' letras).']);
        }
        if (! ContentFilter::isClean($note)) {
            throw ValidationException::withMessages([$field => ContentFilter::MESSAGE]);
        }

        return $note;
    }
}
