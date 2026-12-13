<?php

namespace App\Http\Middleware;

use App\Support\AccountContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cliente logado não vê a landing: fica dentro da plataforma (Felipe, 10/12/2026). Vale para as páginas
 * de marketing da OficialData (início, sobre, páginas por público, preços, vitrines), com o mesmo destino
 * do login ({@see AccountContext::rotaInicialParaUsuario}). Termos, privacidade, documentação da API e
 * consulta pública de CNPJ seguem abertos: não levam este middleware. Antes desta classe, o
 * `renderLanding` mandava todo logado para /app/dashboard, e /sobre escapava.
 *
 * A Ficha do Imóvel tem o seu, {@see FichaLogadoSoNaArea} (desde 13/12/2026, logado só vê `/app`).
 */
class LogadoFicaNaPlataforma
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || ! $request->isMethodSafe()) {
            return $next($request);
        }

        $destino = AccountContext::rotaInicialParaUsuario($user);

        // O site público navega por AJAX entre as próprias páginas; ali o redirect vai no corpo.
        return $request->ajax()
            ? response()->json(['success' => true, 'message' => 'Você já está logado', 'redirect' => $destino])
            : redirect()->to($destino);
    }
}
