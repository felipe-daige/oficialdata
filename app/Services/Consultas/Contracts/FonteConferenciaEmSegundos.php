<?php

namespace App\Services\Consultas\Contracts;

use Carbon\CarbonInterface;

/**
 * Conferência própria em segundos corridos, independente do expediente da emissão.
 * O limite é uma data: aumentar a frequência não pode esgotar o teto antigo de tentativas
 * em poucos minutos. `maxVerificacoes()` continua sendo usado apenas pelas outras fontes.
 */
interface FonteConferenciaEmSegundos extends FonteDuasEtapas
{
    public function intervaloVerificacaoSegundos(): int;

    public function limiteConferenciaEm(CarbonInterface $protocolado): CarbonInterface;
}
