<?php

use App\Services\Consultas\Fontes\Advocacia\GeoSampaGeotecnicoFonte;
use App\Services\Consultas\Providers\GeoSampaProvider;
use Illuminate\Support\Facades\Http;

/**
 * Restrições geotécnicas do terreno (município de São Paulo), pelo WFS aberto do GeoSampa.
 *
 * Contrato medido em 2026-09-08 (R$ 0). O que estes casos travam:
 *   1. **a carta geotécnica é CARACTERIZAÇÃO, não restrição.** Todo lote coberto tem uma unidade
 *      geotécnica; contá-la como restrição diria que todo imóvel de São Paulo tem problema;
 *   2. **e a ausência dela também não é "sem restrição"** — a carta não cobre a cidade inteira
 *      (medido: 2 de 3 pontos distantes sem cobertura);
 *   3. **`AREA ENCERRADA` e `AREA EM MONITORAMENTO` não são risco ativo** — a escala ativa é
 *      R1..R4, mesma armadilha do `in_ativo` do SIGAC;
 *   4. `area_risco_geologico` responde a `BBOX`, **não** a `INTERSECTS` (defeito da origem).
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['geosampa_geotecnico']);
    config()->set('consultas.providers.geosampa.base_url', 'https://geosampa.test/geoserver/geoportal/wfs');
    config()->set('consultas.providers.geosampa.max_feicoes', 200);
});

function loteGeotecnicoFeicao(): array
{
    return [
        'type' => 'Feature',
        'geometry' => [
            'type' => 'Polygon',
            'coordinates' => [[
                [340870.11, 7390085.22],
                [340890.11, 7390085.22],
                [340890.11, 7390105.22],
                [340870.11, 7390085.22],
            ]],
        ],
        'properties' => ['cd_setor_fiscal' => '118', 'cd_quadra_fiscal' => '357', 'cd_lote' => '0011'],
    ];
}

/** Unidade geotécnica como a origem devolve (smoke real: unidade IV, alta aptidão). */
function cartaGeotecnicaFeicao(array $sobrescreve = []): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'MultiPolygon', 'coordinates' => []],
        'properties' => array_merge([
            'tx_unidade_geotecnica' => 'IV',
            'tx_tipo_rocha' => 'Lamitos arenosos e arenitos',
            'tx_tipo_relevo' => 'Colinas',
            'tx_aptidao_geotecnica_urbanizacao' => 'Áreas em contexto de colinas, geralmente de alta aptidão.',
            'dt_atualizacao' => '2024-05-27Z',
        ], $sobrescreve),
    ];
}

function soloMoleFeicao(): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'MultiPolygon', 'coordinates' => []],
        'properties' => ['nm_tipo_feicao' => 'Solo Mole', 'dt_atualizacao' => '2024-05-27Z'],
    ];
}

function riscoGeologicoFeicao(array $sobrescreve = []): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'Polygon', 'coordinates' => []],
        'properties' => array_merge([
            'nm_area_risco' => 'AVENIDA SANTO AFONSO I',
            'tx_grau_de_risco_geologico' => 'r3',
            'tx_tipo_processo_geologico' => 'ESCORREGAMENTO',
            'qt_moradia' => 42,
            'dt_vistoria' => '2025-03-11Z',
        ], $sobrescreve),
    ];
}

function colecaoGeo(array $feicoes): array
{
    return ['type' => 'FeatureCollection', 'totalFeatures' => count($feicoes), 'features' => $feicoes];
}

it('🔴 unidade geotécnica sozinha é caracterização, NÃO restrição', function () {
    Http::fakeSequence()
        ->push(colecaoGeo([loteGeotecnicoFeicao()]), 200)
        ->push(colecaoGeo([cartaGeotecnicaFeicao()]), 200)  // carta
        ->push(colecaoGeo([]), 200)                          // solo mole
        ->push(colecaoGeo([]), 200);                         // risco

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/geotecnico', ['sql' => '11835700110']);

    $bloco = (new GeoSampaGeotecnicoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_geotecnico'];

    // Todo lote coberto tem unidade. Se ela contasse, todo imóvel de SP teria "restrição".
    expect($bloco['tem_restricao'])->toBeFalse()
        ->and($bloco['unidades_geotecnicas'])->toBe(['IV'])
        ->and($bloco['total_registros'])->toBe(1)
        ->and(mb_strtolower($bloco['mensagem']))->toContain('não foram identificadas restrições');
});

it('solo mole e risco geológico ATIVO são restrição, com o grau traduzido', function () {
    Http::fakeSequence()
        ->push(colecaoGeo([loteGeotecnicoFeicao()]), 200)
        ->push(colecaoGeo([cartaGeotecnicaFeicao()]), 200)
        ->push(colecaoGeo([soloMoleFeicao()]), 200)
        ->push(colecaoGeo([riscoGeologicoFeicao()]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/geotecnico', ['sql' => '11835700110']);

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse();

    $bloco = (new GeoSampaGeotecnicoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_geotecnico'];

    expect($bloco['tem_restricao'])->toBeTrue()
        ->and($bloco['total_registros'])->toBe(3)
        ->and($bloco['restricoes_ativas'])->toBe(2);

    $risco = collect($bloco['registros'])->firstWhere('tipo', 'Área de risco geológico');

    // "r3" sozinho não diz nada a quem lê o parecer.
    expect($risco['grau'])->toBe('R3 — alto')
        ->and($risco['processo'])->toBe('ESCORREGAMENTO');
});

it('🔴 AREA ENCERRADA não é risco ativo, mas continua no histórico', function () {
    Http::fakeSequence()
        ->push(colecaoGeo([loteGeotecnicoFeicao()]), 200)
        ->push(colecaoGeo([]), 200)
        ->push(colecaoGeo([]), 200)
        ->push(colecaoGeo([riscoGeologicoFeicao(['tx_grau_de_risco_geologico' => 'AREA ENCERRADA'])]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/geotecnico', ['sql' => '11835700110']);

    $bloco = (new GeoSampaGeotecnicoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_geotecnico'];

    expect($bloco['tem_restricao'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(1)
        ->and($bloco['registros'][0]['grau'])->toBe('Área encerrada')
        ->and($bloco['mensagem'])->toContain('encerrada');
});

it('🔴 lote SEM cobertura da carta não vira "sem restrição" por omissão', function () {
    Http::fakeSequence()
        ->push(colecaoGeo([loteGeotecnicoFeicao()]), 200)
        ->push(colecaoGeo([]), 200)   // a carta NÃO cobre a cidade inteira
        ->push(colecaoGeo([]), 200)
        ->push(colecaoGeo([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/geotecnico', ['sql' => '11835700110']);

    expect($resposta->status)->toBe('nao_encontrado');

    $bloco = (new GeoSampaGeotecnicoFonte)
        ->normalizar($resposta->raw, 'nao_encontrado')['geosampa_geotecnico'];

    expect($bloco['tem_restricao'])->toBeFalse()
        ->and($bloco)->not->toHaveKey('unidades_geotecnicas')
        // O texto tem de dizer que a carta pode não cobrir, senão silêncio vira atestado.
        ->and($bloco['mensagem'])->toContain('não cobre todo o município');
});

it('consulta o risco geológico por DWITHIN, porque a camada não responde a INTERSECTS', function () {
    Http::fakeSequence()
        ->push(colecaoGeo([loteGeotecnicoFeicao()]), 200)
        ->push(colecaoGeo([]), 200)
        ->push(colecaoGeo([]), 200)
        ->push(colecaoGeo([]), 200);

    app(GeoSampaProvider::class)->consultar('geosampa/geotecnico', ['sql' => '11835700110']);

    $ultimo = collect(Http::recorded())->last();
    $filtro = urldecode((string) ($ultimo[0]->data()['cql_filter'] ?? ''));

    // 🔴 DWITHIN e não BBOX: a caixa de uma feição grande cobre meia cidade (a área de
    // influência do Metrô tem uma de 34 km × 21 km). DWITHIN é preciso — provado com controle
    // positivo em 2026-09-08.
    expect($filtro)->toStartWith('DWITHIN(ge_poligono,')
        ->and($filtro)->toContain('0.5, meters');
});

it('é fonte de DADO, aceita PF e PJ e exige o SQL', function () {
    $fonte = new GeoSampaGeotecnicoFonte;

    expect($fonte->aceitaPessoa())->toEqualCanonicalizing(['PF', 'PJ'])
        ->and($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse()
        ->and($fonte->aplicavelPara(['sql' => '118.357.0011-0']))->toBeTrue()
        ->and($fonte->motivoIndisponivel([]))->toContain('SQL');
});

it('🔴 lote que cruza DUAS unidades geotécnicas reporta as duas', function () {
    // Medido em 2026-09-08: o lote 001.001.0002 cruza a I (sedimento aluvial de planície, que pesa
    // na fundação) e a IV. Reportar só a primeira esconderia metade do terreno.
    Http::fakeSequence()
        ->push(colecaoGeo([loteGeotecnicoFeicao()]), 200)
        ->push(colecaoGeo([
            cartaGeotecnicaFeicao(['tx_unidade_geotecnica' => 'I', 'tx_tipo_relevo' => 'Planícies']),
            cartaGeotecnicaFeicao(),
        ]), 200)
        ->push(colecaoGeo([]), 200)
        ->push(colecaoGeo([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/geotecnico', ['sql' => '11835700110']);

    $bloco = (new GeoSampaGeotecnicoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_geotecnico'];

    expect($bloco['unidades_geotecnicas'])->toBe(['I', 'IV'])
        ->and($bloco['mensagem'])->toContain('atravessa as unidades geotécnicas I e IV');
});
