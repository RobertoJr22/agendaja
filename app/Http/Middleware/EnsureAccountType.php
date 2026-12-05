<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cada tipo de conta tem a sua área: uma conta Cliente que abra o painel do
 * negócio vai para a área do cliente, e vice-versa. Uso: 'account:client'.
 */
class EnsureAccountType
{
    public function handle(Request $request, Closure $next, string $type): Response
    {
        $user = $request->user();

        if ($user && $user->account_type->value !== $type) {
            return redirect()->route($user->homeRoute());
        }

        return $next($request);
    }
}
