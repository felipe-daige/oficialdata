<?php

use App\Services\Consultas\Fontes\Advocacia\GeoSampaMetroCptmFonte;
use App\Services\Consultas\Providers\GeoSampaProvider;
use Illuminate\Support\Facades\Http;

/**
 * Metrô e CPTM sobre o imóvel (município de São Paulo), pelo WFS aberto do GeoSampa.
 *
 * Contrato medido em 2026-09-08 (R$ 0). O que estes casos travam:
 *   1. 🔴 **a planilha pede PROTOCOLO do Metrô/CPTM, e a camada não o entrega** — toda resposta
 *      carrega a ressalva de triagem, inclusive a negativa;
 *   2. 🔴 **nenhuma camada por `bbox`** — a `area_influencia_metro` tem uma feição de 34 km × 21 km
 *      e as linhas são `ge_linha`: a caixa cobre meia cidade;
 *   3. traçado PROJETADO e faixa de influência são coisas diferentes, e a projetada vem primeiro
 *      por ser onde a desapropriação ainda vai acontecer.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['geosampa_metro_cptm']);
    config()->set('consultas.providers.geosampa.base_url', 'https://geosampa.test/geoserver/geoportal/wfs');
    config()->set('consultas.providers.geosampa.max_feicoes', 200);
});

function loteMetroFeicao(): array
{
    return [
        'type' => 'Feature',
        'geometry' => [
            'type' => 'Polygon',
            'coordinates' => [[
                [350170.11, 7395220.22],
                [350180.11, 7395220.22],
                [350180.11, 7395230.22],
                [350170.11, 7395220.22],
            ]],
        ],
        'properties' => ['cd_setor_fiscal' => '308', 'cd_quadra_fiscal' => '126', 'cd_lote' => '0001'],
    ];
}

function influenciaMetroFeicao(): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'Polygon', 'coordinates' => []],
        'properties' => ['tx_aviso' => 'Área de influência das instalações metro'],
    ];
}

/** Linha projetada como a origem devolve (smoke real: lote 308.126.0001 sob a Linha 6). */
function linhaProjetadaFeicao(array $sobrescreve = []): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'LineString', 'coordinates' => []],
        'properties' => array_merge([
            'nr_nome_linha' => 'LINHA 6 - LARANJA',
            'nm_linha_metro_trem' => 'LARANJA',
            'nm_empresa_metro_trem' => 'LINHAUNI',
        ], $sobrescreve),
    ];
}

function colecaoMetro(array $feicoes): array
{
    return ['type' => 'FeatureCollection', 'totalFeatures' => count($feicoes), 'features' => $feicoes];
}

it('separa traçado PROJETADO de faixa de influência, e nomeia a linha', function () {
    Http::fakeSequence()
        ->push(colecaoMetro([loteMetroFeicao()]), 200)
        ->push(colecaoMetro([influenciaMetroFeicao()]), 200)  // influência metrô
        ->push(colecaoMetro([]), 200)                          // influência CPTM
        ->push(colecaoMetro([linhaProjetadaFeicao()]), 200)    // linha metrô projetada
        ->push(colecaoMetro([]), 200);                         // linha trem projetada

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/metro-cptm', ['sql' => '30812600010']);

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0);

    $bloco = (new GeoSampaMetroCptmFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_metro_cptm'];

    expect($bloco['sobre_linha_projetada'])->toBeTrue()
        ->and($bloco['em_area_de_influencia'])->toBeTrue()
        ->and($bloco['linhas'])->toBe(['LINHA 6 - LARANJA'])
        // A projetada vem primeiro: é onde a desapropriação ainda vai acontecer.
        ->and($bloco['mensagem'])->toStartWith('O lote é atravessado por TRAÇADO DE LINHA PROJETADA');
});

it('🔴 o aviso da origem VAI no resumo — é ele que diz a quem recorrer', function () {
    // Medido em 2026-09-08: a feição da Linha 6 traz "Solicitamos que sua consulta seja formalizada
    // pelo canal oficial da Concessionária Linha Universidade, pelo telefone … e-mail …". Descartar
    // esse texto deixaria o comprador com o problema e sem a porta.
    $avisoLinha6 = 'O terreno/imóvel pesquisado encontra-se dentro da área de influência do '
        .'empreendimento da Linha 6 de Metrô de São Paulo. Solicitamos que sua consulta seja '
        .'formalizada pelo canal oficial da Concessionária Linha Universidade.';

    Http::fakeSequence()
        ->push(colecaoMetro([loteMetroFeicao()]), 200)
        ->push(colecaoMetro([['type' => 'Feature', 'geometry' => ['type' => 'Polygon', 'coordinates' => []],
            'properties' => ['tx_aviso' => $avisoLinha6]]]), 200)
        ->push(colecaoMetro([]), 200)
        ->push(colecaoMetro([]), 200)
        ->push(colecaoMetro([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/metro-cptm', ['sql' => '30812600010']);

    $bloco = (new GeoSampaMetroCptmFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_metro_cptm'];

    expect($bloco['mensagem'])->toContain('Orientação da origem')
        ->and($bloco['mensagem'])->toContain('Concessionária Linha Universidade');
});

it('🔴 a ressalva de TRIAGEM aparece inclusive na negativa', function () {
    Http::fakeSequence()
        ->push(colecaoMetro([loteMetroFeicao()]), 200)
        ->push(colecaoMetro([]), 200)
        ->push(colecaoMetro([]), 200)
        ->push(colecaoMetro([]), 200)
        ->push(colecaoMetro([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/metro-cptm', ['sql' => '30812600010']);

    expect($resposta->status)->toBe('nao_encontrado');

    $bloco = (new GeoSampaMetroCptmFonte)
        ->normalizar($resposta->raw, 'nao_encontrado')['geosampa_metro_cptm'];

    // Sem esta ressalva, um "nada consta" dispensaria o requerimento que o parecer exige.
    expect($bloco['em_area_de_influencia'])->toBeFalse()
        ->and($bloco['mensagem'])->toContain('TRIAGEM')
        ->and($bloco['mensagem'])->toContain('protocolo')
        ->and(mb_strtolower($bloco['mensagem']))->not->toContain('certidão');
});

it('🔴 NENHUMA camada usa BBOX — a área de influência do Metrô tem 34 km', function () {
    Http::fakeSequence()
        ->push(colecaoMetro([loteMetroFeicao()]), 200)
        ->push(colecaoMetro([]), 200)
        ->push(colecaoMetro([]), 200)
        ->push(colecaoMetro([]), 200)
        ->push(colecaoMetro([]), 200);

    app(GeoSampaProvider::class)->consultar('geosampa/metro-cptm', ['sql' => '30812600010']);

    foreach (collect(Http::recorded())->skip(1) as $par) {
        $filtro = urldecode((string) ($par[0]->data()['cql_filter'] ?? ''));

        expect($filtro)->not->toStartWith('BBOX(');
    }
});

it('é fonte de DADO, aceita PF e PJ e exige o SQL', function () {
    $fonte = new GeoSampaMetroCptmFonte;

    expect($fonte->aceitaPessoa())->toEqualCanonicalizing(['PF', 'PJ'])
        ->and($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse()
        ->and($fonte->aplicavelPara(['sql' => '308.126.0001-0']))->toBeTrue()
        ->and($fonte->motivoIndisponivel([]))->toContain('SQL');
});
