<?php

namespace App\Services\Consultas\Geo;

use App\Support\Cnpj;
use App\Support\Documento;
use InvalidArgumentException;

final class DadosMapaRural
{
    /**
     * Uma operação de crédito rural do Sicor. `$detalhe` nulo = operação achada, detalhe não buscado
     * (limite da consulta). O Sicor publica vencimento, nunca quitação.
     *
     * @param  list<array>  $parcelas  glebas da operação achadas no imóvel ou pela busca do CAR
     * @param  bool  $peloCar  a busca do Monitor pelo CAR devolveu a operação (ele não diz se foi declaração ou detecção)
     */
    public static function credito(array $parcelas, ?array $detalhe, bool $peloCar, bool $noImovel, string $hoje): array
    {
        $primeira = $parcelas[0];
        $emissao = self::dataIso($primeira['dtEmissao'] ?? null);
        $vencimento = self::dataIso($detalhe['dtVencimento'] ?? null);
        $propriedades = array_filter((array) ($detalhe['properties'] ?? []), 'is_array');
        $lista = fn (string $campo, ?callable $formato = null) => implode(', ', array_values(array_unique(array_filter(array_map(
            fn ($p) => is_scalar($p[$campo] ?? null) && $p[$campo] !== '' ? ($formato === null ? (string) $p[$campo] : $formato((string) $p[$campo])) : null,
            $propriedades,
        ))))) ?: null;
        $numero = fn (mixed $valor, int $casas = 2) => is_numeric($valor) ? number_format((float) $valor, $casas, ',', '.') : null;
        $alertas = array_filter((array) ($detalhe['creditParcelAlerts'] ?? []), fn ($a) => is_array($a) && ! empty($a['isPropertyIntersection']));

        return [
            'orgao' => 'Sicor (Banco Central)',
            'referencia_bacen' => (string) $primeira['refBacen'].'/'.$primeira['orderNumber'],
            'data_emissao' => $emissao,
            'vencimento' => $vencimento,
            'situacao_credito' => match (true) {
                $vencimento === null => null,
                $vencimento >= $hoje => 'a vencer',
                default => 'vencimento passado; o Sicor não informa quitação',
            },
            'banco' => is_string($detalhe['financialInstitutions']['name'] ?? null) ? $detalhe['financialInstitutions']['name'] : null,
            'segmento' => is_string($detalhe['financialInstitutions']['segment'] ?? null) ? mb_strtolower($detalhe['financialInstitutions']['segment']) : null,
            'fonte_recurso' => is_string($detalhe['resourceSource']['description'] ?? null) ? $detalhe['resourceSource']['description'] : null,
            'valor' => is_numeric($detalhe['vlParcCredito'] ?? null) ? (float) $detalhe['vlParcCredito'] : null,
            'area_financiada' => $numero($detalhe['vlAreaFinanc'] ?? null),
            'juros' => $numero($detalhe['vlJuros'] ?? null),
            'cedula' => is_scalar($detalhe['numCedulaIf'] ?? null) ? (string) $detalhe['numCedulaIf'] : null,
            'cars_declarados' => $lista('cdCar', fn ($c) => strlen($c) > 9 && ! str_contains($c, '-') ? substr($c, 0, 2).'-'.substr($c, 2, 7).'-'.substr($c, 9) : $c),
            'sncr' => $lista('cdSncr'),
            'cib' => $lista('cdCib'),
            'alertas' => $detalhe === null ? null : count($alertas),
            'glebas' => count($parcelas),
            'ligada_ao_car' => $peloCar,
            'gleba_no_imovel' => $noImovel,
            'detalhado' => $detalhe !== null,
        ];
    }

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
                'pessoa' => self::pessoa(...self::autuado($tema, $p)),
            ],
            'autos' => [
                'numero' => $p['num_auto_infracao'] ?? null,
                'serie' => $p['ser_auto_infracao'] ?? null,
                'data' => self::dataArcGis($p['dat_hora_auto_infracao'] ?? null),
                'valor' => $p['val_auto_infracao'] ?? null,
                'infracao' => $p['des_infracao'] ?? $p['des_auto_infracao'] ?? null,
                'situacao' => ($p['sit_cancelado'] ?? null) === 'S' ? 'Cancelado' : ($p['ds_sit_auto_aie'] ?? null),
                'pessoa' => self::pessoa(...self::autuado($tema, $p)),
            ],
            'ucs' => [
                'nome' => $p['nome_uc'] ?? null, 'esfera' => $p['esfera'] ?? null, 'categoria' => $p['categoria'] ?? null,
                'grupo' => $p['grupo'] ?? null, 'gestor' => $p['org_gestor'] ?? null, 'ato_criacao' => $p['cria_ato'] ?? null,
            ],
            'sigef' => [
                'codigo_parcela' => $p['parcela_codigo'] ?? null, 'status' => $p['status'] ?? null,
                'nome' => $p['nome_area'] ?? null, 'matricula' => $p['registro_matricula'] ?? null,
                'cns' => $p['registro_cns'] ?? null, 'transcricao' => $p['transcricao'] ?? null,
                'data_registro' => self::dataIso($p['data_registro'] ?? null),
                'codigo_incra' => $p['codigo_imovel'] ?? null, 'natureza' => $p['natureza'] ?? null,
                'area_informada' => $p['area_hectares'] ?? null,
            ],
            'assentamentos' => [
                'nome' => $p['nome_proje'] ?? null, 'codigo_sipra' => $p['cd_sipra'] ?? null, 'fase' => $p['fase'] ?? null,
                'familias' => $p['num_famili'] ?? null, 'municipio' => $p['municipio'] ?? null,
                'data_obtencao' => self::dataArcGis($p['data_obten'] ?? null), 'area_informada' => $p['area_hecta'] ?? null,
            ],
            'quilombolas' => [
                'nome' => $p['nm_comunid'] ?? $p['nm_tq'] ?? null, 'processo' => $p['nr_process'] ?? null,
                'fase' => $p['fase'] ?? $p['status'] ?? null, 'familias' => $p['nr_familia'] ?? null,
                'municipio' => $p['nm_municip'] ?? null, 'data_titulacao' => self::dataArcGis($p['dt_titulac'] ?? null),
            ],
            'supressao' => [
                'numero' => $p['nu_autorizacao'] ?? null, 'emissor' => $p['nm_orgao'] ?? null,
                'empreendimento' => $p['nm_empreendimento'] ?? null, 'atividade' => $p['tipo_atividade'] ?? null,
                'validade_inicio' => self::dataArcGis($p['dt_valid_inicio'] ?? null),
                'validade_fim' => self::dataArcGis($p['dt_valid_fim'] ?? null),
                'situacao' => $p['status_autorizacao'] ?? null, 'car_autorizacao' => $p['nu_car_imovel'] ?? null,
                'area_informada' => $p['area_pamgia_ha'] ?? null,
            ],
            'terras_indigenas' => [
                'nome' => $p['terrai_nome'] ?? null, 'etnia' => $p['etnia_nome'] ?? null,
                'fase' => $p['fase_ti'] ?? null, 'modalidade' => $p['modalidade_ti'] ?? null,
            ],
            'cars' => [
                'codigo' => $p['cod_imovel'] ?? null, 'situacao' => $p['status_imovel'] ?? $p['ind_status_imovel'] ?? null,
                'area_informada' => $p['area'] ?? $p['num_area_imovel'] ?? null,
            ],
            'prodes' => [
                'ano' => filter_var($p['year'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1900, 'max_range' => 2100]])
                    ?: throw new InvalidArgumentException('Ano PRODES inválido.'),
                'classe' => $p['class_name'] ?? null,
                'area_informada_km2' => $p['area_km'] ?? null,
            ],
        };
    }

    /**
     * Nome e documento de quem o órgão registrou no embargo ou no auto.
     *
     * O documento sai só com dígitos (ou as 14 posições do CNPJ alfanumérico) e precisa fechar o
     * verificador; nulo, curto ou inválido vira null. O valor inteiro serve apenas para agrupar na
     * memória da consulta: o bloco recebe o que `pessoa()` devolve, com o CPF mascarado.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function autuado(string $tema, array $p): array
    {
        [$nome, $documento] = match ($tema) {
            'embargos' => [$p['nome_embargado'] ?? $p['autuado'] ?? null, $p['cpf_cnpj_embargado'] ?? $p['cpf_cnpj'] ?? null],
            'autos' => [$p['nome_infrator'] ?? null, $p['cpf_cnpj_infrator'] ?? null],
        };
        $nome = trim((string) preg_replace('/\s+/u', ' ', (string) $nome));
        $documento = Documento::normalizar(is_scalar($documento) ? (string) $documento : '');

        return [$nome === '' ? null : $nome, Documento::valido($documento) ? $documento : null];
    }

    /**
     * A pessoa como ela vai ao resultado. CNPJ é dado de empresa publicado pelo órgão e sai
     * completo. CPF de terceiro sai só com os seis dígitos do meio (`***.456.789-**`).
     */
    public static function pessoa(?string $nome, ?string $documento): ?array
    {
        if ($nome === null && $documento === null) {
            return null;
        }
        $pj = strlen((string) $documento) === 14;

        return [
            'nome' => $nome,
            'documento' => match (true) {
                $documento === null => null,
                $pj => Cnpj::formatar($documento),
                default => self::cpfMascarado($documento),
            },
            'tipo' => $documento === null ? null : ($pj ? 'PJ' : 'PF'),
        ];
    }

    private static function cpfMascarado(string $cpf): string
    {
        return '***.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-**';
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
