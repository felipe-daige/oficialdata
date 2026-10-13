<?php

namespace App\Services\Relatorios;

use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\FonteRegistry;
use App\Support\Consultas\CustoFonte;
use RuntimeException;

class CustoRelatorio
{
    public static function unitario(string $fonte): float
    {
        $custo = CustoFonte::de($fonte);
        if ($custo === null) {
            throw new RuntimeException('Relatório indisponível: custo da fonte não definido ('.$fonte.').');
        }

        return $custo;
    }

    /** Mantém repetições por pessoa/UF; paginação é reserva, não consumo efetivo. */
    public static function somar(array $fontes, bool $paginar = false): float
    {
        $total = 0.0;
        foreach ($fontes as $chave) {
            $paginas = 1;
            $custo = self::unitario($chave);
            if ($paginar && $custo > 0) {
                $fonte = app(FonteRegistry::class)->get($chave);
                if ($fonte instanceof FontePaginada) {
                    $paginas = min(max(1, (int) config('relatorios.paginas_max_por_tribunal', 20)), $fonte->paginaMaximaConsultavel() ?? PHP_INT_MAX);
                }
            }
            $total += $custo * $paginas;
        }

        return round($total, 2);
    }
}
