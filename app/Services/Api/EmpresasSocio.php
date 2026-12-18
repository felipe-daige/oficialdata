<?php

namespace App\Services\Api;

/** Recorte público do bloco da Receita. Nunca repassar o quadro societário da empresa. */
final class EmpresasSocio
{
    public static function montar(array $bloco, bool $cnpj): array
    {
        $ativas = array_map(self::empresa(...), (array) ($bloco['participacoes'] ?? []));
        $encerradas = array_map(self::empresa(...), (array) ($bloco['encerradas'] ?? []));

        return [
            'situacao' => $ativas || $encerradas ? 'achou' : 'nada',
            'competencia' => $bloco['competencia'] ?? null,
            'confianca' => $cnpj ? 'EXATO' : 'INDICIO',
            'ativas' => $ativas,
            'encerradas' => $encerradas,
        ];
    }

    private static function empresa(array $linha): array
    {
        return [
            'cnpj' => $linha['cnpj'] ?? null,
            'razao_social' => $linha['razao_social'] ?? null,
            'situacao' => $linha['situacao_cadastral'] ?? null,
            'qualificacao' => $linha['qualificacao_descricao'] ?? $linha['qualificacao'] ?? null,
            'entrada' => $linha['data_entrada'] ?? null,
            'saida_detectada_em' => $linha['saida_detectada_em'] ?? null,
            'municipio' => $linha['municipio'] ?? null,
            'uf' => $linha['uf'] ?? null,
        ];
    }
}
