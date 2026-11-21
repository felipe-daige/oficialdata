<?php

namespace App\Services\Consultas\Fontes\Veicular;

/**
 * Recall (campanhas de chamada do fabricante) (AppConsultaAi `veicular/auto-recall`, entrada por PLACA). Lê `data.Infos[].Data`. Fora de venda: não está
 * em `advocacia.fontes_publicas_liberadas`.
 */
class RecallFonte extends VeicularInfosFonteBase
{
    public function chave(): string
    {
        return 'veicular_recall';
    }

    public function slug(): string
    {
        return 'veicular/auto-recall';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_recall', 1.50);
    }

    protected function resumir(array $secoes): array
    {
        // Sem amostra no sandbox: expõe as seções da origem como vieram (escalares), sem pessoa.
        return $this->genericas($secoes);
    }
}
