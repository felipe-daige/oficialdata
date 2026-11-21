<?php

namespace App\Services\Consultas\Fontes\Veicular;

use App\Services\Consultas\Fontes\FonteAppConsultaAiBase;

/**
 * Consulta Veicular Nacional (AppConsultaAi `veicular/consulta-veicular`, entrada por PLACA).
 * Lê `data.retorno.veiculo`. Não devolve proprietário nem chassi/renavam: só o que identifica o
 * veículo, suas restrições e os indicadores. Fora de venda até haver preço (não está em
 * `advocacia.fontes_publicas_liberadas`).
 */
class ConsultaVeicularNacionalFonte extends FonteAppConsultaAiBase
{
    private const INDICADORES = ['rouboFurto', 'leilao', 'renajud', 'recall', 'sinistro'];

    public function chave(): string
    {
        return 'veicular_base_nacional';
    }

    public function slug(): string
    {
        return 'veicular/consulta-veicular';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_base_nacional', 1.70);
    }

    protected function entrada(): string
    {
        return self::ENTRADA_PLACA;
    }

    protected function mapearSucesso(array $data): array
    {
        $v = $data['retorno']['veiculo'] ?? null;
        if (! is_array($v) || $v === []) {
            return ['status' => 'INDETERMINADO', 'mensagem' => 'A origem respondeu sem dados do veículo.'];
        }

        $ind = is_array($v['indicadores'] ?? null) ? $v['indicadores'] : [];
        $indicadores = [];
        foreach (self::INDICADORES as $nome) {
            $indicadores[$nome] = (bool) ($ind[$nome] ?? false);
        }

        $restricoes = array_values(array_unique(array_filter(
            array_map(fn ($r) => $this->texto($r), is_array($v['restricoes'] ?? null) ? $v['restricoes'] : []),
        )));

        return [
            'status' => 'Positiva',
            'placa' => $this->texto($v['placa'] ?? null),
            'uf' => $this->texto($v['uf'] ?? null),
            'marca' => $this->texto($v['marca'] ?? null),
            'modelo' => $this->texto($v['modelo'] ?? null),
            'anoFabricacao' => $this->texto($v['anoFabricacao'] ?? null),
            'anoModelo' => $this->texto($v['anoModelo'] ?? null),
            'cor' => $this->texto($v['cor'] ?? null),
            'combustivel' => $this->texto($v['combustivel'] ?? null),
            'situacaoVeiculo' => $this->texto($v['situacaoVeiculo'] ?? null),
            'restricoes' => $restricoes,
        ] + $indicadores;
    }
}
