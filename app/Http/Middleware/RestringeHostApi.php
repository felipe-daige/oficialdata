<?php

namespace App\Http\Middleware;

use App\Support\Marca;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * No host de API (`api.oficialdata.com.br`), só responde o que é API. Todo o resto é 404.
 *
 * 🔴 Sem isto o subdomínio serviria a aplicação INTEIRA — `/login`, `/cadastro`, a landing, o
 * `/app/*` — porque as rotas do Laravel não olham Host. Isso custaria três coisas de uma vez:
 *
 * 1. **Cookie de sessão no host da API.** Basta uma visita a `/login` no host errado para o
 *    browser passar a mandar cookie de sessão junto de toda chamada autenticada por Bearer. O
 *    isolamento é a razão de o subdomínio existir; servir a app nele o desfaz no primeiro acesso.
 * 2. **Conteúdo duplicado.** Cada página pública responderia em dois endereços com o mesmo texto,
 *    e o canonical (que aponta para a raiz, via `Marca::url()`) não impede o crawl — só declara o
 *    preferido depois de gastar o orçamento de rastreio.
 * 3. **Um segundo endereço de login** que ninguém audita e que continuaria de pé caso o host da
 *    API um dia fosse exposto a uma rede diferente da raiz.
 *
 * A checagem é por HOST, não por rota: rota nova nasce protegida por padrão, que é a direção
 * certa do erro. Uma rota que PRECISE responder aqui entra na lista abaixo de propósito.
 *
 * Sem `API_URL` definida (`Marca::temHostApi()` falso) o middleware é inerte — ambiente local e
 * de teste seguem servindo tudo na raiz, sem host de API para separar.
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
