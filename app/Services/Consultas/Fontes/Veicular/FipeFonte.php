<?php

namespace App\Services\Consultas\Fontes\Veicular;

/**
 * Tabela FIPE (AppConsultaAi `veicular/auto-fipe`, entrada por PLACA). Lê `data.Infos[].Data`. Fora de venda: não está
 * em `advocacia.fontes_publicas_liberadas`.
 */
class FipeFonte extends VeicularInfosFonteBase
{
    public function chave(): string
    {
        return 'veicular_fipe';
    }

    public function slug(): string
    {
        return 'veicular/auto-fipe';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_fipe', 2.00);
    }

    protected function resumir(array $secoes): array
    {
        return ['precos' => $this->linhas($secoes['Price'] ?? null, [
            'modelo' => 'ManufacturerModel',
            'ano_modelo' => 'ModelYear',
            'combustivel' => 'Fuel',
            'codigo_fipe' => 'FipeCode',
            'marca' => 'Brand',
            'preco' => 'Price',
            'valor_fipe' => 'FipeValue',
            'referencia' => 'Validity',
        ])];
    }
}
