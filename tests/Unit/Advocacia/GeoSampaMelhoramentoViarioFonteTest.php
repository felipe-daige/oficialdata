<?php

use App\Services\Consultas\Fontes\Advocacia\GeoSampaMelhoramentoViarioFonte;
use App\Services\Consultas\Providers\GeoSampaProvider;
use Illuminate\Support\Facades\Http;

/**
 * Melhoramento viário do município de São Paulo, servido pelo WFS público do GeoSampa.
 *
 * Contrato medido em 2026-09-08 (R$ 0, WFS 2.0.0 aberto, sem token). Cada caso aqui é uma
 * armadilha MEDIDA na origem, não hipótese:
 *   1. a consulta é ESPACIAL e leva DUAS chamadas — o SQL vira geometria em `lote_cidadao`, e só
 *      então se pergunta o que incide sobre ela;
 *   2. o SQL de São Paulo é `setor(3) + quadra(3) + lote(4) + dígito(1)`, e a origem guarda os
 *      pedaços em colunas SEPARADAS e zero-padded — filtrar pelos 11 dígitos juntos casa ZERO;
 *   3. a coluna de geometria chama `ge_poligono`, não `geom`: `geom` devolve
 *      `Illegal property name` dentro de um `200`;
 *   4. **lote não encontrado ≠ lote livre.** SQL de outro município, digitado errado ou fora da
 *      base devolve zero feições — ler isso como "não incide" afirmaria ausência de desapropriação
 *      viária sobre um imóvel que nunca foi consultado;
 *   5. `ows:ExceptionReport` chega dentro de um `200` — é `retry`, jamais "não incide";
 *   6. a origem não emite documento nenhum: nada aqui pode se chamar certidão.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['geosampa_melhoramento_viario']);
    config()->set('consultas.providers.geosampa.base_url', 'https://geosampa.test/geoserver/geoportal/wfs');
    config()->set('consultas.providers.geosampa.max_feicoes', 200);
});

/** O lote como a origem devolve (colhido do smoke real de 2026-09-08, SQL 001.001.0002). */
function loteGeoSampaFeicao(array $sobrescreve = []): array
{
    return [
        'type' => 'Feature',
        'geometry' => [
            'type' => 'Polygon',
            'coordinates' => [[
                [332969.66094369, 7395409.20520022],
                [332979.66094369, 7395409.20520022],
                [332979.66094369, 7395419.20520022],
                [332969.66094369, 7395409.20520022],
            ]],
        ],
        'properties' => array_merge([
            'cd_identificador' => 2054979,
            'cd_setor_fiscal' => '001',
            'cd_quadra_fiscal' => '001',
            'cd_lote' => '0002',
            'cd_digito_sql' => null,
            'tx_tipo_lote' => 'MUNICIPAL',
            'nm_logradouro_completo' => null,
            'qt_area_terreno' => null,
            'qt_area_construida' => null,
        ], $sobrescreve),
    ];
}

/** Uma lei de melhoramento como a origem devolve (mesmo smoke: o lote 001.001.0002 INCIDE). */
function leiMelhoramentoFeicao(array $sobrescreve = []): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'Polygon', 'coordinates' => []],
        'properties' => array_merge([
            'cd_identificador_lei_vigente_etl' => 1052,
            'cd_numero_lei_vigente' => 105,
            'an_lei_melhoramento_vigente' => 1941,
            'tx_dc_tipo_norma' => 'DECRETO LEI',
            'tx_descricao_tipo_melhoramento' => 'Viário',
            'nr_folha_lei_vigente' => 3225,
            'tp_classe_lei_melhoramento' => 'T1070',
            'dc_complemento_lei_melhoramento' => '99',
            'dt_carga' => '2026-05-26Z',
        ], $sobrescreve),
    ];
}

function colecaoGeoSampa(array $feicoes): array
{
    return [
        'type' => 'FeatureCollection',
        'totalFeatures' => count($feicoes),
        'features' => $feicoes,
    ];
}

it('resolve o SQL em geometria e devolve a lei que incide sobre o lote', function () {
    Http::fakeSequence()
        ->push(colecaoGeoSampa([loteGeoSampaFeicao()]), 200)
        ->push(colecaoGeoSampa([leiMelhoramentoFeicao()]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/melhoramento-viario', ['sql' => '00100100021']);

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0);

    $bloco = (new GeoSampaMelhoramentoViarioFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_melhoramento_viario'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['total_registros'])->toBe(1)
        ->and($bloco['registros'][0]['norma'])->toBe('DECRETO LEI 105/1941')
        ->and($bloco['registros'][0]['tipo'])->toBe('Viário');
});

it('filtra o lote pelos pedaços do SQL, nunca pelos 11 dígitos juntos', function () {
    Http::fakeSequence()
        ->push(colecaoGeoSampa([loteGeoSampaFeicao()]), 200)
        ->push(colecaoGeoSampa([]), 200);

    app(GeoSampaProvider::class)->consultar('geosampa/melhoramento-viario', ['sql' => '00100100021']);

    Http::assertSent(function ($request) {
        $filtro = urldecode((string) ($request->data()['cql_filter'] ?? ''));

        return str_contains($filtro, "cd_setor_fiscal='001'")
            && str_contains($filtro, "cd_quadra_fiscal='001'")
            && str_contains($filtro, "cd_lote='0002'")
            && ! str_contains($filtro, '00100100021');
    });
});

it('pergunta a incidência pela coluna ge_poligono, porque geom devolve Illegal property name', function () {
    Http::fakeSequence()
        ->push(colecaoGeoSampa([loteGeoSampaFeicao()]), 200)
        ->push(colecaoGeoSampa([]), 200);

    app(GeoSampaProvider::class)->consultar('geosampa/melhoramento-viario', ['sql' => '00100100021']);

    $intersecta = collect(Http::recorded())->contains(function ($par) {
        $filtro = urldecode((string) ($par[0]->data()['cql_filter'] ?? ''));

        return str_contains($filtro, 'INTERSECTS(ge_poligono');
    });

    expect($intersecta)->toBeTrue();
});

it('diz que NAO INCIDE quando o lote existe e nada o atinge, sem chamar de certidão', function () {
    Http::fakeSequence()
        ->push(colecaoGeoSampa([loteGeoSampaFeicao()]), 200)
        ->push(colecaoGeoSampa([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/melhoramento-viario', ['sql' => '00100100021']);

    expect($resposta->status)->toBe('nao_encontrado');

    $bloco = (new GeoSampaMelhoramentoViarioFonte)
        ->normalizar($resposta->raw, 'nao_encontrado')['geosampa_melhoramento_viario'];

    expect($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco['total_registros'])->toBe(0)
        ->and(mb_strtolower($bloco['mensagem']))->toContain('não incide')
        // A ressalva é obrigatória: dizer que NÃO substitui a certidão é o que impede o parecer
        // de tratar um casamento espacial como documento com fé pública.
        ->and($bloco['mensagem'])->toContain('não substitui a Certidão')
        ->and(mb_strtolower($bloco['mensagem']))->not->toContain('certidão negativa');
});

it('🔴 lote NAO encontrado é erro_participante (estorna), jamais "não incide"', function () {
    // SQL de outro município, ou digitado errado: a base é da capital e devolve zero feições.
    //
    // `erro_participante` e não `indeterminado` de propósito: `indeterminado` está em
    // `DesfechoLoteResolver::META_ENTREGUE` e COBRA, enquanto aqui não se respondeu nada sobre
    // imóvel nenhum. É a origem recusando o alvo — o mesmo lugar do 608/620, e o único dos dois
    // que devolve o dinheiro.
    Http::fakeSequence()->push(colecaoGeoSampa([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/melhoramento-viario', ['sql' => '99999999999']);

    expect($resposta->status)->toBe('erro_participante')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->mensagem)->not->toContain('não incide');
});

it('🔴 ExceptionReport dentro de um 200 é retry, nunca "não incide"', function () {
    Http::fake([
        '*' => Http::response('<?xml version="1.0"?><ows:ExceptionReport><ows:ExceptionText>'
            .'Illegal property name: geom</ows:ExceptionText></ows:ExceptionReport>', 200),
    ]);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/melhoramento-viario', ['sql' => '00100100021']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse();
});

it('não sai da porta sem SQL — e a fonte diz por quê', function () {
    $fonte = new GeoSampaMelhoramentoViarioFonte;

    expect($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('SQL');
});

it('é fonte de DADO e nunca cobra do provedor', function () {
    $fonte = new GeoSampaMelhoramentoViarioFonte;

    Http::fakeSequence()
        ->push(colecaoGeoSampa([loteGeoSampaFeicao()]), 200)
        ->push(colecaoGeoSampa([leiMelhoramentoFeicao()]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/melhoramento-viario', ['sql' => '00100100021']);

    // Dado aberto: o provedor não cobra. Preço de VENDA mora em advocacia.precos, nunca aqui.
    expect($resposta->price)->toBe(0.0)
        ->and($resposta->billable)->toBeFalse()
        ->and($fonte->aceitaPessoa())->toEqualCanonicalizing(['PF', 'PJ']);
});

/**
 * Lote grande demais para a URL: o filtro cai para a ENVOLTÓRIA.
 *
 * 🔴 A degradação é segura numa direção só, e é isso que estes dois casos travam: a envoltória
 * CONTÉM o lote, então zero com envoltória é um "não incide" EXATO, e resultado positivo vira
 * "pode incidir". O contrário (simplificar para dentro) produziria falso NEGATIVO — dizer "não
 * incide" sobre imóvel atingido, o erro que não se pode cometer num parecer de escritura.
 *
 * Medido em 2026-09-08: o pior lote da base (SQL 133.290.0005, 211 mil m²) tem 1.483 vértices e
 * 50 KB de WKT; a origem derrubava a conexão (`cURL error 56`), e o WAF da PRODAM **recusa POST**.
 */
function loteGiganteGeoSampa(int $vertices = 2000): array
{
    $anel = [];

    for ($i = 0; $i < $vertices; $i++) {
        $anel[] = [332969.66 + $i, 7395409.20 + $i];
    }

    $anel[] = $anel[0];

    // 🔴 `array_merge`, NUNCA o operador `+`: o `+` não sobrescreve chave que já existe, e
    // `loteGeoSampaFeicao()` já traz `geometry` — o polígono gigante seria descartado em SILÊNCIO e
    // o teste passaria a exercitar o lote pequeno. Ver memory `feedback-array-mais-nao-sobrescreve`.
    return array_merge(loteGeoSampaFeicao(), [
        'geometry' => ['type' => 'Polygon', 'coordinates' => [$anel]],
    ]);
}

it('🔴 lote grande cai para a envoltória e MARCA o resultado como aproximado', function () {
    Http::fakeSequence()
        ->push(colecaoGeoSampa([loteGiganteGeoSampa()]), 200)
        ->push(colecaoGeoSampa([leiMelhoramentoFeicao()]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/melhoramento-viario', ['sql' => '13329000051']);

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['precisao'])->toBe('aproximada');

    // A envoltória tem 5 pontos (4 cantos + fecho) e cabe em qualquer URL.
    $ultimo = collect(Http::recorded())->last();
    $filtro = urldecode((string) ($ultimo[0]->data()['cql_filter'] ?? ''));

    expect(strlen($filtro))->toBeLessThan(6000)
        ->and($filtro)->toContain('INTERSECTS(ge_poligono, POLYGON((');

    $bloco = (new GeoSampaMelhoramentoViarioFonte)
        ->normalizar($resposta->raw, 'sucesso')['geosampa_melhoramento_viario'];

    // "pode incidir", nunca "incide": a envoltória só erra para MAIS, e o texto erra junto.
    expect($bloco['mensagem'])->toContain('pode incidir')
        ->and($bloco['mensagem'])->toContain('APROXIMADA')
        ->and($bloco['precisao'])->toBe('aproximada');
});

it('🔴 zero pela envoltória é "não incide" EXATO, porque a envoltória contém o lote', function () {
    Http::fakeSequence()
        ->push(colecaoGeoSampa([loteGiganteGeoSampa()]), 200)
        ->push(colecaoGeoSampa([]), 200);

    $resposta = app(GeoSampaProvider::class)
        ->consultar('geosampa/melhoramento-viario', ['sql' => '13329000051']);

    expect($resposta->status)->toBe('nao_encontrado');

    $bloco = (new GeoSampaMelhoramentoViarioFonte)
        ->normalizar($resposta->raw, 'nao_encontrado')['geosampa_melhoramento_viario'];

    // Nada de ressalva de aproximação aqui: nada intersecta a envoltória ⇒ nada intersecta o lote.
    expect(mb_strtolower($bloco['mensagem']))->toContain('não incide')
        ->and($bloco['mensagem'])->not->toContain('APROXIMADA');
});

it('arredonda a coordenada a 2 casas — em UTM isso é centímetro, e encolhe a URL ~35%', function () {
    Http::fakeSequence()
        ->push(colecaoGeoSampa([loteGeoSampaFeicao()]), 200)
        ->push(colecaoGeoSampa([]), 200);

    app(GeoSampaProvider::class)->consultar('geosampa/melhoramento-viario', ['sql' => '00100100021']);

    $ultimo = collect(Http::recorded())->last();
    $filtro = urldecode((string) ($ultimo[0]->data()['cql_filter'] ?? ''));

    expect($filtro)->toContain('332969.66')
        ->and($filtro)->not->toContain('332969.66094369');
});
