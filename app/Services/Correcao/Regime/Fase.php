<?php

namespace App\Services\Correcao\Regime;

use Carbon\CarbonInterface;

/**
 * Uma fase da timeline do regime personalizado: índice de correção + juros,
 * a partir de uma data. A 1ª fase tem $inicio = null (aberta no começo).
 */
class Fase
{
    public function __construct(
        public readonly ?string $indice,         // null|'nenhum' = sem correção (fator 1)
        public readonly float $taxaMensal,       // % a.m. (0 = sem juros)
        public readonly bool $composto,
        public readonly ?CarbonInterface $inicio, // null = fase aberta (1ª)
        public readonly ?string $jurosIndice = null, // juros pela série (ex.: 'poupanca'); ignora taxaMensal
    ) {}
}
