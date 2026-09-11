<?php

use App\Services\Consultas\Fontes\Advocacia\GeoSampaDesapropriacaoFonte;
use App\Services\Consultas\Providers\GeoSampaProvider;
use Illuminate\Support\Facades\Http;

/**
 * Desapropriação do IMÓVEL (município de São Paulo), pelo WFS aberto do GeoSampa.
 *
 * Contrato medido em 2026-09-08 (R$ 0). Armadilhas MEDIDAS na origem:
 *   1. 🔴 **`dt_vigencia_dispositivo_legal` é ENTRADA EM VIGOR, não caducidade** — em 3.605 de 3.786
 *      ela cai no mesmo ano do decreto, e em 116 de 144 é idêntica à publicação. A origem não diz
 *      quando o decreto caduca;
 *   2. 🔴 **a caducidade é inferência LEGAL a partir do ano** (5 anos, art. 10 do DL 3.365/41). Sem
 *      ela o acervo — que guarda plantas desde 1917 — acusa praticamente todo lote da capital, que
 *      foi o que o smoke devolveu antes da correção: 3 de 3;
 *   3. `sg_tipo_planta` vem com espaços à direita (`'PD        '`);
 *   4. `planta_expropriatoria_indireta_pd` responde a `BBOX`, não a `INTERSECTS`.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['geosampa_desapropriacao']);
    config()->set('consultas.providers.geosampa.base_url', 'https://geosampa.test/geoserver/geoportal/wfs');
    config()->set('consultas.providers.geosampa.max_feicoes', 200);
});

function loteDesapFeicao(): array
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
        'properties' => ['cd_setor_fiscal' => '089', 'cd_quadra_fiscal' => '529', 'cd_lote' => '0001'],
    ];
}

function plantaDesapFeicao(array $sobrescreve = []): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'Polygon', 'coordinates' => []],
        'properties' => array_merge([
            'nm_planta_desap' => '33212',
            // A origem grafa com espaços à direita.
            'sg_tipo_planta' => 'PD        ',
            'nr_dispositivo_legal' => '59598',
            'an_dispositivo_legal' => 2020,
            'dt_publicacao_decreto' => '2020-05-08Z',
            'dt_vigencia_dispositivo_legal' => null,
            'dc_status_planta_terreno' => 'Público',
            'tx_caminho_decreto' => '/decretos/59598.pdf',
        ], $sobrescreve),
    ];
}

function colecaoDesap(array $feicoes): array
{
    return ['type' => 'FeatureCollection', 'totalFeatures' => count($feicoes), 'features' => $feicoes];
}

it('🔴 decreto velho está CADUCO por lei, e fica no histórico', function () {
    Http::fakeSequence()
        ->push(colecaoDesap([loteDesapFeicao()]), 200)
        ->push(colecaoDesap([plantaDesapFeicao([
            'dt_vigencia_dispositivo_legal' => '1951-08-01Z',
            'an_dispositivo_legal' => 1951,
        ])]), 200)
        ->push(colecaoDesap([]), 200)
        ->push(colecaoDesap([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/desapropriacao', ['sql' => '08952900010']);

    $bloco = (new GeoSampaDesapropriacaoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_desapropriacao'];

    expect($bloco['tem_desapropriacao'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(1)
        ->and($bloco['registros'][0]['situacao'])->toBe('Prazo de caducidade vencido')
        // A data da origem é a ENTRADA EM VIGOR, e é assim que a coluna se chama.
        ->and($bloco['registros'][0]['em_vigor_desde'])->toBe('01/08/1951')
        ->and($bloco['mensagem'])->toContain('DL 3.365/41');
});

it('🔴 ano do decreto AUSENTE conta como potencial, nunca como ausência', function () {
    Http::fakeSequence()
        ->push(colecaoDesap([loteDesapFeicao()]), 200)
        ->push(colecaoDesap([plantaDesapFeicao(['an_dispositivo_legal' => null])]), 200)
        ->push(colecaoDesap([]), 200)
        ->push(colecaoDesap([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/desapropriacao', ['sql' => '08952900010']);

    $bloco = (new GeoSampaDesapropriacaoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_desapropriacao'];

    expect($bloco['tem_desapropriacao'])->toBeTrue()
        ->and($bloco['registros'][0]['situacao'])->toBe('Ano do decreto não informado')
        ->and($bloco['registros'][0]['decreto'])->toBe('Decreto 59598')
        // O tipo tem de vir sem os espaços da origem.
        ->and($bloco['registros'][0]['planta'])->toBe('PD 33212')
        ->and($bloco['mensagem'])->toContain('confira o dispositivo');
});

it('decreto RECENTE está dentro do prazo legal de 5 anos', function () {
    Http::fakeSequence()
        ->push(colecaoDesap([loteDesapFeicao()]), 200)
        ->push(colecaoDesap([plantaDesapFeicao([
            'an_dispositivo_legal' => (int) now()->format('Y'),
        ])]), 200)
        ->push(colecaoDesap([]), 200)
        ->push(colecaoDesap([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/desapropriacao', ['sql' => '08952900010']);

    $bloco = (new GeoSampaDesapropriacaoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_desapropriacao'];

    expect($bloco['tem_desapropriacao'])->toBeTrue()
        ->and($bloco['registros'][0]['situacao'])->toBe('Dentro do prazo legal')
        ->and($bloco['mensagem'])->toContain('CONSTA');
});

it('imóvel livre: nega e não se chama certidão', function () {
    Http::fakeSequence()
        ->push(colecaoDesap([loteDesapFeicao()]), 200)
        ->push(colecaoDesap([]), 200)
        ->push(colecaoDesap([]), 200)
        ->push(colecaoDesap([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/desapropriacao', ['sql' => '08952900010']);

    expect($resposta->status)->toBe('nao_encontrado');

    $bloco = (new GeoSampaDesapropriacaoFonte)
        ->normalizar($resposta->raw, 'nao_encontrado')['geosampa_desapropriacao'];

    expect($bloco['tem_desapropriacao'])->toBeFalse()
        ->and($bloco['mensagem'])->toContain('não substitui')
        ->and(mb_strtolower($bloco['mensagem']))->not->toContain('certidão negativa');
});

it('consulta a expropriatória indireta por DWITHIN, que é a que não responde a INTERSECTS', function () {
    Http::fakeSequence()
        ->push(colecaoDesap([loteDesapFeicao()]), 200)
        ->push(colecaoDesap([]), 200)
        ->push(colecaoDesap([]), 200)
        ->push(colecaoDesap([]), 200);

    app(GeoSampaProvider::class)->consultar('geosampa/desapropriacao', ['sql' => '08952900010']);

    $ultimo = collect(Http::recorded())->last();
    $filtro = urldecode((string) ($ultimo[0]->data()['cql_filter'] ?? ''));

    // 🔴 DWITHIN e não BBOX: a caixa de uma feição grande cobre meia cidade (a área de
    // influência do Metrô tem uma de 34 km × 21 km). DWITHIN é preciso — provado com controle
    // positivo em 2026-09-08.
    expect($filtro)->toStartWith('DWITHIN(ge_poligono,')
        ->and($filtro)->toContain('0.5, meters');
});

it('é fonte de DADO, aceita PF e PJ e exige o SQL', function () {
    $fonte = new GeoSampaDesapropriacaoFonte;

    expect($fonte->aceitaPessoa())->toEqualCanonicalizing(['PF', 'PJ'])
        ->and($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse()
        ->and($fonte->aplicavelPara(['sql' => '089.529.0001-0']))->toBeTrue()
        ->and($fonte->motivoIndisponivel([]))->toContain('SQL');
});

it('🔴 ano SUJO da origem (2, 5705) não vira decreto de verdade', function () {
    Http::fakeSequence()
        ->push(colecaoDesap([loteDesapFeicao()]), 200)
        ->push(colecaoDesap([
            plantaDesapFeicao(['an_dispositivo_legal' => 2]),
            plantaDesapFeicao(['an_dispositivo_legal' => 5705]),
        ]), 200)
        ->push(colecaoDesap([]), 200)
        ->push(colecaoDesap([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/desapropriacao', ['sql' => '08952900010']);

    $bloco = (new GeoSampaDesapropriacaoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_desapropriacao'];

    // Ano implausível cai em indefinida — e indefinida conta como potencial, não como caduco.
    expect($bloco['registros'][0]['situacao'])->toBe('Ano do decreto não informado')
        ->and($bloco['registros'][1]['situacao'])->toBe('Ano do decreto não informado')
        ->and($bloco['tem_desapropriacao'])->toBeTrue();
});
