<?php

use App\Services\Consultas\Fontes\Advocacia\CetesbAreasContaminadasFonte;
use App\Services\Consultas\Providers\DataGeoProvider;
use Illuminate\Support\Facades\Http;

/**
 * CETESB — áreas contaminadas, servidas pelo DataGEO. Contrato medido em 2026-08-26 (R$ 0, WFS
 * público). Cada caso aqui é uma armadilha MEDIDA na base, não hipótese:
 *   1. **não existe CNPJ na base** — a busca é por nome, e o resultado é indício;
 *   2. a razão social do alvo traz sufixo societário que a origem grafa de outro jeito
 *      (`EATON LTDA.` com ponto, `S/A` com barra), então o filtro usa o NÚCLEO;
 *   3. `Municipio` é acentuado e comparado como texto: `SAO PAULO` casaria ZERO, `SÃO PAULO` casa
 *      2.765 — por isso o filtro vai como esqueleto (`S__ P__L_`), que casa as duas grafias;
 *   4. município de alvo de FORA de SP nunca entra no filtro: a base é paulista, e o zero viraria
 *      um "nada consta" falso;
 *   5. `CEP` vem com 7 e 8 dígitos, com e sem hífen; `Data_Classificacao` tem ano impossível em 3
 *      linhas (`2102`, `3024`, `9022`) e formato `Mon d yyyy` em inglês;
 *   6. `ExceptionReport` chega dentro de um `200` — é `retry`, jamais "nada consta".
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cetesb_areas_contaminadas']);
    config()->set('consultas.providers.datageo.base_url', 'https://datageo.test/geoserver/datageo/ows');
    config()->set('consultas.providers.datageo.max_feicoes', 200);
});

/** Uma feição como a origem devolve (colhida do smoke real de 2026-08-26). */
function areaContaminadaFeicao(array $sobrescreve = []): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'Point', 'coordinates' => [-49.01712969, -22.30721553]],
        'properties' => array_merge([
            'OBJECTID' => 2463,
            'Razao_Social' => 'MONDELEZ BRASIL LTDA',
            'Atividade' => 'Gomas de mascar, chicletes; Fabricação de',
            'Classificacao_Atual' => 'Área Reabilitada para o Uso Declarado (AR)',
            'Data_Classificacao' => 'Jan  9 2023 12:00AM',
            'Grupo_Contaminante' => 'METAIS',
            'Contaminante' => '',
            'Data_Atualizacao' => 'Jun 10 2026  5:49PM',
            'Meios_Impactados' => 'Águas Subterrâneas/Solo Superficial (DENTRO)',
            'Endereco' => 'RUA JOAQUIM MARQUES DE FIGUEIREDO, 08-99',
            'Localizacao' => 'RUA JOAQUIM MARQUES DE FIGUEIREDO, 08-99',
            'Complemento' => '',
            'Bairro' => '',
            'Distrito' => '',
            'CEP' => '17034-290',
            'Municipio' => 'BAURU',
        ], $sobrescreve),
    ];
}

function areasContaminadasResposta(array $feicoes, ?int $total = null): array
{
    return [
        'type' => 'FeatureCollection',
        'totalFeatures' => $total ?? count($feicoes),
        'features' => $feicoes,
    ];
}

it('achata cada área numa linha, com CEP, datas e coordenadas tratados', function () {
    $bloco = (new CetesbAreasContaminadasFonte)->normalizar([
        'nome_pesquisado' => 'MONDELEZ BRASIL',
        'total_areas' => 1,
        'areas_detalhadas' => 1,
        'areas_omitidas' => 0,
        'areas' => [areaContaminadaFeicao()['properties'] + ['latitude' => -22.30721553, 'longitude' => -49.01712969]],
    ], 'sucesso')['cetesb_areas_contaminadas'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['total_areas'])->toBe(1)
        ->and($bloco['registros'])->toHaveCount(1);

    $linha = $bloco['registros'][0];

    expect($linha['area'])->toBe('MONDELEZ BRASIL LTDA')
        ->and($linha['municipio'])->toBe('BAURU')
        ->and($linha['cep'])->toBe('17034-290')
        ->and($linha['classificacao_em'])->toBe('09/01/2023')
        ->and($linha['atualizado_em'])->toBe('10/06/2026')
        // `Contaminante` vem vazia na maior parte da base: quem tem conteúdo é o GRUPO.
        ->and($linha['grupo_contaminante'])->toBe('METAIS')
        ->and($linha['coordenadas'])->toBe('-22.307216, -49.017130')
        // Campo vazio não vira coluna vazia — some da linha.
        ->and($linha)->not->toHaveKey('bairro');

    expect($bloco['classificacoes'])->toBe(['Área Reabilitada para o Uso Declarado (AR)' => 1]);
});

it('diz na mensagem que o casamento é por nome, e não afirma regularidade', function () {
    $fonte = new CetesbAreasContaminadasFonte;

    $sucesso = $fonte->normalizar([
        'nome_pesquisado' => 'MONDELEZ BRASIL',
        'total_areas' => 3,
        'areas' => [areaContaminadaFeicao()['properties']],
    ], 'sucesso')['cetesb_areas_contaminadas'];

    expect($sucesso['mensagem'])->toContain('3 áreas')
        ->and($sucesso['mensagem'])->toContain('NOME');

    $negativa = $fonte->normalizar([
        'nome_pesquisado' => 'ACME',
    ], 'nao_encontrado')['cetesb_areas_contaminadas'];

    expect($negativa['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($negativa['total_areas'])->toBe(0)
        // A negativa NÃO pode virar atestado: ausência num cadastro de UM estado, casado por nome,
        // não é ausência de passivo ambiental.
        ->and($negativa['mensagem'])->toContain('não atesta ausência de passivo ambiental')
        ->and($negativa['mensagem'])->not->toContain('regular ');
});

it('mantém a data crua quando a origem devolve ano impossível', function () {
    $bloco = (new CetesbAreasContaminadasFonte)->normalizar([
        'nome_pesquisado' => 'ACME',
        'total_areas' => 1,
        'areas' => [areaContaminadaFeicao(['Data_Classificacao' => 'Jan  9 9022 12:00AM'])['properties']],
    ], 'sucesso')['cetesb_areas_contaminadas'];

    expect($bloco['registros'][0]['classificacao_em'])->toBe('Jan  9 9022 12:00AM');
});

it('marca as áreas que passaram do teto de detalhamento', function () {
    $bloco = (new CetesbAreasContaminadasFonte)->normalizar([
        'nome_pesquisado' => 'POSTO',
        'total_areas' => 3401,
        'areas_omitidas' => 3201,
        'areas' => [areaContaminadaFeicao()['properties']],
    ], 'sucesso')['cetesb_areas_contaminadas'];

    expect($bloco['total_areas'])->toBe(3401)
        ->and($bloco['areas_detalhadas'])->toBe(1)
        ->and($bloco['mensagem'])->toContain('3201 área(s) não foram detalhadas');
});

it('descasca o sufixo societário antes de pesquisar', function () {
    $fonte = new CetesbAreasContaminadasFonte;

    expect($fonte->params(['razao_social' => 'EATON LTDA.'])['nome'])->toBe('EATON')
        ->and($fonte->params(['razao_social' => 'PETROBRAS DISTRIBUIDORA S/A'])['nome'])->toBe('PETROBRAS DISTRIBUIDORA')
        ->and($fonte->params(['razao_social' => 'ACME COMERCIO EM RECUPERACAO JUDICIAL'])['nome'])->toBe('ACME COMERCIO')
        // Corte na CAUDA, em 3 tokens: `%TELECOMUNICACOES DE SAO%` casa a linha que grafa
        // `... DE SAO PAULO S.A.`; o nome inteiro exigiria a pontuação que a base não usa.
        ->and($fonte->params(['razao_social' => 'TELECOMUNICACOES DE SAO PAULO S/A'])['nome'])
        ->toBe('TELECOMUNICACOES DE SAO');
});

it('não roda sem nome, nem com núcleo curto demais', function () {
    $fonte = new CetesbAreasContaminadasFonte;

    expect($fonte->aplicavelPara(['documento' => '07298800000180']))->toBeFalse()
        // `JBS S.A` descasca para `JBS`: 3 caracteres casariam meia base. Melhor não rodar — e não
        // cobrar — do que devolver ruído com cara de resultado.
        ->and($fonte->aplicavelPara(['razao_social' => 'JBS S.A']))->toBeFalse()
        ->and($fonte->aplicavelPara(['razao_social' => 'MONDELEZ BRASIL LTDA']))->toBeTrue()
        ->and($fonte->motivoIndisponivel([]))->toContain('não tem CNPJ nem CPF');
});

it('só filtra por município quando o alvo é de São Paulo', function () {
    $fonte = new CetesbAreasContaminadasFonte;

    expect($fonte->params(['razao_social' => 'ACME LTDA', 'uf' => 'SP', 'municipio' => 'SAO PAULO']))
        ->toBe(['nome' => 'ACME', 'municipio' => 'SAO PAULO']);

    // Alvo de outra UF consulta o estado INTEIRO: filtrar por Curitiba devolveria zero sempre, e o
    // zero aqui vira afirmação de ausência de passivo.
    expect($fonte->params(['razao_social' => 'ACME LTDA', 'uf' => 'PR', 'municipio' => 'CURITIBA']))
        ->toBe(['nome' => 'ACME']);
});

it('é fonte de dado: aceita PF e PJ e não emite comprovante da origem', function () {
    $fonte = new CetesbAreasContaminadasFonte;

    expect($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($fonte->provider())->toBe('datageo')
        ->and($fonte->slug())->toBe('datageo/areas-contaminadas')
        ->and($fonte->pronta())->toBeTrue()
        ->and($fonte->colunasComprovante())->toHaveKey('classificacao');
});

it('monta o filtro com o esqueleto do município para casar a grafia acentuada', function () {
    Http::fake(['datageo.test/*' => Http::response(areasContaminadasResposta([areaContaminadaFeicao()]), 200)]);

    $resposta = (new DataGeoProvider)->consultar('datageo/areas-contaminadas', [
        'nome' => 'PETROBRAS DISTRIBUIDORA',
        'municipio' => 'SAO PAULO',
    ]);

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['total_areas'])->toBe(1)
        ->and($resposta->raw['areas'][0]['latitude'])->toBe(-22.30721553)
        ->and($resposta->foiFaturada())->toBeFalse();

    Http::assertSent(function ($request) {
        $filtro = urldecode((string) ($request->data()['cql_filter'] ?? ''));

        // Vogais e cedilha viram `_`: casa `SÃO PAULO` (2.765 áreas) e `SAO PAULO` (zero) ao
        // mesmo tempo — comparação exata teria escolhido a grafia errada em silêncio.
        return str_contains($filtro, "Razao_Social ILIKE '%PETROBRAS DISTRIBUIDORA%'")
            && str_contains($filtro, "Municipio ILIKE 'S__ P__L_'")
            && (int) $request->data()['count'] === 200;
    });
});

it('trata coleção vazia como negativa legítima', function () {
    Http::fake(['datageo.test/*' => Http::response(areasContaminadasResposta([]), 200)]);

    expect((new DataGeoProvider)->consultar('datageo/areas-contaminadas', ['nome' => 'ACME'])->status)
        ->toBe('nao_encontrado');
});

it('trata ExceptionReport dentro do 200 como retry, nunca como nada consta', function () {
    // O GeoServer devolve XML de exceção com código 200 quando o `cql_filter` não casa com o
    // esquema. Ler isso como negativa afirmaria ausência de passivo ambiental por causa de um erro
    // nosso de sintaxe — é o `certidao_tcu` com o sinal invertido.
    Http::fake(['datageo.test/*' => Http::response('<?xml version="1.0"?><ows:ExceptionReport/>', 200)]);

    expect((new DataGeoProvider)->consultar('datageo/areas-contaminadas', ['nome' => 'ACME'])->status)
        ->toBe('retry');
});

it('trata origem fora do ar como retry', function () {
    Http::fake(['datageo.test/*' => Http::response('', 503)]);

    expect((new DataGeoProvider)->consultar('datageo/areas-contaminadas', ['nome' => 'ACME'])->status)
        ->toBe('retry');
});

it('guarda a procedência da consulta para o comprovante', function () {
    Http::fake(['datageo.test/*' => Http::response(areasContaminadasResposta([areaContaminadaFeicao()]), 200)]);

    $resposta = (new DataGeoProvider)->consultar('datageo/areas-contaminadas', ['nome' => 'MONDELEZ']);

    expect($resposta->paginas)->toHaveCount(1);
    $pagina = $resposta->paginas[0];

    expect($pagina['url'])->toBe('https://datageo.test/geoserver/datageo/ows')
        ->and($pagina['metodo'])->toBe('GET')
        ->and($pagina['http'])->toBe(200)
        ->and($pagina['sha256'])->toHaveLength(64)
        ->and($pagina['params']['typeNames'])->toBe('datageo:VWM_AREAS_CONTAMINADAS_GEODADOS_CETESB_PTO');
});

it('recusa slug de camada não mapeada sem chamar a origem', function () {
    Http::fake();

    $resposta = (new DataGeoProvider)->consultar('datageo/qualquer-outra-camada', ['nome' => 'ACME']);

    expect($resposta->status)->toBe('fatal');
    Http::assertNothingSent();
});
