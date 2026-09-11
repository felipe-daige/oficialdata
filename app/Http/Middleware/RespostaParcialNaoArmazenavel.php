<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resposta escolhida por CABEÇALHO nunca pode ser guardada sob o endereço da página.
 *
 * Todo controller da área logada responde duas coisas MUITO diferentes na mesma URL
 * (`Concerns\RespondeAjax`): a página inteira para a navegação e, quando vem
 * `X-Requested-With: XMLHttpRequest` ou `Accept: application/json`, só o fragmento que
 * o SPA injeta no `#app` — sem `<html>`, sem `<head>`, sem `@vite`, sem sidebar.
 *
 * O cache HTTP do navegador indexa por URL. Como nenhuma dessas respostas declarava
 * `Vary`, o fragmento era gravado sob o endereço da PÁGINA, e como o SPA é o jeito
 * normal de andar pelo produto, o fragmento é quase sempre o último a ser gravado.
 * Carregamento comum não mostra nada disso: `no-cache` obriga revalidar, o servidor
 * devolve a página inteira e ela vence. Mas **restauração de sessão e recarga de aba
 * descartada pulam a revalidação** (`LOAD_SKIP_CACHE_VALIDATION`) — aí o navegador
 * pinta o fragmento cru como documento. Foi o "site que abre só com HTML" ao restaurar
 * as abas depois de reiniciar o PC: dados certos, zero CSS, nem sidebar nem topbar
 * (o que denuncia fragmento, não folha de estilo faltando).
 *
 * `no-store` é o corte na raiz: o fragmento não entra no cache, então não há o que
 * pintar. Nada se perde — o SPA tem cache próprio em memória (`_prefetchCache`) e
 * nunca dependeu do cache HTTP. A página inteira segue `no-cache, private`, que é o
 * comportamento correto dela.
 *
 * Vale também para JSON: resposta privada e por usuário não tem por que ficar no disco.
 * `text/event-stream` não é atingido — `EventSource` não manda nenhum dos dois
 * cabeçalhos, então o SSE de progresso passa intacto.
 */
class RespostaParcialNaoArmazenavel
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->ajax() && ! $request->wantsJson()) {
            return $response;
        }

        $response->headers->set('Cache-Control', 'no-store, no-cache, private, max-age=0');

        return $response;
    }
}
