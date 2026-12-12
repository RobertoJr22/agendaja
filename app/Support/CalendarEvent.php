<?php

namespace App\Support;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Support\Carbon;

/**
 * «Adicionar ao calendário»: a marcação no calendário do telemóvel.
 * - Google Calendar (Android): link que abre o evento já preenchido.
 * - Ficheiro .ics (iPhone, Outlook e outros): abre no calendário do aparelho. Vai também
 *   anexado aos emails de confirmação e remarcação. O UID é sempre o mesmo, por isso
 *   abrir outra vez depois de remarcar atualiza o evento em vez de criar outro.
 */
class CalendarEvent
{
    /** Só marcações confirmadas que ainda não passaram (e sem sinal por pagar). */
    public static function available(Booking $booking): bool
    {
        return $booking->status === BookingStatus::Confirmed && $booking->ends_at?->isFuture() && ! $booking->depositAwaiting();
    }

    public static function title(Booking $booking): string
    {
        return $booking->summary().' · '.$booking->business->name;
    }

    public static function location(Booking $booking): string
    {
        $business = $booking->business;

        if ($booking->isAtHome()) {
            return (string) $booking->homeAddressLine();
        }

        return collect([$business->name, $business->address, $business->locationLine()])->filter()->unique()->implode(', ');
    }

    public static function description(Booking $booking): string
    {
        return collect([
            ucfirst($booking->word()).' '.$booking->code.' no AgendaJá.',
            $booking->isAtHome() ? 'Ao domicílio.' : null,
            $booking->business->phone ? 'Telefone: '.$booking->business->phone : null,
            'Ver, remarcar ou cancelar: '.route('booking.show', $booking->manage_token),
        ])->filter()->implode("\n");
    }

    public static function googleUrl(Booking $booking): string
    {
        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => static::title($booking),
            'dates' => static::utc($booking->starts_at).'/'.static::utc($booking->ends_at),
            'details' => static::description($booking),
            'location' => static::location($booking),
        ]);
    }

    public static function ics(Booking $booking): string
    {
        $cancelled = $booking->status === BookingStatus::Cancelled;

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//AgendaJa//Marcacoes//PT',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$booking->code.'@agendaja',
            'SEQUENCE:'.($booking->updated_at?->timestamp ?? 0),
            'DTSTAMP:'.static::utc(now()),
            'DTSTART:'.static::utc($booking->starts_at),
            'DTEND:'.static::utc($booking->ends_at),
            'SUMMARY:'.static::escape(static::title($booking)),
            'LOCATION:'.static::escape(static::location($booking)),
            'DESCRIPTION:'.static::escape(static::description($booking)),
            'URL:'.route('booking.show', $booking->manage_token),
            'STATUS:'.($cancelled ? 'CANCELLED' : 'CONFIRMED'),
        ];

        if (! $cancelled) {
            // Lembrete no próprio telemóvel: 1 hora antes (numa estadia, 1 dia antes).
            array_push($lines, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:'.static::escape(static::title($booking)),
                'TRIGGER:'.($booking->isStay() && $booking->rentPeriod() !== 'hour' ? '-P1D' : '-PT1H'), 'END:VALARM');
        }

        array_push($lines, 'END:VEVENT', 'END:VCALENDAR');

        return implode("\r\n", array_map(static::fold(...), $lines))."\r\n";
    }

    public static function filename(Booking $booking): string
    {
        return 'agendaja-'.strtolower($booking->code).'.ics';
    }

    private static function utc(Carbon $time): string
    {
        return $time->copy()->utc()->format('Ymd\THis\Z');
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $text);
    }

    /** As linhas do .ics não passam de 75 bytes: as compridas continuam com um espaço. */
    private static function fold(string $line): string
    {
        $out = '';
        $max = 75; // as linhas seguintes começam com um espaço, por isso levam 74
        while (strlen($line) > $max) {
            $cut = $max;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--; // não partir um carácter acentuado a meio
            }
            $out .= substr($line, 0, $cut)."\r\n ";
            $line = substr($line, $cut);
            $max = 74;
        }

        return $out.$line;
    }
}
