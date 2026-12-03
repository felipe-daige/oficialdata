<?php

namespace App\Http\Middleware;

use App\Support\Ficha\MarcaFicha;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * No host da Ficha do Imóvel só responde a Ficha. Molde: `RestringeHostApi`.
 *
 * Sem isto, `fichadoimovel.com.br/app/dashboard` serviria a OficialData inteira pelo domínio da
 * marca nova, que é justamente o que a marca separada existe para evitar. O 404 que sai daqui tem
 * a cara da Ficha (renderizador em `bootstrap/app.php`). `www.` vira 301 para o domínio nu, porque
 * o `Route::domain()` da Ficha só casa sem ele. Sem `FICHA_URL` o middleware é inerte.
 */
class RestringeHostFicha
{
    /**
     * O que responde no host da Ficha, `fnmatch` contra `$request->path()` (sem barra inicial).
     * Os planos seguintes (compra, área do cliente) acrescentam os caminhos deles aqui.
     *
     * @var list<string>
     */
    public const PERMITIDO = [
        '',
        'produtos/*',
        'certidoes',
        'pedidos/*',
        'entrar',
        'entrar/*',
        'criar-conta',
        'senha',
        'senha/*',
        'sair',
        'conta',
        'conta/*',
        'planos',
        'planos/*',
        'convite/*',
        // Saúde e arquivos estáticos (na prática o servidor web entrega antes do PHP).
        'up',
        'robots.txt',
        'favicon.ico',
        'css/*',
        'js/*',
        'build/*',
        'binary_files/*',
        'images/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! MarcaFicha::requisicaoNoHost()) {
            return $next($request);
        }

        if (strcasecmp($request->getHost(), MarcaFicha::dominio()) !== 0) {
            return redirect()->away('https://'.MarcaFicha::dominio().$request->getRequestUri(), 301);
        }

        // Config ligada e cache de rotas antigo: sem a rota da Ficha, `/` cairia na home da
        // OficialData. Fecha em vez de vazar.
        if (! Route::has('ficha.inicio')) {
            abort(404);
        }

        $caminho = $request->path() === '/' ? '' : ltrim($request->path(), '/');

        foreach (self::PERMITIDO as $padrao) {
            if ($caminho === $padrao || ($padrao !== '' && fnmatch($padrao, $caminho))) {
                return $next($request);
            }
        }

        abort(404);
    }
}
