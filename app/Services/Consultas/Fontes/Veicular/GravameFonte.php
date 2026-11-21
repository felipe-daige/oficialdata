<?php

namespace App\Services\Consultas\Fontes\Veicular;

/**
 * Gravame (alienação fiduciária) (AppConsultaAi `veicular/auto-gravame`, entrada por PLACA). Lê `data.Infos[].Data`. Fora de venda: não está
 * em `advocacia.fontes_publicas_liberadas`.
 */
class GravameFonte extends VeicularInfosFonteBase
{
    public function chave(): string
    {
        return 'veicular_gravame';
    }

    public function slug(): string
    {
        return 'veicular/auto-gravame';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_gravame', 5.90);
    }

    protected function resumir(array $secoes): array
    {
        return ['gravames' => $this->linhas($secoes['Gravame'] ?? null, [
            'numero' => 'GravameNumber',
            'agente' => 'AgentName',
            'agente_documento' => 'AgentDocument',
            'situacao' => 'StatusGravame',
            'situacao_veiculo' => 'VehicleStatus',
            'data_contrato' => 'ContractDate',
            'vencimento_contrato' => 'ContractExpirationDate',
            'inclusao' => 'GravameIncludedDate',
            'uf' => 'GravameUf',
        ])];
    }
}
