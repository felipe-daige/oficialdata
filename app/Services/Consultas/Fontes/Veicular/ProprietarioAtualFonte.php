<?php

namespace App\Services\Consultas\Fontes\Veicular;

/**
 * Proprietário atual do veículo (AppConsultaAi `veicular/auto-proprietario-atual`, entrada por PLACA). Lê `data.Infos[].Data`. Fora de venda: não está
 * em `advocacia.fontes_publicas_liberadas`.
 */
class ProprietarioAtualFonte extends VeicularInfosFonteBase
{
    public function chave(): string
    {
        return 'veicular_proprietario_atual';
    }

    public function slug(): string
    {
        return 'veicular/auto-proprietario-atual';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_proprietario_atual', 2.00);
    }

    protected function resumir(array $secoes): array
    {
        // Expõe o dono de hoje (nome e documento) e o veículo a que se refere: é a finalidade da fonte.
        return ['proprietarios' => $this->linhas($secoes['CurrentOwner'] ?? null, [
            'nome' => 'OwnerName',
            'documento' => 'OwnerDocument',
            'municipio' => 'City',
            'uf' => 'Uf',
            'possuidor_nome' => 'Name',
            'possuidor_documento' => 'Document',
            'placa' => 'Plate',
            'marca_modelo' => 'BrandModel',
            'ano_modelo' => 'ModelYear',
            'atualizado_em' => 'UpdateDate',
        ])];
    }
}
