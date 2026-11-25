<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CarImovelFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\SicarWfsProvider;
use App\Support\Consultas\CustoFonte;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Caminho próprio da `car_imovel`: o WFS público do GeoServer do SICAR. As respostas são as REAIS,
 * colhidas da VPS de SP em 2026-10-20 (docs/provedores/sicar/smokes.md): o imóvel de Araçuaí/MG do
 * smoke pago de 31/08 e a coleção vazia de um CAR inexistente.
 */
function respostaSicar(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/Sicar/{$arquivo}"));
}

const CAR_ARACUAI = 'MG-3103405-4266D811310B4471B6F18330051D1255';

beforeEach(function () {
    config()->set('consultas.providers.sicar_wfs.base_url', 'https://sicar.test/wfs');
    config()->set('consultas.car_imovel_provider', 'sicar_wfs');
});

it('normaliza o número como a camada guarda e recusa o que não é CAR', function () {
    expect(SicarWfsProvider::normalizarCar(' mg-3103405-4266.D811.310B.4471.B6F1.8330.051D.1255 '))->toBe(CAR_ARACUAI)
        ->and(SicarWfsProvider::normalizarCar(''))->toBeNull()
        ->and(SicarWfsProvider::normalizarCar('XX-3103405-4266D811310B4471B6F18330051D1255'))->toBeNull()
        ->and(SicarWfsProvider::normalizarCar('MG-310340-4266D811310B4471B6F18330051D1255'))->toBeNull()
        // O número entra no CQL: aspa no alvo nunca pode virar filtro na origem.
        ->and(SicarWfsProvider::normalizarCar("MG-3103405-4266D811' OR '1'='1"))->toBeNull();
});

it('consulta a camada da UF pelo número sem pontos e devolve o envelope da revenda', function () {
    Http::fake(['sicar.test/*' => Http::response(respostaSicar('wfs-mg-aracuai.json'), 200)]);

    $resposta = (new SicarWfsProvider)->consultar('car/imovel', ['car' => 'MG-3103405-4266.D811.310B.4471.B6F1.8330.051D.1255']);

    Http::assertSent(fn (Request $r) => $r['typeName'] === 'sicar:sicar_imoveis_mg'
        && $r['CQL_FILTER'] === "cod_imovel='".CAR_ARACUAI."'"
        && $r['outputFormat'] === 'application/json');

    $data = $resposta->raw['data'][0];

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->raw['code'])->toBe(200)
        ->and($data)->toMatchArray([
            'car' => CAR_ARACUAI,
            'area' => 684.5179,
            'municipio' => 'Araçuaí',
            'uf' => 'MG',
            'codigo_municipio_ibge' => 3103405,
            'status' => 'Ativo',
            'tipo' => 'Imóvel Rural',
            'condicao' => 'Aguardando análise',
            'modulos_fiscais' => 10.531,
            'data_criacao' => '27/12/2022',
            'data_atualizacao' => '31/12/2022',
            'total_vertices' => 106,
        ])
        ->and($data['geometria']['type'])->toBe('MultiPolygon');
});

it('acima do teto de vértices guarda só a contagem', function () {
    config()->set('consultas.providers.sicar_wfs.max_vertices', 50);
    Http::fake(['sicar.test/*' => Http::response(respostaSicar('wfs-mg-aracuai.json'), 200)]);

    $data = (new SicarWfsProvider)->consultar('car/imovel', ['car' => CAR_ARACUAI])->raw['data'][0];

    expect($data)->not->toHaveKey('geometria')
        ->and($data['total_vertices'])->toBe(106);
});

it('coleção vazia é CAR não encontrado, com resposta da origem e sem custo', function () {
    Http::fake(['sicar.test/*' => Http::response(respostaSicar('wfs-mg-inexistente.json'), 200)]);

    $resposta = (new SicarWfsProvider)->consultar('car/imovel', ['car' => 'MG-3103405-00000000000000000000000000000000']);

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($resposta->raw['code'])->toBe(612)
        ->and($resposta->mensagem)->toContain('não foi encontrado')
        ->and($resposta->billable)->toBeFalse();
});

it('exceção do GeoServer vem com 200 em XML e é retry, nunca não encontrado', function () {
    Http::fake(['sicar.test/*' => Http::response(
        '<?xml version="1.0" ?><ServiceExceptionReport version="1.2.0"><ServiceException code="InvalidParameterValue" locator="typeName">Feature type sicar:sicar_imoveis_mg unknown</ServiceException></ServiceExceptionReport>',
        200,
    )]);

    expect((new SicarWfsProvider)->consultar('car/imovel', ['car' => CAR_ARACUAI])->status)->toBe('retry');
});

it('HTTP de erro e falha de conexão são retry', function () {
    Http::fake(['sicar.test/*' => Http::response('erro', 503)]);
    expect((new SicarWfsProvider)->consultar('car/imovel', ['car' => CAR_ARACUAI])->status)->toBe('retry');

    Http::fake(['sicar.test/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);
    expect((new SicarWfsProvider)->consultar('car/imovel', ['car' => CAR_ARACUAI])->status)->toBe('retry');
});

it('número malformado é fatal sem cobrança e não chega à origem', function () {
    Http::fake();

    $resposta = (new SicarWfsProvider)->consultar('car/imovel', ['car' => 'abc']);

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->billable)->toBeFalse();
    Http::assertNothingSent();
});

it('a fonte troca de provider por config e o resolver conhece o caminho próprio', function () {
    $fonte = app(FonteRegistry::class)->get('car_imovel');

    expect($fonte->provider())->toBe('sicar_wfs')
        ->and(app(ProviderResolver::class)->resolver('sicar_wfs')->nome())->toBe('sicar_wfs');

    config()->set('consultas.car_imovel_provider', 'infosimples');
    expect($fonte->provider())->toBe('infosimples');
});

it('no caminho próprio a fonte só depende da liberação ao público', function () {
    $fonte = new CarImovelFonte;

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect($fonte->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['car_imovel']);
    expect($fonte->pronta())->toBeTrue();
});

it('o custo da consulta é zero no caminho próprio e o da revenda no outro', function () {
    expect(CustoFonte::de('car_imovel'))->toBe(0.0);

    config()->set('consultas.car_imovel_provider', 'infosimples');
    expect(CustoFonte::de('car_imovel'))->toBe(0.20);
});

it('normaliza o envelope próprio com os campos novos, geometria fora de dados e ficha de comprovante', function () {
    Http::fake(['sicar.test/*' => Http::response(respostaSicar('wfs-mg-aracuai.json'), 200)]);
    $fonte = new CarImovelFonte;

    $bloco = $fonte->normalizar((new SicarWfsProvider)->consultar('car/imovel', ['car' => CAR_ARACUAI])->raw)['car_imovel'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores'])->toBe(['car' => CAR_ARACUAI])
        ->and($bloco['dados'])->toMatchArray([
            'municipio' => 'Araçuaí',
            'uf' => 'MG',
            'area' => 684.5179,
            'modulos_fiscais' => 10.531,
            'tipo' => 'Imóvel Rural',
            'status_cadastro' => 'Ativo',
            'condicao_cadastro' => 'Aguardando análise',
            'criacao_data' => '27/12/2022',
            'atualizacao_data' => '31/12/2022',
            'coordenadas_total' => 106,
        ])
        ->and($bloco['dados'])->not->toHaveKey('geometria')
        ->and($bloco['geometria']['type'])->toBe('MultiPolygon')
        ->and($bloco)->not->toHaveKey('comprovante');

    $itens = collect($fonte->fichasComprovante($bloco)[0]['itens'])->pluck('valor', 'rotulo');

    expect($itens['Número do CAR'])->toBe(CAR_ARACUAI)
        ->and($itens['Município'])->toBe('Araçuaí/MG')
        ->and($itens['Área do imóvel'])->toBe('684,5179 ha')
        ->and($itens['Situação do cadastro'])->toBe('Ativo');
});

it('o envelope da revenda continua normalizando como antes', function () {
    $bloco = (new CarImovelFonte)->normalizar(['data' => [[
        'car' => CAR_ARACUAI,
        'area' => '684,5179',
        'municipio' => 'Araçuaí',
        'status' => 'Ativo',
        'tipo' => 'Imóvel Rural',
        'coordenadas' => array_fill(0, 15, [0, 0]),
        'site_receipt' => 'https://infosimples.test/recibo.html',
    ]]])['car_imovel'];

    expect($bloco['dados'])->toBe([
        'municipio' => 'Araçuaí',
        'area' => '684,5179',
        'tipo' => 'Imóvel Rural',
        'status_cadastro' => 'Ativo',
        'coordenadas_total' => 15,
    ])
        ->and($bloco)->not->toHaveKey('geometria')
        ->and($bloco['comprovante'])->toBe('https://infosimples.test/recibo.html');
});

it('API: CAR imóvel abre com o caminho próprio e fecha se voltar à revenda', function () {
    $catalogo = app(\App\Services\Api\CatalogoApisProprias::class);

    expect($catalogo->porSlug('car-imovel')->integravel())->toBeTrue();

    config()->set('consultas.car_imovel_provider', 'infosimples');
    expect($catalogo->porSlug('car-imovel')->integravel())->toBeFalse();
});

/*
 * 08/11/2026: o CAR saiu de `api.precos_por_fonte` (onde estava a R$ 2,99 desde 20/10). É caminho
 * nosso (SICAR), então pela API cai na faixa própria; a tela continua a R$ 2,99.
 */
it('API: CAR sai na faixa própria pelo canal, e a tela segue a R$ 2,99', function () {
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $canal = ['canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API];
    $faixa = (float) config('api.faixa_propria_avulsa');

    expect($catalogo->precoDe('car_imovel', $canal))->toBe($faixa)
        ->and(app(\App\Services\Api\CatalogoApisProprias::class)->porSlug('car-imovel')->precos())->toBe(['BR' => $faixa])
        ->and($catalogo->precoDe('car_imovel', []))->toBe(2.99);

    // Preço próprio nunca derruba o piso do canal.
    config()->set('api.precos_por_fonte.car_imovel', 0.05);
    expect($catalogo->precoDe('car_imovel', $canal))->toBeGreaterThanOrEqual((float) config('api.preco_consulta'));
});
