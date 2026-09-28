<?php

namespace App\Support\Egresso;

use GuzzleHttp\TransferStats;
use Illuminate\Support\Facades\Cache;

/**
 * Quanto cada saída paga gasta, por host de origem. Middleware Guzzle GLOBAL: vê o `proxy` de toda
 * requisição do `Http::`, migrada ou não. Aproximação — payload visto pelo curl, sem overhead TLS
 * nem o tráfego que o CapSolver faz pelo nosso proxy. Dia em America/Sao_Paulo, 40 dias de cache.
 * Falhar aqui NUNCA derruba a requisição.
 */
final class ContadorBytes
{
    public static function middleware(): callable
    {
        return static fn (callable $handler) => static function ($request, array $options) use ($handler) {
            $proxy = $options['proxy'] ?? null;

            if (is_string($proxy) && $proxy !== '' && config('egresso.contador.ativo', true)) {
                $anterior = $options['on_stats'] ?? null;
                $host = $request->getUri()->getHost();

                $options['on_stats'] = static function (TransferStats $stats) use ($anterior, $proxy, $host) {
                    self::somar($proxy, $host, $stats);

                    return is_callable($anterior) ? $anterior($stats) : null;
                };
            }

            return $handler($request, $options);
        };
    }

    /** @return array<string, array<string, array{bytes: int, requisicoes: int}>> tipo → host → soma */
    public static function ler(string $dia): array
    {
        $saida = [];

        foreach ((array) Cache::get("egresso:indice:{$dia}", []) as $par) {
            [$tipo, $host] = explode('|', $par, 2);
            $saida[$tipo][$host] = [
                'bytes' => (int) Cache::get("egresso:bytes:{$dia}:{$par}", 0),
                'requisicoes' => (int) Cache::get("egresso:req:{$dia}:{$par}", 0),
            ];
        }

        return $saida;
    }

    private static function somar(string $proxy, string $host, TransferStats $stats): void
    {
        try {
            $dia = now('America/Sao_Paulo')->format('Y-m-d');
            $ttl = now()->addDays((int) config('egresso.contador.dias', 40));
            $par = Saida::tipoDaUrl($proxy).'|'.$host;
            $bytes = (int) ($stats->getHandlerStat('size_download') ?? 0) + (int) ($stats->getHandlerStat('size_upload') ?? 0);

            foreach (["egresso:bytes:{$dia}:{$par}" => $bytes, "egresso:req:{$dia}:{$par}" => 1] as $chave => $soma) {
                Cache::add($chave, 0, $ttl);
                Cache::increment($chave, $soma);
            }

            // Índice do dia. Corrida entre workers só pode perder a PRIMEIRA entrada de um par no
            // dia (a soma continua gravada); aceitável para um instrumento de medição.
            $indice = (array) Cache::get("egresso:indice:{$dia}", []);
            if (! in_array($par, $indice, true)) {
                $indice[] = $par;
                Cache::put("egresso:indice:{$dia}", $indice, $ttl);
            }
        } catch (\Throwable) {
            // Contador é observação: perder uma soma é melhor que perder a consulta.
        }
    }
}
