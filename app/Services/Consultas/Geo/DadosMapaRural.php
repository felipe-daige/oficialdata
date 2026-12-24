<?php

namespace App\Services\Consultas\Geo;

use InvalidArgumentException;

final class DadosMapaRural
{
    public static function daFeicao(string $tema, string $orgao, array $p): array
    {
        return ['orgao' => $orgao] + match ($tema) {
            'embargos' => [
                'numero' => $p['num_tad'] ?? $p['numero_emb'] ?? null,
                'serie' => $p['serie_tad'] ?? $p['serie'] ?? null,
                'data' => isset($p['dat_embargo']) ? self::dataArcGis($p['dat_embargo']) : self::dataIso($p['data'] ?? null),
                'infracao' => $p['des_infracao'] ?? $p['desc_inf_1'] ?? $p['tipo_infra'] ?? $p['des_tad'] ?? null,
                'area_informada' => $p['qtd_area_embargada'] ?? $p['area'] ?? null,
                'processo' => $p['num_processo'] ?? $p['processo'] ?? null,
                'situacao' => $p['julgamento'] ?? null,
                'situacao_desmatamento' => $p['sit_desmatamento'] ?? null,
            ],
            'autos' => [
                'numero' => $p['num_auto_infracao'] ?? null,
                'serie' => $p['ser_auto_infracao'] ?? null,
                'data' => self::dataArcGis($p['dat_hora_auto_infracao'] ?? null),
                'valor' => $p['val_auto_infracao'] ?? null,
                'infracao' => $p['des_infracao'] ?? $p['des_auto_infracao'] ?? null,
                'situacao' => ($p['sit_cancelado'] ?? null) === 'S' ? 'Cancelado' : ($p['ds_sit_auto_aie'] ?? null),
            ],
            'ucs' => [
                'nome' => $p['nome_uc'] ?? null, 'categoria' => $p['categoria'] ?? null,
                'grupo' => $p['grupo'] ?? null, 'ato_criacao' => $p['cria_ato'] ?? null,
            ],
            'terras_indigenas' => [
                'nome' => $p['terrai_nome'] ?? null, 'etnia' => $p['etnia_nome'] ?? null,
                'fase' => $p['fase_ti'] ?? null, 'modalidade' => $p['modalidade_ti'] ?? null,
            ],
            'cars' => [
                'codigo' => $p['cod_imovel'] ?? null, 'situacao' => $p['status_imovel'] ?? null,
                'area_informada' => $p['area'] ?? null,
            ],
            'prodes' => [
                'ano' => filter_var($p['year'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1900, 'max_range' => 2100]])
                    ?: throw new InvalidArgumentException('Ano PRODES inválido.'),
                'data_imagem' => self::dataIso($p['image_date'] ?? null),
                'classe' => $p['class_name'] ?? null,
                'area_informada_km2' => $p['area_km'] ?? null,
            ],
        };
    }

    private static function dataArcGis(mixed $valor): ?string
    {
        return is_numeric($valor) ? gmdate('Y-m-d', (int) ($valor / 1000)) : null;
    }

    private static function dataIso(?string $valor): ?string
    {
        $data = substr($valor ?? '', 0, 10);

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $data, $partes)) {
            return null;
        }

        return checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]) ? $data : null;
    }
}
