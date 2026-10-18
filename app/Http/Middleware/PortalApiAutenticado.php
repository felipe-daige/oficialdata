<?php

namespace App\Http\Middleware;

use App\Services\Api\SessaoPortalApi;
use App\Support\Api\PortalApi;
use App\Support\DocumentoLegal;
use App\Support\Marca;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class PortalApiAutenticado
{
    public function handle(Request $request, Closure $next): Response
    {
        $ator = Auth::guard('web')->user();
        $origem = $request->session()->get('portal_api.origem');
        if ($ator !== null && is_string($origem)
            && (! app(SessaoPortalApi::class)->origemAtiva($origem, $ator->id)
                || ! hash_equals((string) $request->session()->get('portal_api.senha_hash'), hash('sha256', $ator->getAuthPassword())))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $ator = null;
        }
        if ($ator === null) {
            // A entrada pública apresenta o contrato; só o acesso explícito ao painel pede login.
            if ($request->routeIs('portal.api.inicio')) {
                return redirect(Marca::urlApi('/docs'))->header('Cache-Control', 'private, no-store');
            }

            return redirect(PortalApi::url('/entrar').'?destino='.rawurlencode(PortalApi::destino($request->getRequestUri())));
        }
        abort_if($ator->bloqueado_em !== null || $ator->anonimizado_em !== null || $ator->accountOwner()->bloqueado_em !== null, 403, 'Esta conta está indisponível. Fale com o suporte.');
        if ($ator->password_change_required || DocumentoLegal::desatualizados($ator) !== []) {
            // Reentra pela passagem para que as pendências na plataforma conservem
            // o destino da API; seus cookies continuam restritos a cada host.
            return redirect(PortalApi::url('/entrar').'?destino='.rawurlencode(PortalApi::destino($request->getRequestUri())));
        }

        $resposta = $next($request);
        $resposta->headers->set('Cache-Control', 'private, no-store');
        $resposta->headers->set('Referrer-Policy', 'same-origin');

        return $resposta;
    }
}
