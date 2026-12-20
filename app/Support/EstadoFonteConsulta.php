<?php

namespace App\Support;

/** Estado visual da resposta; não altera cobrança nem sucesso técnico da execução. */
class EstadoFonteConsulta
{
    public static function classificar(array $bloco): string
    {
        $status = strtoupper(trim((string) ($bloco['status_consulta'] ?? '')));
        $label = str_replace('_', ' ', mb_strtolower(trim((string) ($bloco['badge']['label'] ?? ''))));
        if (! empty($bloco['falha_destacada']) || in_array($status, ['ERRO', 'FALHA', 'FATAL', 'RETRY', 'ERRO_PARTICIPANTE', 'TIMEOUT', 'INDISPONIVEL', 'NAO_CONSULTADA', 'EM_EMISSAO', 'INDETERMINADO'], true)
        ) {
            return 'atencao';
        }
        if (in_array($bloco['chave'] ?? null, ['protestos', 'protestos_resumo'], true)
            && in_array($status, ['SUCESSO', 'NAO_ENCONTRADO'], true) && $label === 'sem protestos') {
            return 'regular';
        }
        if (in_array($status, ['NAO_ENCONTRADO', 'NAO_ENCONTRADA'], true) || preg_match('/n[aã]o encontr|nenhum resultado|sem registro/u', $label)) {
            return 'nao_encontrado';
        }
        if (preg_match('/indetermin|indispon|falh|erro|fora do ar|não conclu|nao conclu|sem emissão|em emissão|pendente|em andamento/u', $label)) {
            return 'atencao';
        }
        // Positiva com efeitos de negativa mantém a semântica canônica de regularidade.
        if (str_contains($label, 'negativa')) {
            return 'regular';
        }
        if (preg_match('/irregular|positiva|inapt|devedor/u', $label)) {
            return 'irregular';
        }
        if (preg_match('/regular|cadastro ativo|^ativ[ao]$|corret[ao]|habilitad/u', $label)) {
            return 'regular';
        }
        if ($label === 'documento disponível' && ! empty($bloco['comprovante_url'])
            && empty($bloco['comprovante_pendente']) && empty($bloco['comprovante_excluido']) && empty($bloco['comprovante_indisponivel'])) {
            return 'documento';
        }

        return match ($bloco['badge']['hex'] ?? null) {
            CertidaoBadge::HEX_IRREGULAR => 'irregular',
            CertidaoBadge::HEX_FALHOU, CertidaoBadge::HEX_ERRO_INTERNO, CertidaoBadge::HEX_INDETERMINADO => 'atencao',
            default => 'informativo',
        };
    }

    /** Um único texto e estado para selo, índice, Panorama e histórico. */
    public static function resultado(array $bloco): array
    {
        $estado = self::classificar($bloco);
        $label = trim((string) ($bloco['badge']['label'] ?? ''));
        $status = strtoupper(trim((string) ($bloco['status_consulta'] ?? '')));
        // Um selo legado Regular não pode esconder uma falha ou ausência efetiva.
        $estadoLabel = self::classificar(['badge' => ['label' => $label]]);
        if (in_array($label, ['', '—', '-'], true)
            || (in_array($estado, ['atencao', 'nao_encontrado'], true) && in_array($estadoLabel, ['regular', 'irregular'], true))
            || ($label === 'Documento disponível' && $estado !== 'documento')) {
            $label = match ($estado) {
                'nao_encontrado' => 'Não encontrado',
                'atencao' => match ($status) {
                    'EM_EMISSAO' => 'Em emissão',
                    'INDETERMINADO' => 'Indeterminada',
                    'INDISPONIVEL' => 'Fonte indisponível',
                    'NAO_CONSULTADA' => 'Não consultada',
                    default => 'Consulta não concluída',
                },
                default => $status === 'SUCESSO' ? 'Consulta concluída' : 'Resposta da fonte',
            };
        }

        return ['estado' => $estado, 'label' => $label, 'hex' => self::hex($estado)];
    }

    /** Desfechos de atenção compartilham a cor, mas conservam seus nomes no resumo. */
    public static function desfecho(array $bloco): string
    {
        $estado = self::classificar($bloco);
        if ($estado !== 'atencao') {
            return $estado;
        }
        $status = strtoupper(trim((string) ($bloco['status_consulta'] ?? '')));
        $label = mb_strtolower((string) ($bloco['badge']['label'] ?? ''));

        return match (true) {
            $status === 'INDETERMINADO', str_contains($label, 'indetermin') => 'indeterminado',
            in_array($status, ['INDISPONIVEL', 'RETRY'], true), (bool) preg_match('/indispon|fora do ar/u', $label) => 'indisponivel',
            in_array($status, ['EM_EMISSAO', 'NAO_CONSULTADA'], true), (bool) preg_match('/pendente|em andamento|em emissão/u', $label) => 'pendente',
            str_contains($label, 'erro interno') => 'erro',
            default => 'falha',
        };
    }

    public static function hex(string $estado): string
    {
        return match ($estado) {
            'regular', 'documento' => '#047857',
            'irregular' => '#dc2626',
            'atencao', 'indeterminado', 'indisponivel', 'pendente', 'falha', 'erro' => '#b45309',
            default => '#64748b',
        };
    }
}
