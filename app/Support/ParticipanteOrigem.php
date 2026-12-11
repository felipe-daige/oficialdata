<?php

namespace App\Support;

use App\Models\Participante;

/**
 * Fonte única da origem exibível do participante.
 *
 * Os vínculos com as importações (SPED/XML, apagadas com a área fiscal em 10/12/2026) vencem
 * o campo legado; `null` nunca significa cadastro manual.
 */
final class ParticipanteOrigem
{
    /**
     * @return array{label: string, hex: string, arquivo: ?string, url: ?string}
     */
    public static function dados(Participante $participante): array
    {
        $tipo = strtoupper(trim((string) $participante->origem_tipo));
        $arquivoRef = trim((string) data_get($participante->origem_ref, 'arquivo')) ?: null;

        // Participante criado por importação SPED ou XML (área fiscal apagada em 10/12/2026): a
        // origem continua dita, mas sem link, porque a importação não existe mais.
        if ($participante->importacao_efd_id || str_starts_with($tipo, 'SPED')) {
            return match ($tipo) {
                'SPED_EFD_CONTRIB' => ['label' => 'EFD PIS/COFINS', 'hex' => '#7c3aed'],
                'SPED_EFD_FISCAL' => ['label' => 'EFD ICMS/IPI', 'hex' => '#4338ca'],
                default => ['label' => 'EFD', 'hex' => '#4338ca'],
            } + ['arquivo' => $arquivoRef, 'url' => null];
        }

        if ($participante->importacao_xml_id) {
            return [
                'label' => self::labelXml($tipo),
                'hex' => self::hexXml($tipo),
                'arquivo' => $arquivoRef,
                'url' => null,
            ];
        }

        // Alvo guardado a partir do canvas de investigação: a origem é a DILIGÊNCIA, e o badge
        // leva de volta ao quadro onde o documento apareceu — sem isso, o participante que o
        // usuário guardou no meio de uma rede vira uma linha sem contexto na lista.
        if ($tipo === 'INVESTIGACAO') {
            $investigacaoId = (int) data_get($participante->origem_ref, 'investigacao_id');

            return [
                'label' => 'Investigação',
                'hex' => '#1e4679',
                'arquivo' => trim((string) data_get($participante->origem_ref, 'investigacao_nome')) ?: null,
                'url' => $investigacaoId > 0
                    ? route('app.investigacao.show', $investigacaoId, false)
                    : null,
            ];
        }

        $origem = match ($tipo) {
            'XML', 'NFE' => ['label' => 'XML NF-e', 'hex' => '#0f766e'],
            'NFSE' => ['label' => 'XML NFS-e', 'hex' => '#0891b2'],
            'CTE' => ['label' => 'XML CT-e', 'hex' => '#0369a1'],
            'PROPRIO' => ['label' => 'Empresa própria', 'hex' => '#374151'],
            'MANUAL' => ['label' => 'Manual', 'hex' => '#6b7280'],
            default => ['label' => 'Não informada', 'hex' => '#9ca3af'],
        };

        return $origem + ['arquivo' => $arquivoRef, 'url' => null];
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
}
