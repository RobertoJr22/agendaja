<?php

if (! function_exists('format_kz')) {
    /** 3000 → "3.000 Kz" */
    function format_kz(float|int|string|null $value): string
    {
        $value = (float) $value;
        $decimals = floor($value) == $value ? 0 : 2;

        return number_format($value, $decimals, ',', '.').' Kz';
    }
}

if (! function_exists('format_duration')) {
    /** 30 → "30 min", 60 → "1h", 90 → "1h30" */
    function format_duration(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.' min';
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $rest ? sprintf('%dh%02d', $hours, $rest) : $hours.'h';
    }
}

if (! function_exists('whatsapp_number')) {
    /** 923111222 → "244923111222"; "+351912…" → "351912…" (formato do wa.me) */
    function whatsapp_number(string $phone): string
    {
        return preg_match('/^\d{9}$/', $phone) ? '244'.$phone : ltrim($phone, '+');
    }
}
