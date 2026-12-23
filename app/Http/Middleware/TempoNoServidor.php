<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Diz ao navegador quanto a rota levou, em `Server-Timing` (DevTools, aba Rede, Tempos).
 * Só durações em milissegundos: `app` desde o início da rota e `db` das consultas ao banco
 * nesse intervalo; `total` inclui o boot do PHP quando o `public/index.php` marcou o início.
 * Usado nas leituras da gaveta do Estúdio e na cotação, que o log do nginx não mede.
 */
class TempoNoServidor
{
    public function handle(Request $request, Closure $next): Response
    {
        $inicio = hrtime(true);
        $banco = DB::connection()->totalQueryDuration();
        $resposta = $next($request);
        $tempos = [
            sprintf('app;dur=%.1f', (hrtime(true) - $inicio) / 1e6),
            sprintf('db;dur=%.1f', DB::connection()->totalQueryDuration() - $banco),
        ];
        if (defined('LARAVEL_START')) {
            $tempos[] = sprintf('total;dur=%.1f', (microtime(true) - LARAVEL_START) * 1000);
        }
        $resposta->headers->set('Server-Timing', implode(', ', $tempos));

        return $resposta;
    }
}
