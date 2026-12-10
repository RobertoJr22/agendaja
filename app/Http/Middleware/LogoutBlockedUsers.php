<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Conta bloqueada pelo administrador: termina a sessão em qualquer página (email, telefone ou Google). */
class LogoutBlockedUsers
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->blocked_at) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Esta conta foi bloqueada. Se acha que é um engano, contacte o suporte do AgendaJá.']);
        }

        return $next($request);
    }
}
