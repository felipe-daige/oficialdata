<?php

use App\Services\Consultas\Fontes\Advocacia\GeoSampaAreasContaminadasFonte;
use App\Services\Consultas\Providers\GeoSampaProvider;
use Illuminate\Support\Facades\Http;

/**
 * Passivo ambiental do IMÓVEL (município de São Paulo), pelo WFS aberto do GeoSampa.
 *
 * Contrato medido em 2026-09-08 (R$ 0). O que estes casos travam:
 *   1. **é por IMÓVEL, não por nome.** A `cetesb_areas_contaminadas` (DataGEO) casa por razão
 *      social e devolve INDÍCIO; esta responde sobre o lote, que é o que a due diligence pergunta;
 *   2. **duas camadas com naturezas diferentes**: a SVMA cadastra a ÁREA (com contaminante e
 *      classificação), o SIGAC cadastra o PROCESSO administrativo por lote (18.165 registros);
 *   3. **`in_ativo` separa processo vivo de encerrado** — somar os dois diria que um imóvel já
 *      reabilitado continua sob investigação;
 *   4. `"Não"` é STRING nos campos `in_cadastro_*`, como o `"não consta"` do tombamento.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['geosampa_areas_contaminadas']);
    config()->set('consultas.providers.geosampa.base_url', 'https://geosampa.test/geoserver/geoportal/wfs');
    config()->set('consultas.providers.geosampa.max_feicoes', 200);
});

function loteAmbientalFeicao(): array
{
    return [
        'type' => 'Feature',
        'geometry' => [
            'type' => 'Polygon',
            'coordinates' => [[
                [333000.11, 7395000.22],
                [333010.11, 7395000.22],
                [333010.11, 7395010.22],
                [333000.11, 7395000.22],
            ]],
        ],
        'properties' => ['cd_setor_fiscal' => '118', 'cd_quadra_fiscal' => '357', 'cd_lote' => '0011'],
    ];
}

/** Área contaminada da SVMA (smoke real: Oscar Freire, contaminada sob investigação). */
function areaSvmaFeicao(array $sobrescreve = []): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'MultiPolygon', 'coordinates' => []],
        'properties' => array_merge([
            'tx_endereco_area_contaminada' => 'Rua Oscar Freire, 1560',
            'dc_classificacao_area_contaminada' => 'Contaminada Sob Investigação',
            'tx_contaminante' => 'Metais',
            'in_cadastro_cetesb' => 'Sim',
            'in_cadastro_sigac' => 'Não',
            'dc_uso_anterior_geral' => 'Posto de combustível',
            'dt_modificacao_cadastro' => '2026-08-09Z',
        ], $sobrescreve),
    ];
}

/** Processo SIGAC por lote (smoke real: SQL 118.357.0011, atividade potencial, ativo). */
function processoSigacFeicao(array $sobrescreve = []): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'Polygon', 'coordinates' => []],
        'properties' => array_merge([
            'cd_setor_fiscal' => '118',
            'cd_quadra_fiscal' => '357',
            'cd_lote' => '0011',
            'dc_atividade' => 'Atividade potencial',
            'st_processo_area' => '1',
            'in_ativo' => 'S',
            'nr_processo' => null,
        ], $sobrescreve),
    ];
}

function colecaoAmb(array $feicoes): array
{
    return ['type' => 'FeatureCollection', 'totalFeatures' => count($feicoes), 'features' => $feicoes];
}

it('responde sobre o IMÓVEL, somando área contaminada e processo SIGAC', function () {
    Http::fakeSequence()
        ->push(colecaoAmb([loteAmbientalFeicao()]), 200)
        ->push(colecaoAmb([areaSvmaFeicao()]), 200)
        ->push(colecaoAmb([processoSigacFeicao()]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/areas-contaminadas', ['sql' => '11835700110']);

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0);

    $bloco = (new GeoSampaAreasContaminadasFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_areas_contaminadas'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['tem_passivo'])->toBeTrue()
        ->and($bloco['total_registros'])->toBe(2)
        ->and($bloco['registros'][0]['classificacao'])->toBe('Contaminada Sob Investigação')
        ->and($bloco['registros'][0]['contaminante'])->toBe('Metais')
        ->and($bloco['registros'][1]['tipo'])->toContain('SIGAC');
});

it('🔴 processo SIGAC ENCERRADO não conta como passivo ativo', function () {
    Http::fakeSequence()
        ->push(colecaoAmb([loteAmbientalFeicao()]), 200)
        ->push(colecaoAmb([]), 200)
        ->push(colecaoAmb([processoSigacFeicao(['in_ativo' => 'N'])]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/areas-contaminadas', ['sql' => '11835700110']);

    $bloco = (new GeoSampaAreasContaminadasFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_areas_contaminadas'];

    // O histórico APARECE — ele importa para due diligence — mas não diz "há passivo hoje".
    expect($bloco['tem_passivo'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(1)
        ->and($bloco['registros'][0]['situacao'])->toBe('Encerrado')
        ->and($bloco['mensagem'])->toContain('encerrado');
});

it('imóvel limpo: nega sobre o imóvel e não se chama certidão', function () {
    Http::fakeSequence()
        ->push(colecaoAmb([loteAmbientalFeicao()]), 200)
        ->push(colecaoAmb([]), 200)
        ->push(colecaoAmb([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/areas-contaminadas', ['sql' => '11835700110']);

    expect($resposta->status)->toBe('nao_encontrado');

    $bloco = (new GeoSampaAreasContaminadasFonte)
        ->normalizar($resposta->raw, 'nao_encontrado')['geosampa_areas_contaminadas'];

    expect($bloco['tem_passivo'])->toBeFalse()
        ->and($bloco['mensagem'])->toContain('não consta')
        ->and(mb_strtolower($bloco['mensagem']))->not->toContain('certidão negativa');
});

it('🔴 "Não" em in_cadastro_cetesb é ausência, não confirmação', function () {
    Http::fakeSequence()
        ->push(colecaoAmb([loteAmbientalFeicao()]), 200)
        ->push(colecaoAmb([areaSvmaFeicao(['in_cadastro_cetesb' => 'Não'])]), 200)
        ->push(colecaoAmb([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/areas-contaminadas', ['sql' => '11835700110']);

    $bloco = (new GeoSampaAreasContaminadasFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_areas_contaminadas'];

    expect($bloco['registros'][0])->not->toHaveKey('cadastro_cetesb')
        ->and($bloco['cadastrada_na_cetesb'])->toBeFalse();
});

it('é fonte de DADO, aceita PF e PJ e exige o SQL', function () {
    $fonte = new GeoSampaAreasContaminadasFonte;

    expect($fonte->aceitaPessoa())->toEqualCanonicalizing(['PF', 'PJ'])
        ->and($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse()
        ->and($fonte->aplicavelPara(['sql' => '118.357.0011-0']))->toBeTrue()
        ->and($fonte->motivoIndisponivel([]))->toContain('SQL');
});
