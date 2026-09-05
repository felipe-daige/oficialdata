<?php

namespace App\Services\Correcao\Regime;

use Carbon\CarbonInterface;

interface RegimeCalculo
{
    /**
     * Aplica correção + juros a um lançamento, da data $de até $ate.
     *
     * @param  bool  $rendeJuros  false para custas/despesas (só corrigem).
     * @param  CarbonInterface  $deJuros  Data de início dos juros; null = usa $de.
     * @return array{correcao_cents:int,juros_cents:int,indice_label:string,defasado:bool,corrigido_ate:?string,erro:?string}
     */
    public function aplicar(
        int $valorCents,
        ?CarbonInterface $de,
        CarbonInterface $ate,
        bool $rendeJuros,
        ?CarbonInterface $deJuros = null,
    ): array;

    public function rotulo(): string;

    public function baseLegal(): string;
}
