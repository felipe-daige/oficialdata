<?php

namespace App\Services\Consultas\Fontes\Veicular;

/**
 * Leilão e score do veículo (AppConsultaAi `veicular/auto-leilao-score`, entrada por PLACA). Lê `data.Infos[].Data`. Fora de venda: não está
 * em `advocacia.fontes_publicas_liberadas`.
 */
class LeilaoScoreFonte extends VeicularInfosFonteBase
{
    public function chave(): string
    {
        return 'veicular_leilao_score';
    }

    public function slug(): string
    {
        return 'veicular/auto-leilao-score';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_leilao_score', 11.20);
    }

    protected function resumir(array $secoes): array
    {
        // Sem amostra no sandbox: expõe as seções da origem como vieram (escalares), sem pessoa.
        return $this->genericas($secoes);
    }
}
