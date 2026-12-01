<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // API pública vendida: `/v1/...` na RAIZ, não sob `/api`.
        // O `api:` acima já ocupa `/api` com o health e os webhooks do Mercado Pago — endereços
        // internos que um cliente externo não deve alcançar. O caminho `/v1/consultas/{slug}` é
        // o que a documentação publica (`EspecificacaoApi::caminho()`), e mover `/api` para a
        // raiz para acomodá-lo derrubaria os webhooks em produção.
        then: function () {
            Route::middleware('api')->group(base_path('routes/api_publica.php'));

            // Doc de integração no host de `API_URL`. Sem grupo de middleware de propósito: o
            // grupo `web` gravaria cookie de sessão no host da API. Ver routes/api_docs.php.
            Route::group([], base_path('routes/api_docs.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Confiar nos headers X-Forwarded-* do Traefik (TLS termina no proxy).
        // Isso faz o Laravel reconhecer HTTPS corretamente e gerar asset()/@vite com https://.
        $middleware->append(\App\Http\Middleware\TrustProxies::class);
        // No host de `API_URL` só responde o que é API — o resto é 404. Logo depois do
        // TrustProxies porque a decisão é por Host, e é o TrustProxies que faz o Laravel enxergar
        // o host real por trás do Traefik.
        $middleware->append(\App\Http\Middleware\RestringeHostApi::class);
        // No host de `FICHA_URL` (Ficha do Imóvel) só responde a Ficha; `www.` vira 301. Mesmo motivo
        // de ficar logo depois do TrustProxies: a decisão é por Host.
        $middleware->append(\App\Http\Middleware\RestringeHostFicha::class);
        // Cabeçalhos de segurança (anti-clickjacking, nosniff, HSTS, referrer-policy)
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        // Fragmento do SPA e JSON saem `no-store`: a mesma URL devolve a página inteira OU o
        // fragmento conforme o cabeçalho, e sem isto o navegador guardava o fragmento sob o
        // endereço da página e o pintava cru ao restaurar as abas. Ver o docblock da classe.
        $middleware->append(\App\Http\Middleware\RespostaParcialNaoArmazenavel::class);
        $middleware->append(\App\Http\Middleware\SinalizarDownload::class);
        // Logar todas as requisições HTTP recebidas
        $middleware->append(\App\Http\Middleware\LogHttpRequests::class);
        // Garantir que a empresa própria do owner existe (recria silenciosamente se ausente)
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureEmpresaPropriaExists::class);

        // API pública (docs/plataforma/api/padrao-de-implementacao.md §1.1 e §1.3).
        // `api.token` autentica o Bearer; `api.escopo:{slug}` exige o escopo daquela fonte.
        // São dois de propósito: 401 e 403 são respostas diferentes e contratuais — "não sei
        // quem você é" nunca pode chegar ao cliente como "você não pode".
        //
        // `api.idempotencia` só entra em endpoint que COBRA: chave do cliente, janela de 24 h e
        // resposta guardada inclusive em falha (§3.2). `api.log` grava a linha de suporte com
        // `duracao_ms` — sem gravar desde a primeira chamada, nunca haverá p95 (Fase 7).
        $middleware->alias([
            'api.token' => \App\Http\Middleware\Api\AutenticaTokenApi::class,
            'api.escopo' => \App\Http\Middleware\Api\ExigeEscopoApi::class,
            'api.idempotencia' => \App\Http\Middleware\Api\ExigeIdempotencia::class,
            'api.log' => \App\Http\Middleware\Api\RegistraChamadaApi::class,
        ]);

        // Excluir rotas de API do CSRF para permitir chamadas externas (n8n)
        // No Laravel 12, rotas em api.php não têm CSRF por padrão, mas garantimos aqui
        // Usando array com padrões para garantir que todas as rotas /api/* sejam excluídas
        $middleware->validateCsrfTokens(except: [
            'api/*',
            '/api/*',
            // API pública: autentica por Bearer, nunca por cookie de sessão — CSRF não se
            // aplica a requisição que o browser não consegue assinar sozinha.
            'v1/*',
            '/v1/*',
            'api/data/receive',
            '/api/data/receive',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Tratar exceções de autenticação para rotas API
        // Garantir que sempre retornem JSON 401 em vez de redirecionar
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, \Illuminate\Http\Request $request) {
            // Verificar se é rota API ou requisição que aceita JSON
            $isApiRoute = $request->is('api/*')
                || str_starts_with($request->path(), 'api/')
                || str_starts_with($request->url(), $request->getSchemeAndHttpHost().'/api/');

            $acceptsJson = $request->header('Accept') && str_contains($request->header('Accept'), 'application/json');
            $isAjax = $request->header('X-Requested-With') === 'XMLHttpRequest';

            // Se for rota API ou requisição que aceita JSON, retornar JSON 401
            if ($isApiRoute || $acceptsJson || $isAjax || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Usuário não autenticado.',
                ], 401);
            }

            // Para requisições web normais, deixar o Laravel tratar (redirecionar)
            return null;
        });

        // CSRF token expirado/rotacionado.
        // No Laravel 11+, prepareException() converte TokenMismatchException em
        // HttpException(419) ANTES dos render callbacks — por isso casamos pelo
        // HttpException 419 (e não pelo TokenMismatchException, que nunca chega aqui).
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null; // demais HttpException seguem o tratamento padrão
            }

            $acceptsJson = $request->header('Accept') && str_contains($request->header('Accept'), 'application/json');
            $isAjax = $request->header('X-Requested-With') === 'XMLHttpRequest';

            // AJAX/JSON: devolve 419 com um token novo para o cliente atualizar a
            // meta csrf-token e refazer a requisição uma vez, de forma transparente.
            if ($acceptsJson || $isAjax || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sua sessão de login expirou antes do envio. Recarregue a página e tente novamente. Se continuar acontecendo, fale com o suporte pelo WhatsApp.',
                    'csrf_token' => csrf_token(),
                    'support' => true,
                    'support_url' => config('support.whatsapp_url'),
                    'support_label' => 'Falar no WhatsApp',
                ], 419);
            }

            // Requisições web normais (form submit): redireciona para o login.
            return redirect('/login')->withErrors([
                'email' => 'Sua sessão de login expirou antes do envio. Recarregue a página e tente novamente. Se continuar acontecendo, fale com o suporte pelo WhatsApp.',
            ]);
        });

        // 404 no host da Ficha do Imóvel sai com a cara da Ficha, nunca com a da OficialData.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() !== 404 || $request->expectsJson() || ! \App\Support\Ficha\MarcaFicha::requisicaoNoHost()) {
                return null;
            }

            return response()->view('ficha.erro-404', [
                'titulo' => 'Página não encontrada | '.\App\Support\Ficha\MarcaFicha::NOME,
                'descricao' => 'Esta página não existe na Ficha do Imóvel.',
                'canonical' => \App\Support\Ficha\MarcaFicha::url('/'),
            ], 404);
        });
    })->create();
