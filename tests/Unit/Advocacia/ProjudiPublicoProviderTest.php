<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Fontes\Advocacia\TjprProjudiPrimeiroGrauFonte;
use App\Services\Consultas\Providers\ProjudiPublicoProvider;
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
