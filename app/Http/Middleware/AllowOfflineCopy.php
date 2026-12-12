<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marca a página para o telemóvel guardar uma cópia (public/sw.js): sem rede,
 * a pessoa ainda vê a última versão do Explorar, dos Trabalhos, da página do negócio
 * e das suas marcações. As cópias apagam-se ao sair da conta.
 */
class AllowOfflineCopy
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('X-Offline', '1');
        }

        return $response;
    }
}
