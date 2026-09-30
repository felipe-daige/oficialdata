<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Providers\EprocProvider;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * OAB como TERCEIRO eixo de busca, ao lado do número CNJ e do CPF/CNPJ.
 *
 * Medido em 2026-09-29 (`docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md`,
 * §Busca por OAB direto no tribunal): o e-SAJ lista por `cbPesquisa=NUMOAB` (TJSP, TJCE, TJAC,
 * TJAL) e o eproc pelo `txtStrOAB` do mesmo formulário do CPF/CNPJ (TJMG, TJSC, TJRJ). É o que
 * monta a carteira do advogado com os processos PARADOS — os que o DJEN nunca mostra.
 */
beforeEach(function () {
    Cache::flush();
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test', 'cadernos' => ['segundo-grau' => 'cposg']]);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    config()->set('consultas.providers.esaj.max_fichas', 0);
    config()->set('consultas.providers.eproc.portais.trf6.primeiro-grau', ['url' => 'https://eproc.test', 'app' => 'eproc', 'via_proxy' => false]);
    config()->set('consultas.providers.eproc.custo_captcha', 0.015);
    config()->set('rpa.proxy.ativo', false);
});

function esajFixtureOab(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Esaj/{$nome}.html"));
}

it('e-SAJ 1º grau busca pela OAB no formato número+UF', function () {
    Http::fake(['esaj.test/*' => Http::response(esajFixtureOab('tjsp_cpopg_relacao'))]);

    $r = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['oab' => 'OAB/SP 117.177']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['processos'])->not->toBeEmpty();
    Http::assertSent(fn ($req) => str_contains($req->url(), '/cpopg/search.do')
        && ($req->data()['cbPesquisa'] ?? null) === 'NUMOAB'
        && ($req->data()['dadosConsulta.valorConsulta'] ?? null) === '117177SP');
});

it('e-SAJ 2º grau manda a OAB no campo do 2º grau', function () {
    Http::fake(['esaj.test/*' => Http::response(esajFixtureOab('tjsp_cposg_relacao_documento'))]);

    (new EsajProvider)->consultar('esaj/tjsp/segundo-grau', ['oab' => 'SP117177']);

    Http::assertSent(fn ($req) => str_contains($req->url(), '/cposg/search.do')
        && ($req->data()['cbPesquisa'] ?? null) === 'NUMOAB'
        && ($req->data()['dePesquisa'] ?? null) === '117177SP');
});

it('e-SAJ: OAB sem processo é vazio honesto, e não passa pelo controle do zero à esquerda', function () {
    Http::fake(['esaj.test/*' => Http::response(esajFixtureOab('tjsp_cposg_sem_resultado'))]);

    $r = (new EsajProvider)->consultar('esaj/tjsp/segundo-grau', ['oab' => 'SP017177']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->mensagem)->toContain('OAB');
    // O controle por alvo conhecido é do DOCUMENTO começado em zero; OAB não tem esse defeito.
    Http::assertSentCount(1);
});

it('e-SAJ: OAB inválida não chega à origem', function () {
    Http::fake();

    $r = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['oab' => '117177']);

    expect($r->status)->toBe('erro_participante');
    Http::assertNothingSent();
});

it('e-SAJ: número do processo continua tendo prioridade sobre a OAB', function () {
    Http::fake(['esaj.test/*' => Http::response(esajFixtureOab('tjsp_cpopg_ficha'))]);

    (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['processo' => '1000000-00.2024.8.26.0100', 'oab' => 'SP117177']);

    Http::assertNotSent(fn ($req) => ($req->data()['cbPesquisa'] ?? null) === 'NUMOAB');
});

function solverOab(): TwoCaptcha
{
    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldReceive('resolverImagem')->andReturn('tnaa');

    return $m;
}

it('eproc busca pela OAB com a UF na frente e zeros até 6 dígitos', function () {
    $seq = Http::fakeSequence();
    foreach (['trf6_formulario', 'trf6_relacao_por_cnpj'] as $f) {
        $seq->pushResponse(Http::response(file_get_contents(base_path("tests/Fixtures/Eproc/{$f}.html")), 200, ['Content-Type' => 'text/html; charset=ISO-8859-1']));
    }

    $r = (new EprocProvider(solver: solverOab()))->consultar('eproc/trf6/primeiro-grau', ['oab' => '14290/SC']);

    expect($r->status)->toBe('sucesso');
    Http::assertSent(fn ($req) => $req->method() === 'POST'
        && ($req->data()['txtStrOAB'] ?? null) === 'SC014290'
        && ($req->data()['txtCpfCnpj'] ?? null) === ''
        && ! array_key_exists('rdoTipo', $req->data()));
});

it('eproc: OAB inválida não gasta captcha', function () {
    Http::fake();

    $r = (new EprocProvider(solver: solverOab()))->consultar('eproc/trf6/primeiro-grau', ['oab' => 'XX1']);

    expect($r->status)->not->toBe('sucesso');
    Http::assertNothingSent();
});

it('o TJMS busca por OAB nos dois graus — medido depois do captcha no número', function () {
    // Medido em 2026-09-30 com a OAB 9223/MS: 1º grau 62 processos (captcha R$ 0,01), 2º grau 6.
    expect((new App\Services\Consultas\Fontes\Advocacia\TjmsEsajPrimeiroGrauFonte)->aceitaBuscaPorOab())->toBeTrue()
        ->and((new App\Services\Consultas\Fontes\Advocacia\TjmsEsajSegundoGrauFonte)->aceitaBuscaPorOab())->toBeTrue();
});

it('a fonte repassa a OAB só onde a busca por OAB foi medida', function () {
    $alvo = ['oab' => 'SP117177', 'nome' => 'Fulano'];

    expect((new App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte)->params($alvo)['oab'] ?? null)->toBe('SP117177')
        ->and((new App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte)->params($alvo)['oab'] ?? null)->toBe('SP117177')
        ->and((new App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte)->aceitaBuscaPorOab())->toBeTrue()
        // 🔴 TJAM: `NUMOAB` responde "Não existem informações" para OAB ATIVA (3 de 3, 2026-09-29).
        // Repassar ali produziria carteira vazia falsa.
        ->and((new App\Services\Consultas\Fontes\Advocacia\TjamEsajPrimeiroGrauFonte)->params($alvo))->not->toHaveKey('oab')
        ->and((new App\Services\Consultas\Fontes\Advocacia\TjamEsajPrimeiroGrauFonte)->aceitaBuscaPorOab())->toBeFalse();
});

it('somente_relacao não abre ficha nenhuma', function () {
    config()->set('consultas.providers.esaj.max_fichas', 25);
    Http::fake(['esaj.test/*' => Http::response(esajFixtureOab('tjsp_cpopg_relacao'))]);

    $r = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['oab' => 'SP117177', 'somente_relacao' => true]);

    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'])->not->toBeEmpty();
    Http::assertSentCount(1);
});
