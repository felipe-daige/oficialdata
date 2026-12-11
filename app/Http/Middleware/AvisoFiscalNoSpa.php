<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A área fiscal foi apagada em 10/12/2026 e o endereço antigo volta ao Início com o aviso
 * `aviso_fiscal` (rota `app.fiscal.saiu`). Na carga inteira o layout mostra o aviso; na navegação
 * do SPA a resposta é parcial, sem layout, então o aviso entra aqui no começo do fragmento.
 */
class AvisoFiscalNoSpa
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->ajax() || ! $request->isMethod('GET') || ! $request->hasSession() || ! $request->session()->has('aviso_fiscal')) {
            return $next($request);
        }

        $response = $next($request);
        if ($response->isOk() && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->setContent(view('autenticado.partials.aviso-fiscal')->render().$response->getContent());
        }

        return $response;
    }
}
