<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OcultarFiscal
{
    public function handle(Request $request, Closure $next): Response
    {
        $contexto = $request->attributes->get('account_context');
        $ator = $contexto?->actor() ?? $request->user();
        $prefixos = ['notas', 'importacao', 'clearance', 'bi', 'catalogo', 'resumo-fiscal', 'score-risco', 'calculos/regimes-tributarios'];

        foreach ($prefixos as $prefixo) {
            if (! $ator?->is_admin && $request->is("app/$prefixo", "app/$prefixo/*")) {
                abort_unless($request->isMethod('GET') && $request->acceptsHtml() && ! $request->expectsJson(), 410);

                return redirect($contexto?->rotaInicialDoProduto() ?? '/app/dashboard')
                    ->with('aviso_fiscal', 'A área fiscal saiu da plataforma. Se precisar dos seus dados, fale com o suporte.');
            }
        }

        return $next($request);
    }
}
