<?php

namespace App\Http\Middleware;

use App\Services\Ficha\LoginFicha;
use App\Support\Ficha\MarcaFicha;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ficha do Imóvel: logado só vê a área `/app` (Felipe, 13/12/2026: "ao estar logado no fichadoimovel, não
 * deveria acessar a landing page nunca; só a área /app"). Vale também para o admin, que antes via o site
 * para conferir o produto atrás do portão `admin`: agora confere pela área ou numa janela sem login.
 *
 * Cada página do site que o logado usava ganhou um par dentro de `/app`, com o mesmo controller e o menu
 * da área: o logado que abre a do site vai para o par, e o visitante que abre o par volta para a do site
 * (a compra sem conta segue aberta). As páginas só de marketing (início, produto, documento) levam o
 * logado à lista da área. Não levam este middleware os links de uso único (`/entrar/{nonce}`,
 * `/senha/{nonce}`, `/convite/{token}`), o JSON da compra e o PDF do pedido.
 *
 * Antes (10/12/2026) o desvio era `LogadoFicaNaPlataforma:ficha`, só no início, produto e documento, e
 * deixava o admin ver o site.
 */
class FichaLogadoSoNaArea
{
    /** Página do site => par na área, para quem está logado. */
    public const NA_AREA = [
        'ficha.inicio' => '/app/relatorios',
        'ficha.produto' => '/app/relatorios',
        'ficha.certidoes' => '/app/certidoes',
        'ficha.documento' => '/app/certidoes',
        'ficha.pedir' => '/app/relatorios/{produto}/pedir',
        'ficha.documento.pedir' => '/app/certidoes/{documento}/pedir',
        'ficha.planos' => '/app/planos',
        'ficha.pedido' => '/app/relatorios/{token}',
        'ficha.senha' => '/app/senha',
    ];

    /** Só marketing: o logado cai na lista da área, sem a consulta do site (`?ficha=`, utm). */
    private const SO_MARKETING = ['ficha.inicio', 'ficha.produto', 'ficha.certidoes', 'ficha.documento'];

    /** Par na área => página do site, para o visitante. */
    public const NO_SITE = [
        'ficha.conta.pedir' => '/produtos/{produto}/pedir',
        'ficha.conta.documento.pedir' => '/documentos/{documento}/pedir',
        'ficha.conta.planos' => '/planos',
        'ficha.conta.pedido' => '/pedidos/{token}',
        'ficha.conta.senha' => '/senha',
    ];

    public function __construct(private LoginFicha $login) {}

    public function handle(Request $request, Closure $next): Response
    {
        $rota = $request->route();
        if ($rota === null || ! $request->isMethodSafe()) {
            return $next($request);
        }

        $nome = (string) $rota->getName();
        $destino = $this->login->podeEntrar($request->user()) ? (self::NA_AREA[$nome] ?? null) : (self::NO_SITE[$nome] ?? null);
        if ($destino === null) {
            return $next($request);
        }

        $caminho = preg_replace_callback('/\{(\w+)\}/', fn (array $m) => rawurlencode((string) $rota->parameter($m[1])), $destino);
        $consulta = in_array($nome, self::SO_MARKETING, true) ? null : $request->getQueryString();
        // O aviso da tela de destino (erro ao aprovar, link de senha enviado) atravessa o desvio.
        if ($request->hasSession()) {
            $request->session()->reflash();
        }

        return redirect()->to(MarcaFicha::url($caminho).($consulta !== null ? '?'.$consulta : ''));
    }
}
