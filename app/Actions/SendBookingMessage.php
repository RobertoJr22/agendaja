<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Models\Booking;
use App\Models\BookingMessage;
use App\Notifications\NewBookingMessage;
use App\Support\ContentFilter;
use App\Support\Notify;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mensagens curtas ligadas a uma marcação (REGRAS.md §11). Não é um chat completo.
 */
class SendBookingMessage
{
    public const LATE_OPTIONS = [5, 10, 15, 30];

    /** Duração máxima de uma nota de voz (segundos). */
    public const MAX_VOICE_SECONDS = 60;

    /** Nota de voz gravada no telemóvel: fica privada; o email e o SMS levam um texto curto. */
    public function voice(Booking $booking, Party $sender, UploadedFile $audio, int $seconds): BookingMessage
    {
        if ($booking->status !== BookingStatus::Confirmed) {
            throw ValidationException::withMessages(['message' => 'Só é possível enviar mensagens em marcações confirmadas.']);
        }

        if ($seconds < 1 || $seconds > self::MAX_VOICE_SECONDS + 2) {
            throw ValidationException::withMessages(['message' => 'A nota de voz pode ter até '.self::MAX_VOICE_SECONDS.' segundos.']);
        }

        $ext = strtolower($audio->getClientOriginalExtension());
        $extension = in_array($ext, ['webm', 'ogg', 'mp4', 'm4a', 'mp3', 'wav'], true) ? $ext : 'webm';
        $path = $audio->storeAs('voice/'.$booking->id, Str::random(40).'.'.$extension, 'local');

        $message = $booking->messages()->create([
            'sender' => $sender,
            'body' => '🎤 Nota de voz ('.min($seconds, self::MAX_VOICE_SECONDS).' s)',
            'audio_path' => $path,
            'audio_seconds' => min($seconds, self::MAX_VOICE_SECONDS),
        ]);

        $recipient = $sender === Party::Customer ? $booking->business->owner : $booking->customer;
        Notify::send($recipient, new NewBookingMessage($message));

        return $message;
    }

    public function handle(Booking $booking, Party $sender, string $body, ?int $lateMinutes = null): BookingMessage
    {
        $body = trim($body);

        if ($booking->status !== BookingStatus::Confirmed) {
            throw ValidationException::withMessages(['message' => 'Só é possível enviar mensagens em marcações confirmadas.']);
        }

        if ($lateMinutes !== null && ! in_array($lateMinutes, self::LATE_OPTIONS, true)) {
            throw ValidationException::withMessages(['message' => 'Opção de atraso inválida.']);
        }

        if ($lateMinutes && $body === '') {
            $body = "Vou atrasar cerca de {$lateMinutes} minutos.";
        }

        if (! ContentFilter::isClean($body)) {
            throw ValidationException::withMessages(['message' => ContentFilter::MESSAGE]);
        }

        if ($body === '' || mb_strlen($body) > 500) {
            throw ValidationException::withMessages(['message' => 'Escreva uma mensagem (até 500 caracteres).']);
        }

        $message = $booking->messages()->create([
            'sender' => $sender,
            'body' => $body,
            'late_minutes' => $lateMinutes,
        ]);

        $recipient = $sender === Party::Customer ? $booking->business->owner : $booking->customer;
        Notify::send($recipient, new NewBookingMessage($message));

        return $message;
    }
}
