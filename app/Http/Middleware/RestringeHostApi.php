<?php

namespace App\Http\Middleware;

use App\Support\Marca;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * No host da API só responde a API, a documentação e o portal explicitamente registrado.
 *
 * Portal aprovado em 16/10/2026: sessão restrita ao host, criada pela passagem de login da
 * plataforma. /v1 continua stateless e exige Bearer; a documentação não inicia sessão.
 * Rotas da plataforma, cadastro e landing seguem 404. Sem API_URL o middleware é inerte.
 */
class RestringeHostApi
{
    /**
     * O que responde no host de API. `fnmatch`-style, comparado contra `$request->path()`
     * (sem barra inicial).
     *
     * @var list<string>
     */
    private const PERMITIDO = [
        // A API vendida.
        'v1',
        'v1/*',
        // Documentação de integração e o OpenAPI que sai dela.
        'docs',
        'docs/*',
        'openapi.json',
        // O guia de integração. Endereço próprio, fora de `docs/*`, porque aquele curinga é o
        // espaço de nomes das FONTES (`docs/{slug}`) — ver `routes/api_docs.php`.
        'guia',
        // Preços e desconto por volume (07/12/2026), também fora de `docs/*` pelo mesmo motivo.
        'precos-por-volume',
        // Saúde: `/up` é o healthcheck do Laravel; `/api/health` é o que o monitoramento externo
        // já chama. O webhook do Mercado Pago NÃO entra — a `notification_url` gravada do lado do
        // MP aponta para a raiz, e um segundo endereço válido para ele seria superfície de graça.
        'up',
        'api/health',
        // Servidos pelo web server antes do PHP na prática; listados para o caso de a requisição
        // chegar até aqui.
        'robots.txt',
        'favicon.ico',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Marca::temHostApi()) {
            return $next($request);
        }

        if (strcasecmp($request->getHost(), Marca::dominioApi()) !== 0) {
            return $next($request);
        }

        $caminho = ltrim($request->path(), '/');

        // Portal aprovado em 16/10/2026: somente as páginas explícitas, com sessão web.
        // /v1 e documentação conservam os grupos stateless; /app e landing seguem fechados.
        if (\Illuminate\Support\Facades\Route::has('portal.api.inicio')
            && preg_match('~^(?:|entrar|conectar|espacos|sair|catalogo(?:/[a-z0-9-]+)?|documentacao(?:/[a-z0-9-]+)?|tokens(?:/[0-9]+(?:/revelar)?)?|chamadas|saldo|checkout/[a-z0-9_-]+|pagamento/(?:asaas|mercado-pago)(?:/[0-9]+/status)?|recarga-automatica(?:/(?:saldo|cancelar|cartao|valores))?|suporte|webhook(?:/segredo/revelar)?)$~D', $caminho)) {
            return $next($request);
        }

        foreach (self::PERMITIDO as $padrao) {
            if ($caminho === $padrao || fnmatch($padrao, $caminho)) {
                return $next($request);
            }
        }

        // A raiz do host manda para a doc em vez de 404: quem digita `api.oficialdata.com.br` na
        // barra está procurando exatamente ela.
        if ($caminho === '' || $caminho === '/') {
            return redirect(Marca::urlApi('/docs'), 302);
        }

        abort(404);
    }
}
