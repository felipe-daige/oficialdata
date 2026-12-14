<?php

namespace App\Support;

/**
 * Sobe o `memory_limit` do processo até um mínimo, e nunca o abaixa.
 *
 * `ini_set('memory_limit', '512M')` cru vale pelo resto do processo: num worker de fila, ou num
 * processo do Pest que já tinha mais, ele REBAIXA o limite, e o próximo trabalho pesado estoura com
 * erro fatal. Foi o CI de 01 a 02/12/2026: com o Pest em 3 processos, o PDF do BI deixava o processo
 * em 512 MB e um teste seguinte morria com "Allowed memory size", derrubando a suíte inteira.
 */
final class LimiteMemoria
{
    public static function garantir(string $minimo): void
    {
        $atual = self::bytes((string) ini_get('memory_limit'));

        if ($atual === -1 || $atual >= self::bytes($minimo)) {
            return;
        }

        ini_set('memory_limit', $minimo);
    }

    /** Valor do php.ini ("512M", "1G", "2048K") em bytes; "-1" (sem limite) vira -1. */
    public static function bytes(string $valor): int
    {
        $valor = trim($valor);
        if ($valor === '' || $valor === '-1') {
            return -1;
        }
        $n = (int) $valor;

        return match (strtoupper(substr($valor, -1))) {
            'G' => $n * 1073741824,
            'M' => $n * 1048576,
            'K' => $n * 1024,
            default => $n,
        };
    }
}
