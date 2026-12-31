<?php

namespace App\Services\Api;

/** O que as consultas de capacidade financeira publicam: score com cada negativação, ou a renda estimada. Só os campos vendidos. */
final class CreditoPessoa
{
    /**
     * @param  array<string, mixed>  $bloco  o bloco da fonte em `resultado_dados`
     * @return array<string, mixed>
     */
    public static function montar(string $doc, array $bloco): array
    {
        if ($doc === DocumentosPessoaApi::RENDA) {
            return ['tipo' => 'renda', 'situacao' => ($bloco['status'] ?? null) === 'Positiva' ? 'achou' : 'nada',
                'renda' => $bloco['renda_presumida'] ?? null, 'familiar' => $bloco['renda_familiar'] ?? null,
                'classe' => $bloco['classe_economica'] ?? null, 'profissao' => $bloco['profissao'] ?? null];
        }
        $dividas = array_map(fn (array $d) => ['informante' => $d['informante'] ?? null, 'data' => $d['data_debito'] ?? null,
            'incluida_em' => $d['data_disponibilizacao'] ?? null, 'uf' => $d['uf'] ?? null, 'valor' => $d['valor'] ?? null],
            array_values(array_filter((array) ($bloco['registros'] ?? []), 'is_array')));

        return ['tipo' => 'score', 'situacao' => ($bloco['status'] ?? null) === 'Positiva' ? 'consta' : 'nada',
            'score' => $bloco['score'] ?? null, 'faixa' => $bloco['score_faixa'] ?? null,
            'total' => max((int) ($bloco['total_registros'] ?? 0), count($dividas)), 'valor_total' => $bloco['valor_total'] ?? null,
            'protestos' => (int) ($bloco['protestos_informados'] ?? 0), 'dividas' => $dividas];
    }
}
