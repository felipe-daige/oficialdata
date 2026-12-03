<?php

namespace App\Services\Ficha\Motor;

use App\Support\Documento;
use RuntimeException;

/** O pedido de busca de bens da Ficha no formato do R3. */
final class FormatoBens
{
    /** @return array{tipo: string, documento: string, tipo_pessoa: string, nome: string, ufs: list<string>, finalidade: string} */
    public static function de(array $dados): array
    {
        $documento = (string) data_get($dados, 'pessoa.documento');
        if (! Documento::valido($documento)) {
            throw new RuntimeException('Confira o CPF ou CNPJ da pessoa pesquisada.');
        }

        return ['tipo' => 'bens', 'documento' => $documento, 'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ',
            'nome' => (string) data_get($dados, 'pessoa.nome'), 'ufs' => (array) $dados['ufs'], 'finalidade' => (string) data_get($dados, 'pessoa.finalidade')];
    }
}
