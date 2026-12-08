<?php

namespace App\Http\Controllers\Auth;

use App\Actions\ClaimBookings;
use App\Enums\AccountType;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Entrar com Google.
 *
 * O botão pode dizer que tipo de conta a pessoa quer (?tipo=client|business): no registo
 * e na marcação. Na página de entrada não diz, e entra-se na conta que existir.
 * No registo (?registo=1) só se criam contas novas: nunca entra numa que já existe.
 *
 * - Conta já ligada ao Google, ou com o mesmo email:
 *   - no registo, não entra: "Já existe uma conta associada a esse email";
 *   - se é do outro tipo do que a pessoa escolheu, não entra: mostra um alerta;
 *   - senão, fica ligada ao Google e entra. O Google já confirmou o email, por isso o
 *     email fica confirmado. Se ainda não estava confirmado, a conta pode ter sido criada
 *     por outra pessoa com este email: a palavra-passe e o telefone deixam de dar acesso.
 * - Sem conta: cria uma conta do tipo escolhido (Cliente, se nenhum), sem palavra-passe.
 */
class GoogleController extends Controller
{
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect(Request $request): SymfonyRedirect
    {
        abort_unless(self::enabled(), 404);

        $type = AccountType::tryFrom((string) $request->query('tipo'));

        // Para onde voltar se não der: o registo mantém o tipo escolhido.
        $back = url()->previous();
        if ($type && str_starts_with(parse_url($back, PHP_URL_PATH) ?? '', '/register')) {
            $back = route('register', ['tipo' => $type->value]);
        }

        $request->session()->put('google', [
            'type' => $type?->value,
            'signup' => $request->boolean('registo'),
            'back' => $back,
        ]);

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request, ClaimBookings $claim): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        $intent = $request->session()->pull('google', []);
        $type = AccountType::tryFrom((string) ($intent['type'] ?? ''));
        $signup = (bool) ($intent['signup'] ?? false);
        $back = $intent['back'] ?? route('login');

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            report($e);

            return $this->fail($back, 'Não foi possível entrar com o Google. Tente outra vez.');
        }

        $email = mb_strtolower(trim((string) $google->getEmail()));

        if ($email === '' || ($google->user['email_verified'] ?? true) === false) {
            return $this->fail($back, 'A sua conta Google não tem um email confirmado.');
        }

        $user = User::where('google_id', $google->getId())->first()
            ?? User::whereRaw('lower(email) = ?', [$email])->first();

        if ($user && $type && $user->account_type !== $type) {
            return $this->fail($back, $user->isBusiness()
                ? "O email {$email} já está associado a uma conta Empresa. Para entrar nela, use «Entrar». Para uma conta Cliente, use outra conta Google ou outro email."
                : "O email {$email} já está associado a uma conta Cliente. Para entrar nela, use «Entrar». Para registar um negócio, use outra conta Google ou outro email.");
        }

        if ($user && $signup) {
            return $this->fail($back, "Já existe uma conta associada a esse email ({$email}). Para entrar nela, use «Entrar».");
        }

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
                'account_type' => $type ?? AccountType::Client,
            ]);
            $user->google_id = $google->getId();
            $user->email_verified_at = now();
            $user->save();
        }

        $claim->byVerifiedEmail($user);

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route($user->homeRoute(), absolute: false));
    }

    private function fail(string $back, string $message): RedirectResponse
    {
        return redirect()->to($back)->with('google_error', $message);
    }
}
