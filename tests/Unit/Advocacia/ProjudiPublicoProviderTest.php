<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Fontes\Advocacia\TjprProjudiPrimeiroGrauFonte;
use App\Services\Consultas\Providers\ProjudiPublicoProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * `ProjudiPublicoProvider` (TJPR) → `TjprProjudiPrimeiroGrauFonte::normalizar()`, com a fixture
 * REAL da página 1 (Copel, 2026-09-21: 30.467 registros, 1.524 páginas).
 *
 * 🔴 Até 2026-09-23 o provider entregava `total`/`tem_mais_paginas`, e a base e-SAJ lê
 * `total_encontrado`/`paginas`/`pagina_atual`: a relação saía com 20 processos, "20 na origem" e
 * sem oferta de páginas — corte mudo numa parte com 30 mil processos.
 */
beforeEach(function () {
    config()->set('consultas.providers.projudi.portais.tjpr.primeiro-grau', [
        'habilitado' => true,
        'url' => 'https://consulta.tjpr.jus.br',
        'opcao' => '1',
        'custo_captcha' => 0.03,
    ]);
    config()->set('rpa.proxy_residencial', [
        'ativo' => true, 'host' => 'geo.iproyal.com', 'porta' => 12321,
        'usuario' => 'usuario', 'senha' => 'segredo', 'tipo' => 'http',
        'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);
});

function tjprProviderComFixture(): ProjudiPublicoProvider
{
    Http::fakeSequence()
        ->push('<frame src="/projudi_consulta/processo/consultaPublica.do;jsessionid=abc123">', 200)
        ->push("<form action = '/projudi_consulta/processo/consultaPublica.do?_tj=abcdef0123'>", 200)
        ->push(file_get_contents(base_path('tests/Fixtures/Consultas/tjpr_projudi_1g.html')), 200);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverRecaptchaV2Enterprise')->once()->andReturn('token-recaptcha');

    return new ProjudiPublicoProvider(capsolver: $capsolver);
}

it('declara pagina_atual, paginas e total_encontrado no shape que a base e-SAJ lê', function () {
    $r = tjprProviderComFixture()->consultar('projudi/tjpr/primeiro-grau', ['documento' => '76483817000120']);

    expect($r->status)->toBe('sucesso');
    $dados = $r->raw['data'][0];
    expect($dados['pagina_atual'])->toBe(1)
        ->and($dados['paginas'])->toBe(1524)
        ->and($dados['total_encontrado'])->toBe(30467)
        ->and($dados['processos'])->not->toBeEmpty();
});

it('a fonte oferece as páginas restantes e declara o total da origem, não o da página', function () {
    $r = tjprProviderComFixture()->consultar('projudi/tjpr/primeiro-grau', ['documento' => '76483817000120']);

    $bloco = (new TjprProjudiPrimeiroGrauFonte)->normalizar($r->raw);
    $bloco = $bloco[array_key_first($bloco)] ?? $bloco;

    expect($bloco['tem_mais_paginas'])->toBeTrue()
        ->and($bloco['total_paginas'])->toBe(1524)
        ->and($bloco['total_registros'])->toBe(30467);
});

it('página pedida que a origem não devolveu não vira página coletada', function () {
    // A fixture é a página 1; pedir a 3 e receber a 1 seria gravar a 3 como coletada sem ela.
    $r = tjprProviderComFixture()->consultar('projudi/tjpr/primeiro-grau', ['documento' => '76483817000120', 'pagina' => 3]);

    expect($r->status)->toBe('retry');
});

it('o Projudi entrega 20 processos por página', function () {
    expect((new TjprProjudiPrimeiroGrauFonte)->paginasPorChamada())->toBe(20);
});

/*
 * Página N>1 reaproveita a sessão da busca: o POST dos links do `#navigator` pula o reCAPTCHA
 * (medido 2026-09-24: páginas 2–4 com 20 processos, ~5 s cada, sem token).
 */
function tjprPagina2(): string
{
    return str_replace('<b>1</b>', '<b>2</b>', file_get_contents(base_path('tests/Fixtures/Consultas/tjpr_projudi_1g.html')));
}

function tjprInicioDaBusca(): array
{
    return [
        ['<frame src="/projudi_consulta/processo/consultaPublica.do;jsessionid=abc123">', 200],
        ["<form action = '/projudi_consulta/processo/consultaPublica.do?_tj=abcdef0123'>", 200],
    ];
}

it('página 2 sai pela sessão da busca: sem captcha, sem custo, no _tj do navegador', function () {
    Cache::flush();
    $seq = Http::fakeSequence();
    foreach (tjprInicioDaBusca() as [$corpo, $http]) {
        $seq->push($corpo, $http);
    }
    $seq->push(file_get_contents(base_path('tests/Fixtures/Consultas/tjpr_projudi_1g.html')), 200)
        ->push(tjprPagina2(), 200);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverRecaptchaV2Enterprise')->once()->andReturn('token-recaptcha');
    $provider = new ProjudiPublicoProvider(capsolver: $capsolver);

    $p1 = $provider->consultar('projudi/tjpr/primeiro-grau', ['documento' => '76483817000120']);
    $p2 = $provider->consultar('projudi/tjpr/primeiro-grau', ['documento' => '76483817000120', 'pagina' => 2]);

    expect($p1->price)->toBe(0.03)
        ->and($p2->status)->toBe('sucesso')
        ->and($p2->price)->toBe(0.0)
        ->and($p2->raw['data'][0]['pagina_atual'])->toBe(2)
        ->and($p2->raw['data'][0]['processos'])->toHaveCount(20);

    $ultimo = collect(Http::recorded())->last()[0];
    expect($ultimo->url())->toContain('/projudi_consulta/projudi_consulta/processo/consultaPublica.do?_tj=8a6c53f8698c7ff76952a94c6099d0b4f7dc925667d013fb9e7278ec43293bdc')
        ->and($ultimo->data())->toMatchArray(['processoPageNumber' => '2', 'cpfCnpj' => '76483817000120'])
        ->and($ultimo->data())->not->toHaveKey('g-recaptcha-response');
});

it('sessão que a origem esqueceu cai na busca completa, nunca em falha', function () {
    Cache::flush();
    $seq = Http::fakeSequence();
    foreach (tjprInicioDaBusca() as [$corpo, $http]) {
        $seq->push($corpo, $http);
    }
    $fixture = file_get_contents(base_path('tests/Fixtures/Consultas/tjpr_projudi_1g.html'));
    // Página 1, depois o navegador devolve a página 1 de novo (sessão vencida), e a busca completa entrega a 2.
    $seq->push($fixture, 200)->push($fixture, 200);
    foreach (tjprInicioDaBusca() as [$corpo, $http]) {
        $seq->push($corpo, $http);
    }
    $seq->push(tjprPagina2(), 200);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverRecaptchaV2Enterprise')->twice()->andReturn('token-recaptcha');
    $provider = new ProjudiPublicoProvider(capsolver: $capsolver);

    $provider->consultar('projudi/tjpr/primeiro-grau', ['documento' => '76483817000120']);
    $p2 = $provider->consultar('projudi/tjpr/primeiro-grau', ['documento' => '76483817000120', 'pagina' => 2]);

    expect($p2->status)->toBe('sucesso')
        ->and($p2->price)->toBe(0.03)
        ->and($p2->raw['data'][0]['pagina_atual'])->toBe(2);
});

it('a sessão de um grau não serve ao outro', function () {
    Cache::flush();
    config()->set('consultas.providers.projudi.portais.tjpr.segundo-grau', [
        'habilitado' => true, 'url' => 'https://consulta.tjpr.jus.br', 'opcao' => '2', 'custo_captcha' => 0.03,
    ]);
    $seq = Http::fakeSequence();
    foreach (tjprInicioDaBusca() as [$corpo, $http]) {
        $seq->push($corpo, $http);
    }
    $seq->push(file_get_contents(base_path('tests/Fixtures/Consultas/tjpr_projudi_1g.html')), 200);
    foreach (tjprInicioDaBusca() as [$corpo, $http]) {
        $seq->push($corpo, $http);
    }
    $seq->push(tjprPagina2(), 200);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverRecaptchaV2Enterprise')->twice()->andReturn('token-recaptcha');
    $provider = new ProjudiPublicoProvider(capsolver: $capsolver);

    $provider->consultar('projudi/tjpr/primeiro-grau', ['documento' => '76483817000120']);
    $r = $provider->consultar('projudi/tjpr/segundo-grau', ['documento' => '76483817000120', 'pagina' => 2]);

    expect($r->price)->toBe(0.03);
});
