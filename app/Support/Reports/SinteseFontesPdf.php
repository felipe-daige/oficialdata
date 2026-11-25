<?php

namespace App\Support\Reports;

use App\Support\CertidaoBadge;

/** Agrupa os badges já classificados pelo presenter; não interpreta respostas da origem. */
final class SinteseFontesPdf
{
    public static function de(array $blocos): array
    {
        $grupos = ['apontamentos' => [], 'pendencias' => [], 'dados' => []];

        foreach ($blocos as $indice => $bloco) {
            $hex = $bloco['badge']['hex'] ?? null;
            $grupo = match ($hex) {
                CertidaoBadge::HEX_IRREGULAR => 'apontamentos',
                CertidaoBadge::HEX_INDETERMINADO, CertidaoBadge::HEX_FALHOU, CertidaoBadge::HEX_ERRO_INTERNO => 'pendencias',
                default => 'dados',
            };
            $rotulo = $bloco['badge']['label'] ?? 'Dados retornados';
            $fatos = [];
            foreach ($bloco['itens'] ?? [] as $item) {
                if (preg_match('/valor|negativaç|inscriç|matrícula|total de registros/iu', $item['label'] ?? '')) {
                    $fatos[] = $item['label'].': '.$item['valor'];
                }
            }
            $grupos[$grupo][] = ($bloco['titulo'] ?? 'Fonte').' - '.$rotulo
                .($fatos ? ' · '.implode(' · ', $fatos) : '')
                .' (resultado '.($indice + 1).')';
        }

        return $grupos;
    }

    /** Separa ressalvas explícitas dos gatilhos existentes sem mudar cor ou parecer. */
    public static function gatilhos(array $gatilhos): array
    {
        $grupos = ['apontamentos' => [], 'pendencias' => []];
        foreach ($gatilhos as $gatilho) {
            $pendencia = preg_match('/não respondeu|não trouxe resposta|não estimou|não informou o polo|não foi possível conferir|não conseguimos ler|não pôde ser feita|deixou campos em branco/iu', $gatilho['texto'] ?? '') === 1;
            $grupos[$pendencia ? 'pendencias' : 'apontamentos'][] = $gatilho;
        }

        return $grupos;
    }
}
