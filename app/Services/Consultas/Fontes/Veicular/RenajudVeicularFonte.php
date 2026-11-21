<?php

namespace App\Services\Consultas\Fontes\Veicular;

/**
 * RENAJUD (restrições judiciais do veículo) (AppConsultaAi `veicular/auto-renajud`, entrada por PLACA). Lê `data.Infos[].Data`. Fora de venda: não está
 * em `advocacia.fontes_publicas_liberadas`.
 */
class RenajudVeicularFonte extends VeicularInfosFonteBase
{
    public function chave(): string
    {
        return 'veicular_renajud';
    }

    public function slug(): string
    {
        return 'veicular/auto-renajud';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_renajud', 5.30);
    }

    protected function resumir(array $secoes): array
    {
        // `existe_renajud` sai das LINHAS da seção `Renajud`, nunca da flag `Restriction.ExistsRenajud`
        // (na amostra a flag é false enquanto a seção traz restrição real).
        $restricoes = $this->linhas($secoes['Renajud'] ?? null, [
            'data' => 'Date',
            'tribunal' => 'Court',
            'vara' => 'Judiciary',
            'processo' => 'Proccess',
            'restricao' => 'Restrictions',
        ]);

        return [
            'existe_renajud' => $restricoes === null ? null : $restricoes !== [],
            'restricoes' => $restricoes,
        ];
    }
}
