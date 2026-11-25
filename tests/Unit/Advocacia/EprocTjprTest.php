<?php

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjprEprocPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjprEprocSegundoGrauFonte;
use App\Services\Consultas\Providers\EprocProvider;
use Illuminate\Support\Facades\Http;

/**
 * eproc do TJPR — medido em 21/11/2026 (docs/provedores/tjpr/eproc-smokes.md). O formulário é o HTML
 * REAL da origem (latin-1, captcha de imagem do Infra embutido); a relação reaproveita a fixture do
 * TJAC, porque o parser é o da família e o que é do TJPR é o portal.
 */
beforeEach(function () {
    config()->set('consultas.providers.eproc.pausa_ms', 0);
    config()->set('consultas.providers.eproc.max_fichas', 1);
    config()->set('rpa.proxy.ativo', false);
});

function tjprResposta(string $nome)
{
    return Http::response(
        file_get_contents(base_path("tests/Fixtures/Eproc/{$nome}.html")),
        200,
        ['Content-Type' => 'text/html; charset=ISO-8859-1'],
    );
}

it('TJPR: captcha de imagem do formulário real e relação por CNPJ pelo motor da família', function () {
    config()->set('consultas.providers.eproc.portais.tjpr.segundo-grau', ['habilitado' => true, 'url' => 'https://tjpr2g.test', 'app' => 'eproc']);
    Http::fakeSequence()->pushResponse(tjprResposta('tjpr_1g_formulario'))->pushResponse(tjprResposta('tjac_2g_relacao_por_cnpj'));
    $imagem = Mockery::mock(TwoCaptcha::class);
    $imagem->shouldReceive('resolverImagem')->once()->andReturn('ab12');
    $turnstile = Mockery::mock(CapSolver::class);
    $turnstile->shouldNotReceive('resolverTurnstile');

    $r = (new EprocProvider(solver: $imagem, capsolver: $turnstile))
        ->consultar('eproc/tjpr/segundo-grau', ['documento' => '76416940000128', 'somente_relacao' => true]);

    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_starts_with($req->url(), 'https://tjpr2g.test/eproc/')
        && $req['txtCpfCnpj'] === '76416940000128' && $req['rdoTipo'] === 'CNPJ' && $req['txtInfraCaptcha'] === 'ab12');
    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['processos'])->not->toBeEmpty();
});

it('as duas fontes falam com o TJPR e o grau certos, sem disputar número com o Projudi', function () {
    foreach ([[TjprEprocPrimeiroGrauFonte::class, 'tjpr_eproc_primeiro_grau', 1, 'primeiro-grau'], [TjprEprocSegundoGrauFonte::class, 'tjpr_eproc_segundo_grau', 2, 'segundo-grau']] as [$classe, $chave, $grau, $caderno]) {
        $fonte = app(FonteRegistry::class)->get($chave);
        expect($fonte)->toBeInstanceOf($classe)
            ->and($fonte)->not->toBeInstanceOf(FonteReconheceNumero::class)
            ->and($fonte->tribunaisAtendidos())->toBe(['8.16'])
            ->and($fonte->grausAtendidos())->toBe([$grau])
            ->and($fonte->slug())->toBe('eproc/tjpr/'.$caderno)
            ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue();
    }
});

it('config de produção: hosts oficiais, datacenter direto, teto medido só no 1º grau e prova PF e PJ', function () {
    $portais = config('consultas.providers.eproc.portais.tjpr');

    expect($portais['primeiro-grau']['url'])->toBe('https://eproc1g.tjpr.jus.br')
        ->and($portais['segundo-grau']['url'])->toBe('https://eproc2g.tjpr.jus.br')
        ->and($portais['primeiro-grau']['teto_relacao'])->toBe(1000)
        ->and($portais['segundo-grau'])->not->toHaveKey('teto_relacao')
        ->and($portais['primeiro-grau']['via_proxy_residencial'] ?? false)->toBeFalse()
        // CPF em laço fechado nos dois graus em 21/11/2026 (docs/provedores/tjpr/eproc-smokes.md).
        ->and(config('varredura_judicial.fontes.tjpr_eproc_primeiro_grau.pessoas'))->toBe(['PF', 'PJ'])
        ->and(config('varredura_judicial.fontes.tjpr_eproc_segundo_grau.pessoas'))->toBe(['PF', 'PJ']);
});

it('só fica pronta com a liberação', function () {
    $fonte = app(FonteRegistry::class)->get('tjpr_eproc_segundo_grau');
    $liberadas = (array) config('advocacia.fontes_publicas_liberadas');

    expect($liberadas)->toContain('tjpr_eproc_segundo_grau')
        ->and($fonte->pronta())->toBeTrue();

    config(['advocacia.fontes_publicas_liberadas' => array_values(array_diff($liberadas, ['tjpr_eproc_segundo_grau']))]);
    expect($fonte->pronta())->toBeFalse();
});
