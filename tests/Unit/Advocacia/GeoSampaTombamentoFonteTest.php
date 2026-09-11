<?php

use App\Services\Consultas\Fontes\Advocacia\GeoSampaTombamentoFonte;
use App\Services\Consultas\Providers\GeoSampaProvider;
use Illuminate\Support\Facades\Http;

/**
 * Tombamento e patrimônio cultural do município de São Paulo, pelo WFS aberto do GeoSampa.
 *
 * Contrato medido em 2026-09-08 (R$ 0). Armadilhas MEDIDAS na origem, não hipóteses:
 *   1. **`"não consta"` é uma STRING, não `null`.** `tx_resolucao_condephaat: 'não consta'` quer
 *      dizer NÃO tombado por aquele órgão — tratar campo não-vazio como "tem resolução" acusaria
 *      todo imóvel de tombado pelos três;
 *   2. **são 4 camadas, e a diferença entre elas é o parecer inteiro**: `bem_tombado` diz que o
 *      imóvel É tombado; as três envoltórias dizem que ele é VIZINHO de um tombado (restrição de
 *      obra, não proibição de demolir);
 *   3. **uma chamada por camada** — o WFS aceitaria `typeNames=a,b`, mas o WAF da PRODAM rejeita;
 *   4. camada que FALHA aborta tudo: zero por indisponibilidade somado a zero por ausência viraria
 *      "nada consta" sobre um imóvel que ninguém verificou.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['geosampa_tombamento']);
    config()->set('consultas.providers.geosampa.base_url', 'https://geosampa.test/geoserver/geoportal/wfs');
    config()->set('consultas.providers.geosampa.max_feicoes', 200);
});

function loteTombadoFeicao(): array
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
        'properties' => [
            'cd_setor_fiscal' => '018',
            'cd_quadra_fiscal' => '064',
            'cd_lote' => '0017',
            'nm_logradouro_completo' => null,
        ],
    ];
}

/** Bem tombado como a origem devolve (smoke real: lote 018.064.0017, ZEPEC-097, nível P3). */
function bemTombadoFeicao(array $sobrescreve = []): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'Polygon', 'coordinates' => []],
        'properties' => array_merge([
            'nm_area_tombada' => 'Z8-200_ANEXO ITEM 136',
            // O bem tombado carrega o SQL DELE — é o que prova que o tombado é este lote.
            'cd_setor_fiscal' => '018',
            'cd_quadra_fiscal' => '064',
            'cd_lote' => '0017',
            'tx_resolucao_conpresp' => 'RES. 22/16',
            // 🔴 A origem grafa a AUSÊNCIA como texto, não como null.
            'tx_resolucao_condephaat' => 'não consta',
            'tx_resolucao_iphan' => 'não consta',
            'tx_nivel_tombamento' => 'P3',
            'tx_zepec' => 'ZEPEC-097',
            'tx_situacao_tombamento' => 'TOMBADO',
            'nm_endereco' => 'R TESTE, 100',
            'an_tombamento_municipio' => 2016,
        ], $sobrescreve),
    ];
}

function envoltoriaFeicao(string $orgao): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'Polygon', 'coordinates' => []],
        'properties' => [
            'nm_area' => 'R.A.E. CASA DO BANDEIRANTE',
            'tx_resolucao_'.$orgao => 'RES. 14/1992',
            'tx_link_resolucao' => 'https://www.prefeitura.sp.gov.br/x.pdf',
        ],
    ];
}

function colecaoTomb(array $feicoes): array
{
    return ['type' => 'FeatureCollection', 'totalFeatures' => count($feicoes), 'features' => $feicoes];
}

it('consulta as 4 camadas e separa "é tombado" de "é vizinho de tombado"', function () {
    Http::fakeSequence()
        ->push(colecaoTomb([loteTombadoFeicao()]), 200)      // lote
        ->push(colecaoTomb([bemTombadoFeicao()]), 200)       // bem tombado
        ->push(colecaoTomb([envoltoriaFeicao('conpresp')]), 200)
        ->push(colecaoTomb([envoltoriaFeicao('condephaat')]), 200)
        ->push(colecaoTomb([]), 200);                        // IPHAN: nada

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/tombamento', ['sql' => '01806400170']);

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0);

    $bloco = (new GeoSampaTombamentoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_tombamento'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['tombado'])->toBeTrue()
        ->and($bloco['em_area_envoltoria'])->toBeTrue()
        ->and($bloco['total_registros'])->toBe(3);

    // A linha do bem tombado tem de dizer QUE é bem tombado, não só "incidência".
    expect($bloco['registros'][0]['tipo'])->toBe('Bem tombado')
        ->and($bloco['registros'][0]['nivel'])->toBe('P3')
        ->and($bloco['registros'][0]['zepec'])->toBe('ZEPEC-097');
});

it('🔴 "não consta" é ausência, e não vira órgão tombador', function () {
    Http::fakeSequence()
        ->push(colecaoTomb([loteTombadoFeicao()]), 200)
        ->push(colecaoTomb([bemTombadoFeicao()]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/tombamento', ['sql' => '01806400170']);

    $bloco = (new GeoSampaTombamentoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_tombamento'];

    // Só o CONPRESP tombou. CONDEPHAAT e IPHAN grafaram "não consta" e NÃO podem aparecer.
    expect($bloco['orgaos'])->toBe(['CONPRESP'])
        ->and($bloco['registros'][0]['resolucao_conpresp'])->toBe('RES. 22/16')
        ->and($bloco['registros'][0])->not->toHaveKey('resolucao_condephaat')
        ->and($bloco['registros'][0])->not->toHaveKey('resolucao_iphan');
});

it('imóvel livre: não é tombado, não está em envoltória, e não vira certidão', function () {
    Http::fakeSequence()
        ->push(colecaoTomb([loteTombadoFeicao()]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/tombamento', ['sql' => '01806400170']);

    expect($resposta->status)->toBe('nao_encontrado');

    $bloco = (new GeoSampaTombamentoFonte)
        ->normalizar($resposta->raw, 'nao_encontrado')['geosampa_tombamento'];

    expect($bloco['tombado'])->toBeFalse()
        ->and($bloco['em_area_envoltoria'])->toBeFalse()
        ->and($bloco['mensagem'])->toContain('não substitui')
        ->and(mb_strtolower($bloco['mensagem']))->not->toContain('certidão negativa');
});

it('🔴 camada que falha aborta tudo — nunca vira "nada consta" parcial', function () {
    Http::fakeSequence()
        ->push(colecaoTomb([loteTombadoFeicao()]), 200)
        ->push(colecaoTomb([]), 200)
        // A terceira camada cai: sem abortar, o resultado somaria 0 + 0 e diria "não é tombado".
        ->push('<?xml version="1.0"?><ows:ExceptionReport/>', 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/tombamento', ['sql' => '01806400170']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse();
});

it('faz UMA chamada por camada, porque o WAF rejeita typeNames com vírgula', function () {
    Http::fakeSequence()
        ->push(colecaoTomb([loteTombadoFeicao()]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200);

    app(GeoSampaProvider::class)->consultar('geosampa/tombamento', ['sql' => '01806400170']);

    // 1 do lote + 4 camadas.
    expect(Http::recorded())->toHaveCount(5);

    foreach (Http::recorded() as $par) {
        expect((string) ($par[0]->data()['typeNames'] ?? ''))->not->toContain(',');
    }
});

it('é fonte de DADO, aceita PF e PJ e exige o SQL', function () {
    $fonte = new GeoSampaTombamentoFonte;

    expect($fonte->aceitaPessoa())->toEqualCanonicalizing(['PF', 'PJ'])
        ->and($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse()
        ->and($fonte->aplicavelPara(['sql' => '018.064.0017-0']))->toBeTrue()
        ->and($fonte->motivoIndisponivel([]))->toContain('SQL');
});

/**
 * Bem tombado SEM SQL próprio: mobiliário urbano cuja geometria encosta no lote.
 *
 * 🔴 Caso REAL e caro, achado no smoke de 2026-09-08: o lote comum 001.001.0002 voltou "tombado"
 * por causa das **LUMINÁRIAS ORNAMENTAIS DA LIGHT** — 1.772 feições de poste ornamental tombado,
 * todas com `cd_setor_fiscal` VAZIO, que intersectam calçada e lote de meia São Paulo. O parecer
 * diria "o imóvel é tombado" quando o tombado é o POSTE na frente dele.
 */
function bemTombadoSemLoteFeicao(): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'Polygon', 'coordinates' => []],
        'properties' => [
            'nm_area_tombada' => 'LUMINÁRIAS ORNAMENTAIS DA LIGHT',
            'cd_setor_fiscal' => '',
            'cd_quadra_fiscal' => '',
            'cd_lote' => '',
            'tx_resolucao_conpresp' => 'RES. 05/2022',
            'tx_situacao_tombamento' => 'TOMBADO',
        ],
    ];
}

it('🔴 bem tombado VIZINHO não torna o imóvel tombado (as luminárias da Light)', function () {
    Http::fakeSequence()
        ->push(colecaoTomb([loteTombadoFeicao()]), 200)
        ->push(colecaoTomb([bemTombadoSemLoteFeicao()]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/tombamento', ['sql' => '01806400170']);

    $bloco = (new GeoSampaTombamentoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_tombamento'];

    // O achado APARECE — é informação útil — mas NÃO diz que o imóvel é tombado.
    expect($bloco['tombado'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(1)
        ->and($bloco['registros'][0]['tipo'])->toBe('Bem tombado nas proximidades')
        ->and($bloco['mensagem'])->toContain('não consta como tombado');
});

it('🔴 bem tombado COM o SQL do lote consultado torna o imóvel tombado', function () {
    Http::fakeSequence()
        ->push(colecaoTomb([loteTombadoFeicao()]), 200)
        ->push(colecaoTomb([bemTombadoFeicao(), bemTombadoSemLoteFeicao()]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200)
        ->push(colecaoTomb([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/tombamento', ['sql' => '01806400170']);

    $bloco = (new GeoSampaTombamentoFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_tombamento'];

    // O primeiro casa o SQL (018.064.0017); o segundo é a luminária. Um só é "o imóvel".
    expect($bloco['tombado'])->toBeTrue()
        ->and($bloco['registros'][0]['tipo'])->toBe('Bem tombado')
        ->and($bloco['registros'][1]['tipo'])->toBe('Bem tombado nas proximidades');
});
