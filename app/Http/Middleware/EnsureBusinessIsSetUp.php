<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Envia o dono para a configuração inicial enquanto ainda não criou o negócio. */
class EnsureBusinessIsSetUp
{
    public function handle(Request $request, Closure $next): Response
    {
        // Uma conta Cliente não tem negócio: vai para a sua área.
        if ($request->user()?->isClient()) {
            return redirect()->route('client.home');
        }

        if ($request->user() && ! $request->user()->business()->exists()) {
            return redirect()->route('business.setup');
        }

        return $next($request);
    }
}
