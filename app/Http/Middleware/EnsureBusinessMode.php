<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Páginas só para alguns modelos de negócio (docs/PLANO-NEGOCIOS.md).
 * Ex.: "mode:servico" (Marcações, Serviços, Equipa…), "mode:contacto" (Menu/Catálogo).
 */
class EnsureBusinessMode
{
    public function handle(Request $request, Closure $next, string ...$modes): Response
    {
        $business = $request->user()?->business;

        if ($business && ! in_array($business->businessMode()->value, $modes, true)) {
            return redirect()->route('dashboard');
        }

        return $next($request);
    }
}
