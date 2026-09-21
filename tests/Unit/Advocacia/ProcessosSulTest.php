<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Fontes\Advocacia\TjprScmppPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsEprocPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjscEprocSegundoGrauFonte;
use App\Services\Consultas\Providers\EprocProvider;
use App\Services\Monitoramento\TribunalRouter;
use App\Support\Monitoramento\PortalProcessualOficial;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('consultas.providers.eproc.pausa_ms', 0);
    config()->set('rpa.proxy.ativo', false);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjrs_eproc_primeiro_grau', 'tjrs_eproc_segundo_grau',
        'tjsc_eproc_primeiro_grau', 'tjsc_eproc_segundo_grau',
        'tjpr_scmpp_primeiro_grau', 'tjpr_scmpp_segundo_grau',
    ]);
    foreach (['tjrs', 'tjsc'] as $tribunal) {
        foreach (['primeiro-grau', 'segundo-grau'] as $grau) {
            config()->set("consultas.providers.eproc.portais.$tribunal.$grau", [
                'url' => "https://$tribunal.test", 'app' => 'eproc', 'habilitado' => true,
                'chave_habilitada' => true,
            ]);
        }
    }
});

function sulSolver(): TwoCaptcha
{
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldReceive('resolverImagem')->andReturn('abcd');

    return $solver;
}

function sulHtml(string $fixture): string
{
    return file_get_contents(base_path('tests/Fixtures/Eproc/'.$fixture.'.html'));
}

it('registra os quatro destinos eproc no acompanhamento e na descoberta por documento', function () {
    $router = app(TribunalRouter::class);
    foreach (['8.21' => 'tjrs', '8.24' => 'tjsc'] as $cnj => $tribunal) {
        foreach ([1 => 'primeiro', 2 => 'segundo'] as $grau => $rotulo) {
            expect($router->fonteDoDestino($cnj, $grau)?->chave())->toBe("{$tribunal}_eproc_{$rotulo}_grau")
                ->and($router->cobreDestinoPorDocumento($cnj, $grau))->toBeTrue();
        }
    }
});

it('não anuncia cobertura nem faz HTTP antes da habilitação de cada grau', function () {
    config()->set('consultas.providers.eproc.portais.tjrs.primeiro-grau.habilitado', false);
    Http::fake();
    expect((new TjrsEprocPrimeiroGrauFonte)->pronta())->toBeFalse()
        ->and((new TjscEprocSegundoGrauFonte)->pronta())->toBeTrue()
        ->and((new EprocProvider)->consultar('eproc/tjrs/primeiro-grau', ['processo' => '50000000120258210001'])->status)->toBe('retry');
    Http::assertNothingSent();
});

it('envia chave opcional apenas no POST do processo e a mantém fora do resultado', function () {
    Http::fakeSequence()->push(sulHtml('trf6_formulario'))->push(sulHtml('trf6_ficha_completa'));
    $resposta = (new EprocProvider(solver: sulSolver()))->consultar('eproc/tjrs/primeiro-grau', [
        'processo' => '60242376220254063800', 'eproc_chave' => 'segredo-do-cliente',
    ]);
    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['data'][0]['chave_ampliou_historico'])->toBeTrue()
        ->and(json_encode($resposta->raw))->not->toContain('segredo-do-cliente');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['txtNumChave'] === 'segredo-do-cliente');
});

it('chave recusada refaz a consulta pública sem afirmar que ampliou o histórico', function () {
    Http::fakeSequence()
        ->push(sulHtml('trf6_formulario'))->push(sulHtml('trf6_captcha_incorreto'))
        ->push(sulHtml('trf6_formulario'))->push(sulHtml('trf6_ficha_completa'));
    $resposta = (new EprocProvider(solver: sulSolver()))->consultar('eproc/tjrs/primeiro-grau', [
        'processo' => '60242376220254063800', 'eproc_chave' => 'recusada',
    ]);
    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['data'][0]['chave_ampliou_historico'] ?? false)->toBeFalse()
        ->and($resposta->price)->toBe(0.03);
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['txtNumChave'] === '');
});

it('a segunda porta pública usa sessão nova e não recebe a chave do cliente', function () {
    config()->set('consultas.providers.eproc.portais.tjsc.segundo-grau.fallback_publico', [
        'url' => 'https://publico.tjsc.test', 'app' => 'consulta2g',
    ]);
    Http::fakeSequence()->push('Bloqueado', 403)
        ->push(sulHtml('trf6_formulario'))->push(sulHtml('trf6_ficha_completa'));
    $resposta = (new EprocProvider(solver: sulSolver()))->consultar('eproc/tjsc/segundo-grau', [
        'processo' => '60242376220254063800', 'eproc_chave' => 'segredo',
    ]);
    expect($resposta->status)->toBe('sucesso');
    Http::assertSent(fn ($r) => $r->method() === 'POST'
        && str_starts_with($r->url(), 'https://publico.tjsc.test/consulta2g/') && $r['txtNumChave'] === '');
});

it('bloqueio e formulário inesperado nunca viram nada consta', function (string $html, int $http) {
    Http::fakeSequence()->push(sulHtml('trf6_formulario'))->push($html, $http);
    $resposta = (new EprocProvider(solver: sulSolver()))->consultar('eproc/tjrs/primeiro-grau', ['documento' => '12345678000199']);
    expect($resposta->status)->toBe('retry')->and($resposta->price)->toBe(0.015);
})->with([
    ['<html>Bloqueio temporário do portal</html>', 200],
    ['<form id="divInfraCaptcha">Tente novamente</form>', 200],
    ['Serviço indisponível', 503],
]);

it('completar ficha descoberta no fallback mantém o portal correto', function () {
    config()->set('consultas.providers.eproc.portais.tjsc.segundo-grau.fallback_publico', [
        'url' => 'https://publico.tjsc.test', 'app' => 'consulta2g',
    ]);
    Http::fakeSequence()->push(sulHtml('trf6_ficha_completa'));
    $url = 'https://publico.tjsc.test/consulta2g/externo_controlador.php?acao=processo_seleciona_publica&hash=teste';
    $r = (new EprocProvider)->consultar('eproc/tjsc/segundo-grau', [
        'ficha_url' => $url, 'processo' => '60242376220254063800',
    ]);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.0)
        ->and($r->raw['data'][0]['processos'][0]['ficha_url'])->toBe($url);
    Http::assertSent(fn ($r) => $r->url() === $url);
});

it('não abre ficha absoluta fora das origens configuradas', function () {
    Http::fake();
    $r = (new EprocProvider)->consultar('eproc/tjsc/segundo-grau', [
        'ficha_url' => 'https://outro.test/externo_controlador.php?acao=processo_seleciona_publica',
    ]);
    expect($r->status)->toBe('retry');
    Http::assertNothingSent();
});

it('rejeita ficha de outro processo', function () {
    Http::fakeSequence()->push(sulHtml('trf6_formulario'))->push(sulHtml('trf6_ficha_completa'));
    expect((new EprocProvider(solver: sulSolver()))->consultar('eproc/tjrs/primeiro-grau', [
        'processo' => '50000000120258210001',
    ])->status)->toBe('retry');
});

it('não presume histórico inteiro quando existem buracos entre os eventos', function () {
    $html = sulHtml('trf6_ficha_completa');
    // Remove uma linha real do meio preservando os extremos 1 e 79.
    $html = preg_replace('/<tr\b[^>]*>\s*<td[^>]*>\s*40\s*<\/td>.*?<\/tr>/si', '', $html);
    Http::fakeSequence()->push(sulHtml('trf6_formulario'))->push($html);
    $resposta = (new EprocProvider(solver: sulSolver()))->consultar('eproc/tjrs/primeiro-grau', ['processo' => '60242376220254063800']);
    $registro = $resposta->raw['data'][0]['processos'][0];
    expect($registro['eventos_janela']['visiveis'])->toBe(78)
        ->and($registro['janela_movimentacoes'])->toBe('eventos_publicos_parciais');
});

it('SCMPP fica fora da descoberta por documento e depende das credenciais', function () {
    config()->set('consultas.providers.tjpr_scmpp', [
        'habilitado' => true, 'id_consultante' => 'teste', 'codigo' => 'codigo',
        'endpoints' => [1 => 'https://scmpp.test/1', 2 => 'https://scmpp.test/2'],
    ]);
    $fonte = new TjprScmppPrimeiroGrauFonte;
    expect($fonte->pronta())->toBeTrue()->and($fonte->aceitaBuscaPorDocumento())->toBeFalse()
        ->and($fonte->aplicavelPara(['cnpj' => '12345678000199']))->toBeFalse()
        ->and(app(TribunalRouter::class)->cobreDestino('8.16', 1))->toBeTrue()
        ->and(app(TribunalRouter::class)->cobreDestino('8.16', 2))->toBeTrue()
        ->and(app(TribunalRouter::class)->cobreDestinoPorDocumento('8.16', 1))->toBeFalse();
    config()->set('consultas.providers.tjpr_scmpp.codigo', null);
    expect($fonte->pronta())->toBeFalse();
});

it('fallback assistido aponta somente para os portais oficiais dos três estados', function () {
    expect(PortalProcessualOficial::url('00000481320078160027'))->toBe('https://consulta.tjpr.jus.br/projudi_consulta/')
        ->and(PortalProcessualOficial::url('50000000120258210001', 2))->toContain('eproc2g.tjrs.jus.br')
        ->and(PortalProcessualOficial::url('50000000120258240001', 2))->toContain('consulta2g')
        ->and(PortalProcessualOficial::url('inválido'))->toBeNull();
});

it('posta Turnstile e User-Agent no formulário real do TJSC sem tratar formulário devolvido como ausência', function (string $grau, int $instancia, array $alvo, ?string $tipo) {
    config()->set("consultas.providers.eproc.portais.tjsc.$grau", [
        'url' => 'https://eprocwebcon.tjsc.jus.br', 'app' => "consulta{$instancia}g",
        'habilitado' => true, 'captcha' => 'turnstile', 'custo_captcha' => 0.01,
    ]);
    $formulario = sulHtml("tjsc_{$instancia}g_formulario");
    Http::fakeSequence()->push($formulario)->push($formulario);
    $solver = Mockery::mock(\App\Services\Captcha\CapSolver::class);
    $solver->shouldReceive('resolverTurnstileSemProxy')->once()
        ->with('0x4AAAAAAA9zgl8AcFbokEy4', "https://eprocwebcon.tjsc.jus.br/consulta{$instancia}g/externo_controlador.php?acao=processo_consulta_publica")
        ->andReturn('token-de-teste');
    $ocr = Mockery::mock(TwoCaptcha::class);
    $ocr->shouldNotReceive('resolverImagem');
    $r = (new EprocProvider(solver: $ocr, capsolver: $solver))->consultar("eproc/tjsc/$grau", $alvo);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.01);
    Http::assertSent(fn ($r) => $r->method() === 'POST'
        && $r->hasHeader('User-Agent', config('consultas.providers.eproc.user_agent'))
        && $r['cf-turnstile-response'] === 'token-de-teste'
        && $r['hdnInfraCaptcha'] === 1
        && ($r['rdoTipo'] ?? null) === $tipo
        && $r['txtNumProcesso'] === ($alvo['processo'] ?? '')
        && $r['txtCpfCnpj'] === ($alvo['documento'] ?? ''));
})->with([
    ['primeiro-grau', 1, ['processo' => '50000000120258240001'], null],
    ['primeiro-grau', 1, ['documento' => '12345678909'], 'CPF'],
    ['primeiro-grau', 1, ['documento' => '29979036000140'], 'CNPJ'],
    ['segundo-grau', 2, ['processo' => '50000000120258240001'], null],
    ['segundo-grau', 2, ['documento' => '12345678909'], 'CPF'],
    ['segundo-grau', 2, ['documento' => '29979036000140'], 'CNPJ'],
]);

it('preserva a sessão de nome excepcional do TJSC nos redirecionamentos sem vazar para outra origem', function () {
    $jar = new \App\Services\Consultas\Eproc\TjscCookieJar;
    $url = 'https://eprocwebcon.tjsc.jus.br/consulta1g/externo_controlador.php';
    $request = new \GuzzleHttp\Psr7\Request('GET', $url);
    $jar->extractCookies($request, new \GuzzleHttp\Psr7\Response(200, [
        'Set-Cookie' => '/consulta1g/=sessao1; Path=/consulta1g/; Secure; HttpOnly',
    ]));
    expect($jar->withCookieHeader($request)->getHeaderLine('Cookie'))->toBe('/consulta1g/=sessao1');
    $jar->extractCookies($request, new \GuzzleHttp\Psr7\Response(302, [
        'Set-Cookie' => '/consulta1g/=sessao2; Path=/consulta1g/; Secure; HttpOnly',
    ]));
    expect($jar->withCookieHeader($request)->getHeaderLine('Cookie'))->toBe('/consulta1g/=sessao2');
    foreach (['https://externo.test/consulta1g/', 'https://eprocwebcon.tjsc.jus.br/consulta2g/', 'http://eprocwebcon.tjsc.jus.br/consulta1g/'] as $outro) {
        expect($jar->withCookieHeader(new \GuzzleHttp\Psr7\Request('GET', $outro))->getHeaderLine('Cookie'))->toBe('');
    }
    expect($jar->setCookie(new \GuzzleHttp\Cookie\SetCookie([
        'Name' => '/consulta1g/', 'Value' => 'nao', 'Domain' => 'externo.test', 'Path' => '/',
    ])))->toBeFalse();
});

it('reconhece o resultado vazio medido no TJSC sem confundir texto solto com ausência', function (string $resultado, string $status) {
    Http::fakeSequence()->push(sulHtml('trf6_formulario'))->push($resultado);
    $r = (new EprocProvider(solver: sulSolver()))->consultar('eproc/tjsc/primeiro-grau', ['documento' => '12345678909']);
    expect($r->status)->toBe($status)->and($r->price)->toBe(0.015);
})->with([
    ['<label class="infraLabelTabelaNenhumRegistro">Nenhum registro encontrado.</label>', 'nao_encontrado'],
    ['<p>Nenhum registro encontrado.</p>', 'retry'],
]);
