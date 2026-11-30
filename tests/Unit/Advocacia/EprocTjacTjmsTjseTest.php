<?php

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Services\Consultas\Fontes\Advocacia\TjacEprocPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjacEprocSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmsEprocPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmsEprocSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjseEprocPrimeiroGrauFonte;
use App\Services\Consultas\Providers\EprocProvider;
use Illuminate\Support\Facades\Http;

/**
 * eproc de TJAC, TJMS e TJSE — medidos em 2026-10-01 (Fase 1 da expansão). As fixtures são o HTML
 * REAL da origem, em latin-1, capturado pela sonda (ledger em docs/provedores/{tjac,tjms,tjse}-eproc).
 *
 * O parser da família leu os três sem mudança; o que é por tribunal é o TRANSPORTE:
 *  - TJAC: datacenter direto, captcha de IMAGEM nos dois graus;
 *  - TJMS: só residencial; 1º grau Turnstile, 2º grau imagem num host `-download`;
 *  - TJSE: só residencial, Turnstile, host `-down`, ficha só dentro da sessão do captcha.
 */
beforeEach(function () {
    // A saída residencial é do `.env` de produção; no CI ela não existe e a fonte recusa sair
    // direto. O host é sintético e o HTTP é falso: nada sai daqui.
    config()->set('rpa.proxy_residencial', ['ativo' => true, 'host' => 'proxy-sintetico.example', 'porta' => 8080, 'usuario' => '', 'senha' => '']);
    config()->set('consultas.providers.eproc.pausa_ms', 0);
    config()->set('consultas.providers.eproc.max_fichas', 1);
    config()->set('consultas.providers.eproc.custo_captcha', 0.015);
    config()->set('rpa.proxy.ativo', false);
});

function tresTjResposta(string $nome)
{
    return Http::response(
        file_get_contents(base_path("tests/Fixtures/Eproc/{$nome}.html")),
        200,
        ['Content-Type' => 'text/html; charset=ISO-8859-1'],
    );
}

function tresTjSequencia(array $nomes): void
{
    $seq = Http::fakeSequence();

    foreach ($nomes as $nome) {
        $seq->pushResponse(tresTjResposta($nome));
    }
}

function tresTjImagem(int $vezes): TwoCaptcha
{
    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldReceive('resolverImagem')->times($vezes)->andReturn('abc12');

    return $m;
}

function tresTjSemImagem(): TwoCaptcha
{
    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldNotReceive('resolverImagem');

    return $m;
}

function tresTjTurnstile(string $sitekey, int $vezes): CapSolver
{
    $m = Mockery::mock(CapSolver::class);
    $m->shouldReceive('resolverTurnstileSemProxy')->times($vezes)
        ->with($sitekey, Mockery::pattern('/processo_consulta_publica/'))
        ->andReturn('token-turnstile');

    return $m;
}

function tresTjSemTurnstile(): CapSolver
{
    $m = Mockery::mock(CapSolver::class);
    $m->shouldNotReceive('resolverTurnstileSemProxy');

    return $m;
}

// ------------------------------------------------------------------ TJAC

it('TJAC: o migrado do e-SAJ abre no eproc com a trilha inteira, pelo captcha de imagem', function () {
    config()->set('consultas.providers.eproc.portais.tjac.primeiro-grau', ['habilitado' => true, 'url' => 'https://tjac1g.test', 'app' => 'eproc']);
    tresTjSequencia(['tjac_1g_formulario', 'tjac_1g_ficha_migrado', 'tjac_1g_ficha_migrado_eventos']);

    $r = (new EprocProvider(solver: tresTjImagem(1), capsolver: tresTjSemTurnstile()))
        ->consultar('eproc/tjac/primeiro-grau', ['processo' => '00010144120218010014']);
    $p = $r->raw['data'][0]['processos'][0];

    Http::assertSent(fn ($req) => $req->method() === 'POST' && $req['txtInfraCaptcha'] === 'abc12');

    // 111 eventos, do 1 ao 111: a trilha do e-SAJ veio junto na migração.
    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.015)
        ->and($p['processo'])->toBe('0001014-41.2021.8.01.0014')
        ->and($p['ultimas_movimentacoes'])->toHaveCount(111)
        ->and($p['eventos_janela'])->toMatchArray(['menor' => 1, 'maior' => 111])
        ->and($p)->not->toHaveKey('janela_movimentacoes');
});

it('TJAC 2º: a relação por CNPJ traz as 114 linhas com autor, réu e o endereço da ficha', function () {
    config()->set('consultas.providers.eproc.portais.tjac.segundo-grau', ['habilitado' => true, 'url' => 'https://tjac2g.test', 'app' => 'eproc']);
    tresTjSequencia(['tjac_1g_formulario', 'tjac_2g_relacao_por_cnpj']);

    $r = (new EprocProvider(solver: tresTjImagem(1), capsolver: tresTjSemTurnstile()))
        ->consultar('eproc/tjac/segundo-grau', ['documento' => '00000000000191', 'somente_relacao' => true]);
    $processos = $r->raw['data'][0]['processos'];

    Http::assertSent(fn ($req) => $req->method() === 'POST' && $req['txtCpfCnpj'] === '00000000000191' && $req['rdoTipo'] === 'CNPJ');

    expect($r->status)->toBe('sucesso')
        ->and($processos)->toHaveCount(114)
        // A relação traz os dois polos em TODAS as linhas (casados pelo rótulo do cabeçalho).
        ->and(collect($processos)->filter(fn ($p) => filled($p['autor'] ?? null) && filled($p['reu'] ?? null))->count())->toBe(114)
        ->and($processos[0]['ficha_url'])->toContain('hash=')
        ->and(collect($processos)->every(fn ($p) => str_starts_with($p['processo'], '5')))->toBeTrue();
});

// ------------------------------------------------------------------ TJMS

it('TJMS 1º: Turnstile pelo sitekey do tribunal e prazo declarado na ficha', function () {
    config()->set('rpa.proxy_residencial.ativo', true);
    config()->set('consultas.providers.eproc.portais.tjms.primeiro-grau', [
        'habilitado' => true, 'url' => 'https://tjms1g.test', 'app' => 'eproc',
        'captcha' => 'turnstile', 'custo_captcha' => 0.01, 'via_proxy_residencial' => true,
    ]);
    tresTjSequencia(['tjms_1g_formulario', 'tjms_1g_ficha', 'tjms_1g_ficha_eventos']);

    $r = (new EprocProvider(solver: tresTjSemImagem(), capsolver: tresTjTurnstile('0x4AAAAAAB91ikjLkOP1zk-g', 1)))
        ->consultar('eproc/tjms/primeiro-grau', ['processo' => '50000163020268120006']);
    $p = $r->raw['data'][0]['processos'][0];

    Http::assertSent(fn ($req) => $req->method() === 'POST' && $req['cf-turnstile-response'] === 'token-turnstile' && (int) $req['hdnInfraCaptcha'] === 1);

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.01)
        ->and($p['processo'])->toBe('5000016-30.2026.8.12.0006')
        ->and($p['ultimas_movimentacoes'])->toHaveCount(20)
        ->and(implode(' ', array_column($p['ultimas_movimentacoes'], 'movimento')))->toContain('Data inicial da contagem do prazo');
});

it('TJMS e TJSE não saem sem a residencial: recusa antes de gastar captcha ou requisição', function () {
    Http::fake();
    config()->set('rpa.proxy_residencial.ativo', false);
    config()->set('consultas.providers.eproc.portais.tjms.segundo-grau', [
        'habilitado' => true, 'url' => 'https://tjms2g.test', 'app' => 'eproc', 'via_proxy_residencial' => true,
    ]);

    $r = (new EprocProvider(solver: tresTjSemImagem(), capsolver: tresTjSemTurnstile()))
        ->consultar('eproc/tjms/segundo-grau', ['processo' => '50002572220268120000']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

// ------------------------------------------------------------------ TJSE

it('TJSE 1º: Turnstile no host -down, ficha e trilha do número', function () {
    config()->set('rpa.proxy_residencial.ativo', true);
    config()->set('consultas.providers.eproc.portais.tjse.primeiro-grau', [
        'habilitado' => true, 'url' => 'https://tjse1g-down.test', 'app' => 'eproc',
        'captcha' => 'turnstile', 'custo_captcha' => 0.01, 'via_proxy_residencial' => true, 'ficha_exige_sessao' => true,
    ]);
    tresTjSequencia(['tjse_1g_formulario', 'tjse_1g_ficha', 'tjse_1g_ficha_eventos']);

    $r = (new EprocProvider(solver: tresTjSemImagem(), capsolver: tresTjTurnstile('0x4AAAAAAB769VQFAgGcFsNk', 1)))
        ->consultar('eproc/tjse/primeiro-grau', ['processo' => '00000822520268250074']);
    $p = $r->raw['data'][0]['processos'][0];

    expect($r->status)->toBe('sucesso')
        ->and($p['processo'])->toBe('0000082-25.2026.8.25.0074')
        ->and($p['ultimas_movimentacoes'])->toHaveCount(33)
        ->and($p['eventos_janela'])->toMatchArray(['menor' => 1, 'maior' => 33]);
});

it('TJSE: "Nenhum registro encontrado" real vira nada consta, com o captcha declarado', function () {
    config()->set('rpa.proxy_residencial.ativo', true);
    config()->set('consultas.providers.eproc.portais.tjse.primeiro-grau', [
        'habilitado' => true, 'url' => 'https://tjse1g-down.test', 'app' => 'eproc',
        'captcha' => 'turnstile', 'custo_captcha' => 0.01, 'via_proxy_residencial' => true,
    ]);
    tresTjSequencia(['tjse_1g_formulario', 'tjse_nenhum_registro']);

    $r = (new EprocProvider(solver: tresTjSemImagem(), capsolver: tresTjTurnstile('0x4AAAAAAB769VQFAgGcFsNk', 1)))
        ->consultar('eproc/tjse/primeiro-grau', ['documento' => '29979036000140']);

    expect($r->status)->toBe('nao_encontrado')->and($r->price)->toBe(0.01);
});

it('formulário devolvido no lugar da relação é retry, nunca nada consta (o host de entrada do TJSE)', function () {
    config()->set('rpa.proxy_residencial.ativo', true);
    config()->set('consultas.providers.eproc.portais.tjse.primeiro-grau', [
        'habilitado' => true, 'url' => 'https://tjse1g.test', 'app' => 'eproc',
        'captcha' => 'turnstile', 'custo_captcha' => 0.01, 'via_proxy_residencial' => true,
    ]);
    // Medido: POST no `eproc1g` (que redireciona o GET para o `-down`) devolve o formulário.
    tresTjSequencia(['tjse_1g_formulario', 'tjse_1g_formulario']);

    $r = (new EprocProvider(solver: tresTjSemImagem(), capsolver: tresTjTurnstile('0x4AAAAAAB769VQFAgGcFsNk', 1)))
        ->consultar('eproc/tjse/primeiro-grau', ['documento' => '29979036000140']);

    expect($r->status)->toBe('retry');
});

// ------------------------------------------------------------------ fontes e config

it('as cinco fontes falam com o tribunal e o grau certos', function (string $classe, string $chave, string $cnj, int $grau, bool $disputa) {
    $f = new $classe;

    expect($f->chave())->toBe($chave)
        ->and($f->slug())->toBe('eproc/'.substr($chave, 0, 4).'/'.($grau === 1 ? 'primeiro' : 'segundo').'-grau')
        ->and($f->provider())->toBe('eproc')
        ->and($f->tribunaisAtendidos())->toBe([$cnj])
        ->and($f->grausAtendidos())->toBe([$grau])
        ->and($f instanceof FonteReconheceNumero)->toBe($disputa)
        ->and(config("advocacia.precos_por_plano.{$chave}"))->toBe(config('advocacia.precos_por_plano.tjsc_eproc_primeiro_grau'))
        ->and(config("advocacia.esferas.{$chave}"))->toBe('estadual')
        ->and(config("orgaos.por_fonte.{$chave}"))->toBe(substr($chave, 0, 4))
        ->and(config("consultas.fonte_nome.{$chave}"))->toContain('eproc');
})->with([
    [TjacEprocPrimeiroGrauFonte::class, 'tjac_eproc_primeiro_grau', '8.01', 1, true],
    [TjacEprocSegundoGrauFonte::class, 'tjac_eproc_segundo_grau', '8.01', 2, true],
    [TjmsEprocPrimeiroGrauFonte::class, 'tjms_eproc_primeiro_grau', '8.12', 1, true],
    [TjmsEprocSegundoGrauFonte::class, 'tjms_eproc_segundo_grau', '8.12', 2, true],
    [TjseEprocPrimeiroGrauFonte::class, 'tjse_eproc_primeiro_grau', '8.25', 1, false],
]);

it('reconhece o sequencial 5… e o migrado; o 0… nativo é do e-SAJ', function () {
    $f = new TjmsEprocPrimeiroGrauFonte;

    expect($f->reconheceNumero('5000016-30.2026.8.12.0006'))->toBeTrue()
        ->and($f->reconheceNumero('0810514-26.2024.8.12.0002'))->toBeFalse()
        ->and($f->reconheceNumero('0810514-26.2024.8.12.0002', 'eproc'))->toBeTrue()
        ->and($f->reconheceNumero('5000016-30.2026.8.12.0006', 'pje'))->toBeFalse()
        ->and($f->reconheceNumero('123'))->toBeFalse();
});

it('a config de produção nasce desligada, nos hosts finais e com a saída medida', function () {
    $p = config('consultas.providers.eproc.portais');

    foreach (['tjac.primeiro-grau', 'tjac.segundo-grau', 'tjms.primeiro-grau', 'tjms.segundo-grau', 'tjse.primeiro-grau'] as $k) {
        expect(data_get($p, "{$k}.habilitado"))->toBeFalse();
    }

    expect(data_get($p, 'tjms.segundo-grau.url'))->toBe('https://eproc2g-download.tjms.jus.br')
        ->and(data_get($p, 'tjse.primeiro-grau.url'))->toBe('https://eproc1g-down.tjse.jus.br')
        ->and(data_get($p, 'tjac.primeiro-grau.via_proxy_residencial'))->toBeNull()
        ->and(data_get($p, 'tjms.primeiro-grau.via_proxy_residencial'))->toBeTrue()
        ->and(data_get($p, 'tjse.primeiro-grau.ficha_exige_sessao'))->toBeTrue()
        ->and(data_get($p, 'tjms.primeiro-grau.captcha'))->toBe('turnstile')
        ->and(data_get($p, 'tjms.segundo-grau.captcha'))->toBeNull()
        ->and(data_get($p, 'tjac.primeiro-grau.teto_relacao'))->toBe(1000)
        ->and(data_get($p, 'tjac.segundo-grau.teto_relacao'))->toBeNull()
        // Sem acervo no eproc: o 2º grau do TJSE não existe aqui de propósito.
        ->and(data_get($p, 'tjse.segundo-grau'))->toBeNull();
});

it('TJMS e TJSE não completam fichas depois da busca: cada ficha sairia pela banda residencial paga', function () {
    $extras = ['ficha_url' => 'externo_controlador.php?acao=processo_seleciona_publica&hash=abc'];

    // Decisão de 2026-10-01: ~80 KB por ficha pelo residencial, ~R$ 3 numa relação de 1.000 — mais
    // que o preço da consulta. Ficam as 25 fichas da busca; a trilha das demais chega no monitoramento.
    expect((new TjmsEprocPrimeiroGrauFonte)->enderecoDaFicha($extras))->toBeNull()
        ->and((new TjmsEprocSegundoGrauFonte)->enderecoDaFicha($extras))->toBeNull()
        ->and((new TjseEprocPrimeiroGrauFonte)->enderecoDaFicha($extras))->toBeNull()
        // O TJAC lê a ficha direto do nosso IP, de graça: completa normalmente.
        ->and((new TjacEprocPrimeiroGrauFonte)->enderecoDaFicha($extras))->toBe($extras['ficha_url']);
});

it('a busca por OAB vale onde foi medida — e só lá', function () {
    expect((new TjacEprocPrimeiroGrauFonte)->aceitaBuscaPorOab())->toBeTrue()
        ->and((new TjmsEprocPrimeiroGrauFonte)->aceitaBuscaPorOab())->toBeTrue()
        ->and((new TjmsEprocSegundoGrauFonte)->aceitaBuscaPorOab())->toBeTrue()
        ->and((new TjseEprocPrimeiroGrauFonte)->aceitaBuscaPorOab())->toBeTrue()
        ->and((new TjacEprocSegundoGrauFonte)->aceitaBuscaPorOab())->toBeFalse()
        ->and((new TjmsEprocPrimeiroGrauFonte)->params(['oab' => 'MS11972'])['oab'] ?? null)->toBe('MS11972');
});
