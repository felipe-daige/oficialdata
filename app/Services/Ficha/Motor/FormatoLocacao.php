<?php

namespace App\Services\Ficha\Motor;

use App\Support\Documento;
use RuntimeException;

/** O pedido do Posso alugar? da Ficha no corpo da API do relatório do inquilino (docs/plataforma/api/relatorios.md). */
final class FormatoLocacao
{
    /** @return array<string, mixed> documento, nome, uf, aluguel, aceite, finalidade e o fiador, quando há */
    public static function de(array $dados): array
    {
        $documento = (string) data_get($dados, 'pessoa.documento');
        if (! Documento::valido($documento)) {
            throw new RuntimeException('Confira o CPF ou CNPJ do inquilino.');
        }

        return array_filter([
            'documento' => $documento,
            'nome' => (string) data_get($dados, 'pessoa.nome'),
            'uf' => (string) $dados['uf'],
            'aluguel' => (float) $dados['aluguel'],
            'aceite' => true,
            'finalidade' => (string) data_get($dados, 'pessoa.finalidade'),
            'fiador' => isset($dados['fiador']) ? (array) $dados['fiador'] : null,
        ], fn ($v) => $v !== null);
    }
}
