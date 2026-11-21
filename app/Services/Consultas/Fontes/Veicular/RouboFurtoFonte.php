<?php

namespace App\Services\Consultas\Fontes\Veicular;

/**
 * Roubo e furto (AppConsultaAi `veicular/auto-roubo-furto`, entrada por PLACA). Lê `data.Infos[].Data`. Fora de venda: não está
 * em `advocacia.fontes_publicas_liberadas`.
 */
class RouboFurtoFonte extends VeicularInfosFonteBase
{
    public function chave(): string
    {
        return 'veicular_roubo_furto';
    }

    public function slug(): string
    {
        return 'veicular/auto-roubo-furto';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_roubo_furto', 6.80);
    }

    protected function resumir(array $secoes): array
    {
        // `existe_roubo_furto` sai das LINHAS de ocorrência, nunca da flag `ExistsTheftRobbery`
        // (a flag da base nacional já contradisse a seção real em outra fonte).
        $g = $this->genericas($secoes);
        $linhas = array_merge([], ...array_values($g['secoes'] ?? []));

        return [
            'existe_roubo_furto' => isset($g['secoes']) ? $linhas !== [] : null,
        ] + $g;
    }
}
