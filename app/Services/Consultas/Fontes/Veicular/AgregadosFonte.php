<?php

namespace App\Services\Consultas\Fontes\Veicular;

/**
 * Agregados (ficha técnica do veículo) (AppConsultaAi `veicular/auto-agregados`, entrada por PLACA). Lê `data.Infos[].Data`. Fora de venda: não está
 * em `advocacia.fontes_publicas_liberadas`.
 */
class AgregadosFonte extends VeicularInfosFonteBase
{
    public function chave(): string
    {
        return 'veicular_agregados';
    }

    public function slug(): string
    {
        return 'veicular/auto-agregados';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_agregados', 2.30);
    }

    protected function resumir(array $secoes): array
    {
        $a = $secoes['Aggregates'] ?? null;
        if (! is_array($a)) {
            return ['veiculo' => null];
        }

        // Sem o documento do faturado: a fonte é de ficha técnica, não de proprietário.
        return ['veiculo' => $this->campos($a, [
            'placa' => 'LicensePlate',
            'marca_modelo' => 'Brand',
            'modelo' => 'Model',
            'ano_fabricacao' => 'ManufactureYear',
            'ano_modelo' => 'ModelYear',
            'cor' => 'Color',
            'combustivel' => 'Fuel',
            'especie' => 'Kind',
            'tipo' => 'VehicleType',
            'carroceria' => 'BodyworkType',
            'chassi' => 'Chassis',
            'motor' => 'EngineNumber',
            'cilindradas' => 'Cylinders',
            'potencia' => 'Potency',
            'peso_bruto' => 'GrossWeight',
            'eixos' => 'AxleQuantity',
            'nacionalidade' => 'Nationality',
            'municipio' => 'City',
            'uf' => 'JurisdictionState',
        ])];
    }
}
