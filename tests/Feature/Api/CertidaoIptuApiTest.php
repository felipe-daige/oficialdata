<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Support\Api\CamposDeAlvo;
use App\Support\Api\FaixaPrecoApi;
use Illuminate\Http\Request;

// Este arquivo grava no banco (usuário, assinatura) e não tinha transação: a linha sobrevivia ao
// teste e aparecia nos testes seguintes da mesma rodada.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * Certidão de IPTU do imóvel na API (28/11/2026): um endpoint por cidade do mapa, com a cidade
 * fixada na rota, e o geral (`certidao-iptu`) com a cidade por parâmetro. Cada cidade só abre
 * aberta no mapa E provada pela API (`api.cnd_imovel_cidades_provadas`).
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_imovel_municipal']);
    config()->set('api.cnd_imovel_cidades_provadas', []);
    config()->set('consultas.cnd_imovel_municipal.municipios', [
        'es:vila-velha' => ['nome' => 'Vila Velha', 'uf' => 'ES', 'sistema' => 'tributos_web', 'base_url' => 'https://tributacao.vv.test/tbw'],
        'es:cariacica' => ['nome' => 'Cariacica', 'uf' => 'ES', 'sistema' => 'tributos_web', 'base_url' => 'https://cariacica.test/tbw', 'ativo' => false],
        'es:serra' => ['nome' => 'Serra', 'uf' => 'ES', 'sistema' => 'tributos_web', 'base_url' => 'https://serra.test/tbserra', 'ativo' => false],
        'sp:sao-paulo' => ['nome' => 'São Paulo', 'uf' => 'SP', 'sistema' => 'sp_certidao_anonima', 'base_url' => 'https://duc.test/certidoes', 'ativo' => false],
        'mg:belo-horizonte' => ['nome' => 'Belo Horizonte', 'uf' => 'MG', 'sistema' => 'pbh_cnd_online', 'base_url' => 'https://cnd.pbh.test/CNDOnline', 'ativo' => true],
    ]);
});

/** @return array<string, EspecificacaoApi> */
function iptuApiTodas(): array
{
    app()->forgetInstance(CatalogoApisProprias::class);

    return app(CatalogoApisProprias::class)->todas();
}

it('cada cidade aberta no mapa ganha um endpoint, e há o geral; fechada não', function () {
    expect(iptuApiTodas())->toHaveKeys(['certidao-iptu', 'certidao-iptu-belo-horizonte', 'certidao-iptu-vila-velha'])
        ->not->toHaveKey('certidao-iptu-cariacica')
        ->not->toHaveKey('certidao-iptu-serra')
        ->not->toHaveKey('certidao-iptu-sao-paulo');
});

it('nenhum endpoint de IPTU abre antes da prova', function () {
    $iptu = array_filter(iptuApiTodas(), fn ($s, $slug) => str_starts_with($slug, 'certidao-iptu'), ARRAY_FILTER_USE_BOTH);

    expect(array_keys(array_filter($iptu, fn (EspecificacaoApi $s) => $s->integravel())))->toBe([]);
});

it('abre só a cidade provada e aberta no mapa', function () {
    config()->set('api.cnd_imovel_cidades_provadas', ['mg:belo-horizonte', 'es:cariacica']);
    $todas = iptuApiTodas();

    expect($todas['certidao-iptu-belo-horizonte']->integravel())->toBeTrue()
        ->and($todas['certidao-iptu-vila-velha']->integravel())->toBeFalse()
        ->and($todas)->not->toHaveKey('certidao-iptu-cariacica')
        ->and($todas['certidao-iptu']->integravel())->toBeTrue();

    // Provada só a cidade fechada: nada abre, nem o geral.
    config()->set('api.cnd_imovel_cidades_provadas', ['es:cariacica']);
    expect(iptuApiTodas()['certidao-iptu']->integravel())->toBeFalse();
});

it('a cidade da rota vence a do corpo', function () {
    $spec = iptuApiTodas()['certidao-iptu-belo-horizonte'];
    $request = Request::create('/v1/consultas/certidao-iptu-belo-horizonte', 'POST', [
        'cpf_cnpj' => '63112970000107', 'imovel_prefeitura' => 'es:vila-velha', 'inscricao_imobiliaria' => '122085 005 0018',
    ]);

    expect(CamposDeAlvo::daRequisicao($request, $spec))
        ->toMatchArray(['imovel_prefeitura' => 'mg:belo-horizonte', 'inscricao_imobiliaria' => '122085 005 0018'])
        ->and(array_column($spec->parametros(), 'nome'))->toBe(['cpf_cnpj', 'inscricao_imobiliaria', 'documento_oficial']);
});

it('cidade que pede o código do imóvel diz isso no endpoint e na lista do geral', function () {
    config()->set('consultas.cnd_imovel_municipal.municipios.sp:serrana', [
        'nome' => 'Serrana', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.test/cdweb', 'entidade' => '1134', 'identificador' => 'codigo', 'ativo' => true,
    ]);
    $specs = iptuApiTodas();
    $descricao = fn (EspecificacaoApi $s) => collect($s->parametros())->firstWhere('nome', 'inscricao_imobiliaria')['descricao'];

    expect($descricao($specs['certidao-iptu-serrana']))->toContain('código do imóvel')
        ->and($descricao($specs['certidao-iptu-belo-horizonte']))->not->toContain('código do imóvel')
        ->and(collect($specs['certidao-iptu']->parametros())->firstWhere('nome', 'imovel_prefeitura')['descricao'])->toContain('Serrana/SP (código do imóvel)')
        ->and($descricao($specs['certidao-iptu']))->toContain('código do imóvel');
});

it('cidade que pede a matrícula do IPTU avisa na descrição do endpoint', function () {
    config()->set('consultas.cnd_imovel_municipal.municipios.rj:niteroi', [
        'nome' => 'Niterói', 'uf' => 'RJ', 'sistema' => 'ecidade_matricula', 'base_url' => 'https://niteroi.test/e-cidadeonline', 'identificador' => 'matricula', 'ativo' => true,
    ]);
    $descricao = fn (EspecificacaoApi $s) => collect($s->parametros())->firstWhere('nome', 'inscricao_imobiliaria')['descricao'];

    expect($descricao(iptuApiTodas()['certidao-iptu-niteroi']))->toContain('matrícula do IPTU')
        ->toContain('não a do cartório');
});

it('o geral representa a fonte e pede a cidade', function () {
    iptuApiTodas();
    $geral = app(CatalogoApisProprias::class)->canonicas()['cnd_imovel_municipal'];

    expect($geral->slug())->toBe('certidao-iptu')
        ->and(array_column($geral->parametros(), 'nome'))->toBe(['cpf_cnpj', 'imovel_prefeitura', 'inscricao_imobiliaria', 'documento_oficial']);
});

it('preço da faixa própria, com a taxa do PDF da prefeitura', function () {
    expect(FaixaPrecoApi::precoDe('cnd_imovel_municipal'))->toBe(0.33)
        ->and(FaixaPrecoApi::precoDe('cnd_imovel_municipal', comDocumento: true))->toBe(0.43);
});
