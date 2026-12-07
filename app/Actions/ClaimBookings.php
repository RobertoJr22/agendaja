<?php

namespace App\Actions;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Passa para a conta Cliente as marcações feitas antes, sem conta (docs/PLANO-EQUIPA.md, Fase 2a).
 *
 * O telefone escrito à mão não chega; tem de estar provado:
 * - pelo telefone confirmado com código (SMS/WhatsApp): passam as marcações com esse telefone;
 * - pelo email confirmado: as marcações com esse email passam automaticamente;
 * - pelo código + telefone de uma marcação: passam as desse telefone nesse negócio.
 */
class ClaimBookings
{
    /** Depois de o cliente confirmar o email. Devolve quantas marcações passaram. */
    public function byVerifiedEmail(User $user): int
    {
        if (! $user->isClient() || ! $user->email || ! $user->hasVerifiedEmail()) {
            return 0;
        }

        return Booking::query()
            ->whereNull('user_id')
            ->whereHas('customer', fn ($q) => $q->whereRaw('lower(email) = ?', [mb_strtolower($user->email)]))
            ->update(['user_id' => $user->id]);
    }

    /** Depois de o cliente confirmar o telefone com o código. */
    public function byVerifiedPhone(User $user): int
    {
        if (! $user->isClient() || ! $user->phone_verified_at || ! $user->phone) {
            return 0;
        }

        return Booking::query()
            ->whereNull('user_id')
            ->whereHas('customer', fn ($q) => $q->where('phone', $user->phone))
            ->update(['user_id' => $user->id]);
    }

    /** "Adicionar marcação": o código e o telefone de uma marcação. */
    public function byCode(User $user, string $code, string $phone): int
    {
        $key = 'claim:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['claimCode' => 'Demasiadas tentativas. Tente daqui a '.ceil(RateLimiter::availableIn($key) / 60).' minutos.']);
        }

        RateLimiter::hit($key, 900);

        $code = mb_strtoupper(trim($code));
        $code = str_starts_with($code, 'AJ-') ? $code : 'AJ-'.ltrim($code, '-');

        $booking = Booking::query()
            ->with('customer')
            ->where('code', $code)
            ->whereHas('customer', fn ($q) => $q->where('phone', CreateBooking::normalizePhone($phone)))
            ->first();

        if (! $booking) {
            throw ValidationException::withMessages(['claimCode' => 'Não encontrámos nenhuma marcação com este código e telefone.']);
        }

        if ($booking->user_id && $booking->user_id !== $user->id) {
            throw ValidationException::withMessages(['claimCode' => 'Esta marcação já pertence a outra conta.']);
        }

        RateLimiter::clear($key);

        return $booking->customer->bookings()->whereNull('user_id')->update(['user_id' => $user->id]);
    }
}
