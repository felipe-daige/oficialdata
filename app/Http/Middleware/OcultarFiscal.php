<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OcultarFiscal
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('plataforma.fiscal_oculto', true)) {
            return $next($request);
        }

        $contexto = $request->attributes->get('account_context');
        $ator = $contexto?->actor() ?? $request->user();
        $prefixos = ['notas', 'importacao', 'clearance', 'bi', 'catalogo', 'resumo-fiscal', 'score-risco', 'calculos/regimes-tributarios'];

        foreach ($prefixos as $prefixo) {
            if (! $ator?->is_admin && $request->is("app/$prefixo", "app/$prefixo/*")) {
                $impersonador = $request->session()->get('impersonator_id');
                if ($impersonador && User::whereKey($impersonador)->where('is_admin', true)->exists()) {
                    return $next($request);
                }

                abort_unless($request->isMethod('GET') && $request->acceptsHtml() && ! $request->expectsJson(), 410);

                return redirect($contexto?->rotaInicialDoProduto() ?? '/app/dashboard')
                    ->with('aviso_fiscal', 'A área fiscal saiu da plataforma. Se precisar dos seus dados, fale com o suporte.');
            }
        }

        if ($request->ajax() && $request->isMethod('GET') && $request->session()->has('aviso_fiscal')) {
            $response = $next($request);
            if ($response->isOk() && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
                $response->setContent(view('autenticado.partials.aviso-fiscal')->render().$response->getContent());
            }

            return $response;
        }

        return $next($request);
    }
}
