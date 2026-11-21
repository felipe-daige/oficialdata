<?php

namespace App\Services\Consultas\Fontes\Veicular;

/**
 * RENAINF (infrações de trânsito) (AppConsultaAi `veicular/auto-renainf`, entrada por PLACA). Lê `data.Infos[].Data`. Fora de venda: não está
 * em `advocacia.fontes_publicas_liberadas`.
 */
class RenainfFonte extends VeicularInfosFonteBase
{
    public function chave(): string
    {
        return 'veicular_renainf';
    }

    public function slug(): string
    {
        return 'veicular/auto-renainf';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_renainf', 5.30);
    }

    protected function resumir(array $secoes): array
    {
        return ['infracoes' => $this->linhas($secoes['Renainf'] ?? null, [
            'auto' => 'InfringementAuto',
            'infracao' => 'Infringement',
            'data' => 'InfringementDate',
            'orgao' => 'ActuatingOrgan',
            'codigo' => 'NotificationInfringementCode',
            'data_pagamento' => 'PaymentDate',
            'valor_pago' => 'PaymentPaidValue',
            'observacao' => 'Observation',
        ])];
    }
}
