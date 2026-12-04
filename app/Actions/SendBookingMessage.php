<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Models\Booking;
use App\Models\BookingMessage;
use App\Notifications\NewBookingMessage;
use App\Support\Notify;
use Illuminate\Validation\ValidationException;

/**
 * Mensagens curtas ligadas a uma marcação (REGRAS.md §10). Não é um chat completo.
 */
class SendBookingMessage
{
    public const LATE_OPTIONS = [5, 10, 15, 30];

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
