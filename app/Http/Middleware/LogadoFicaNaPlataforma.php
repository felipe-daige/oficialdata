<?php

namespace App\Http\Middleware;

use App\Services\Ficha\LoginFicha;
use App\Support\AccountContext;
use App\Support\Ficha\MarcaFicha;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cliente logado não vê a landing: fica dentro da plataforma (Felipe, 10/12/2026). Vale para as páginas
 * de marketing da OficialData (início, sobre, páginas por público, preços, vitrines) e da Ficha do Imóvel
 * (início e páginas de produto e de documento). Termos, privacidade, documentação da API, consulta pública
 * de CNPJ e o fluxo de compra da Ficha seguem abertos: não levam este middleware.
 *
 * Parâmetro: `ficha` nas rotas do host da Ficha (destino: a área do cliente dela; conta que não entra na
 * área segue vendo a página, e o admin da Ficha também, porque confere ali o produto atrás do portão
 * `admin` antes de abrir); sem ele, a OficialData, com o mesmo destino do login
 * ({@see AccountContext::rotaInicialParaUsuario}). Antes desta classe, o `renderLanding` mandava todo
 * logado para /app/dashboard, e /sobre e a Ficha escapavam.
 */
class LogadoFicaNaPlataforma
{
    public function handle(Request $request, Closure $next, ?string $site = null): Response
    {
        $user = $request->user();
        if ($user === null || ! $request->isMethodSafe()) {
            return $next($request);
        }

        if ($site === 'ficha') {
            $login = app(LoginFicha::class);

            return $login->podeEntrar($user) && ! $login->admin($user)
                ? redirect()->to(MarcaFicha::url('/app/relatorios'))
                : $next($request);
        }

        $destino = AccountContext::rotaInicialParaUsuario($user);

        // O site público navega por AJAX entre as próprias páginas; ali o redirect vai no corpo.
        return $request->ajax()
            ? response()->json(['success' => true, 'message' => 'Você já está logado', 'redirect' => $destino])
            : redirect()->to($destino);
    }
}
