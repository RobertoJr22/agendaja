<?php

namespace App\Http\Controllers\Auth;

use App\Actions\ClaimBookings;
use App\Enums\AccountType;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Entrar com Google.
 *
 * - Conta já ligada ao Google: entra.
 * - Conta (Cliente ou Empresa) com o mesmo email: fica ligada ao Google e entra.
 *   O Google já confirmou o email, por isso o email fica confirmado. Se ainda não
 *   estava confirmado, a conta pode ter sido criada por outra pessoa com este email:
 *   a palavra-passe e o telefone dessa conta deixam de dar acesso.
 * - Sem conta: cria uma conta Cliente, sem palavra-passe.
 */
class GoogleController extends Controller
{
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect(): SymfonyRedirect
    {
        abort_unless(self::enabled(), 404);

        return Socialite::driver('google')->redirect();
    }

    public function callback(ClaimBookings $claim): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            report($e);

            return $this->fail('Não foi possível entrar com o Google. Tente outra vez.');
        }

        $email = mb_strtolower(trim((string) $google->getEmail()));

        if ($email === '' || ($google->user['email_verified'] ?? true) === false) {
            return $this->fail('A sua conta Google não tem um email confirmado.');
        }

        $user = User::where('google_id', $google->getId())->first()
            ?? User::whereRaw('lower(email) = ?', [$email])->first();

        if ($user) {
            if (! $user->google_id && ! $user->hasVerifiedEmail()) {
                $user->password = null;
                $user->phone_verified_at = null;
                $user->setRememberToken(null);
            }

            $user->google_id ??= $google->getId();
            $user->email_verified_at ??= now();
            $user->save();
        } else {
            $user = new User([
                'name' => trim((string) ($google->getName() ?: strstr($email, '@', true))),
                'email' => $email,
                'account_type' => AccountType::Client,
            ]);
            $user->google_id = $google->getId();
            $user->email_verified_at = now();
            $user->save();
        }

        $claim->byVerifiedEmail($user);

        Auth::login($user, remember: true);
        request()->session()->regenerate();

        return redirect()->intended(route($user->homeRoute(), absolute: false));
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['google' => $message]);
    }
}
