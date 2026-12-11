<?php

namespace App\Support;

use App\Models\Cliente;

/** Rótulo da origem do cadastro do cliente para exibição no perfil. */
final class ClienteOrigem
{
    /**
     * @return array{label: string, hex: string, arquivo: ?string, url: ?string}
     */
    public static function dados(Cliente $cliente): array
    {
        $tipo = strtoupper(trim((string) $cliente->origem_tipo));

        // A FLAG é a autoridade do vínculo, não uma string. `EnsureEmpresaPropriaExists` cria a
        // empresa própria setando apenas `is_empresa_propria` e nunca escreve `origem_tipo`, então
        // a checagem por `'PROPRIO'` era código morto: a única entidade cujo dono é conhecido por
        // definição — a empresa do próprio usuário — aparecia como origem indefinida.
        //
        // Vem ANTES da procedência de propósito. A empresa própria costuma ser justamente a que tem
        // SPED importado; deixar a importação vencer a rotularia como se fosse mais um cliente da
        // carteira. `is_empresa_propria` responde "de quem é este cadastro", `origem_tipo` responde
        // "por onde ele entrou" — perguntas diferentes, e só a primeira decide o rótulo aqui.
        if ($cliente->is_empresa_propria || $tipo === 'PROPRIO') {
            return self::semImportacao('Empresa própria', '#374151');
        }

        if ($tipo === 'MANUAL') {
            return self::semImportacao('Manual', '#6b7280');
        }

        // Importação SPED/XML: a área fiscal saiu em 10/12/2026 e o vínculo com a importação
        // não existe mais. O rótulo da origem fica, sem link.
        if (str_starts_with($tipo, 'SPED') || str_starts_with($tipo, 'EFD')) {
            return self::semImportacao('EFD', '#4338ca');
        }

        if (in_array($tipo, ['XML', 'NFE', 'NFSE', 'CTE'], true)) {
            return self::semImportacao(self::labelXml($tipo), self::hexXml($tipo));
        }

        return self::semImportacao('Manual', '#6b7280');
    }

    private static function labelXml(string $tipo): string
    {
        return match ($tipo) {
            'NFSE' => 'XML NFS-e',
            'CTE' => 'XML CT-e',
            default => 'XML NF-e',
        };
    }

    private static function hexXml(string $tipo): string
    {
        return match ($tipo) {
            'NFSE' => '#0891b2',
            'CTE' => '#0369a1',
            default => '#0f766e',
        };
    }

    /** @return array{label: string, hex: string, arquivo: null, url: null} */
    private static function semImportacao(string $label, string $hex): array
    {
        return ['label' => $label, 'hex' => $hex, 'arquivo' => null, 'url' => null];
    }
}
