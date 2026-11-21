<?php

namespace App\Services\Consultas\Fontes\Veicular;

/**
 * Sinistro (histórico de sinistro/perda) (AppConsultaAi `veicular/auto-sinistro-v2`, entrada por PLACA). Lê `data.Infos[].Data`. Fora de venda: não está
 * em `advocacia.fontes_publicas_liberadas`.
 */
class SinistroFonte extends VeicularInfosFonteBase
{
    public function chave(): string
    {
        return 'veicular_sinistro';
    }

    public function slug(): string
    {
        return 'veicular/auto-sinistro-v2';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_sinistro', 5.30);
    }

    protected function resumir(array $secoes): array
    {
        // Sem amostra no sandbox: expõe as seções da origem como vieram (escalares), sem pessoa.
        return $this->genericas($secoes);
    }
}
