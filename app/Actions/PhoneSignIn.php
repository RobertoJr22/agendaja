<?php

namespace App\Actions;

use App\Enums\AccountType;
use App\Models\PhoneCode;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Support\Phone;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Entrar só com o telefone: enviamos um código de 6 dígitos por SMS/WhatsApp
 * e, com o código certo, a pessoa entra na sua conta Cliente (criada na primeira vez).
 *
 * Só contam as contas cujo telefone já foi confirmado com um código: uma conta
 * criada com email e um telefone escrito à mão não passa para quem recebe o SMS.
 */
class PhoneSignIn
{
    public const CODE_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    /** Espera mínima entre dois envios para o mesmo número. */
    public const RESEND_SECONDS = 60;

    public function __construct(private Messenger $messenger) {}

    /** Envia um código novo (os anteriores deixam de valer). */
    public function sendCode(string $phone, string $field = 'phone'): void
    {
        if (! Phone::isMobile($phone)) {
            throw ValidationException::withMessages([$field => 'Indique um número de telemóvel angolano (9 dígitos, começa por 9).']);
        }

        $to = Phone::e164($phone);

        foreach ([
            ['otp-send:'.$to, 1, self::RESEND_SECONDS],
            ['otp-send-hour:'.$to, 5, 3600],
            ['otp-send-ip:'.request()->ip(), 15, 3600],
        ] as [$key, $max, $decay]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);
                throw ValidationException::withMessages([$field => $seconds <= 90
                    ? "Aguarde {$seconds} segundos para pedir outro código."
                    : 'Pediu demasiados códigos. Tente daqui a '.ceil($seconds / 60).' minutos.']);
            }
        }

        foreach (['otp-send:'.$to => self::RESEND_SECONDS, 'otp-send-hour:'.$to => 3600, 'otp-send-ip:'.request()->ip() => 3600] as $key => $decay) {
            RateLimiter::hit($key, $decay);
        }

        $code = (string) random_int(100000, 999999);

        PhoneCode::where('phone', $to)->whereNull('used_at')->delete();
        PhoneCode::create([
            'phone' => $to,
            'code_hash' => hash_hmac('sha256', $code, config('app.key')),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES),
        ]);

        try {
            $this->messenger->send($to, "AgendaJá: o seu código é {$code}. Vale ".self::CODE_MINUTES.' minutos. Não o partilhe com ninguém.');
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages([$field => 'Não conseguimos enviar o código agora. Tente de novo dentro de momentos.']);
        }
    }

    /** A conta Cliente com este telefone já confirmado, se existir. */
    public function existingUser(string $phone): ?User
    {
        return User::query()
            ->where('account_type', AccountType::Client)
            ->where('phone', CreateBooking::normalizePhone($phone))
            ->whereNotNull('phone_verified_at')
            ->first();
    }

    /**
     * Confere o código e devolve a conta (criada se for a primeira vez; nesse caso
     * é preciso o nome). O código só fica gasto quando tudo corre bem.
     */
    public function signIn(string $phone, string $code, ?string $name = null, string $codeField = 'code', string $nameField = 'name'): User
    {
        $record = $this->check($phone, $code, $codeField);
        $user = $this->existingUser($phone);

        if (! $user && blank($name)) {
            throw ValidationException::withMessages([$nameField => 'É a primeira vez: indique o seu nome.']);
        }

        $record->update(['used_at' => now()]);

        if (! $user) {
            $user = User::create([
                'name' => trim($name),
                'phone' => CreateBooking::normalizePhone($phone),
                'account_type' => AccountType::Client,
            ]);
        }

        $user->forceFill(['phone_verified_at' => $user->phone_verified_at ?? now()])->save();

        // As marcações feitas antes com este telefone passam para a conta.
        app(ClaimBookings::class)->byVerifiedPhone($user);

        return $user;
    }

    private function check(string $phone, string $code, string $field): PhoneCode
    {
        $record = PhoneCode::query()
            ->where('phone', Phone::e164($phone))
            ->whereNull('used_at')
            ->latest('id')
            ->first();

        if (! $record || $record->expires_at->isPast()) {
            throw ValidationException::withMessages([$field => 'O código expirou ou não existe. Peça um novo.']);
        }

        if ($record->attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages([$field => 'Demasiadas tentativas erradas. Peça um novo código.']);
        }

        if (! hash_equals($record->code_hash, hash_hmac('sha256', preg_replace('/\D+/', '', $code), config('app.key')))) {
            $record->increment('attempts');
            $left = self::MAX_ATTEMPTS - $record->attempts;
            throw ValidationException::withMessages([$field => $left > 0 ? "Código errado. Restam {$left} tentativas." : 'Demasiadas tentativas erradas. Peça um novo código.']);
        }

        return $record;
    }
}
