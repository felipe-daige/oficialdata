<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Fontes\Advocacia\Trf4ProcessosPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\Trf4ProcessosSegundoGrauFonte;
use App\Services\Consultas\Providers\Trf4ConsultaProvider;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Support\Facades\Http;

/**
 * TRF4 pela Consulta Processual Unificada — medida em 2026-10-01. Fixtures = HTML REAL (latin-1);
 * a relação da Caixa no RS (8.391 processos) foi recortada nas primeiras linhas, sem edição.
 * Contrato: docs/provedores/trf4/consulta.md.
 */
beforeEach(function () {
    config()->set('consultas.providers.trf4_consulta', [
        'habilitado' => true, 'url' => 'https://trf4.test/trf4', 'custo_captcha' => 0.01,
        'max_fichas' => 1, 'paginas_eventos' => 0, 'paginas_eventos_relacao' => 0, 'pausa_ms' => 0, 'proxy_isp' => true,
    ]);
    // Desde 21/12/2026 a origem só responde pela ISP: toda requisição sai por ela.
    config()->set('rpa.proxy_isp', ['ativo' => true, 'host' => 'isp.test', 'porta' => 12323, 'usuario' => 'i', 'senha' => 'j', 'tipo' => 'http']);
    config()->set('egresso.sobrepor', '');
});

function trf4Html(string $nome)
{
    return Http::response(file_get_contents(base_path("tests/Fixtures/Trf4/{$nome}.html")), 200, ['Content-Type' => 'text/html; charset=ISO-8859-1']);
}

function trf4Sequencia(array $nomes): void
{
    $seq = Http::fakeSequence();
    foreach ($nomes as $n) {
        $seq->pushResponse(trf4Html($n));
    }
}

function trf4Turnstile(int $vezes): CapSolver
{
    $m = Mockery::mock(CapSolver::class);
    $m->shouldReceive('resolverTurnstileSemProxy')->times($vezes)
        ->with('0x4AAAAAAAz9OO6niUx_NsLp', Mockery::pattern('/consulta_processual_valida_pesquisa/'))
        ->andReturn('token-turnstile');

    return $m;
}

it('por número: escolhe a seção pelo código de origem e lê a ficha com prazo', function () {
    trf4Sequencia(['formulario', 'ficha']);

    $r = (new Trf4ConsultaProvider(capsolver: trf4Turnstile(1)))->consultar('trf4/primeiro-grau', ['processo' => '50000212720104047101']);
    $p = $r->raw['data'][0]['processos'][0];

    Http::assertSent(fn ($req) => $req->method() === 'GET' && str_contains($req->url(), 'selOrigem=RS') && str_contains($req->url(), 'selForma=NU'));
    Http::assertSent(fn ($req) => $req->method() === 'POST' && $req['cf-turnstile-response'] === 'token-turnstile' && (int) $req['hdnInfraCaptcha'] === 1);

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.01)
        ->and($p['processo'])->toBe('5000021-27.2010.4.04.7101')
        ->and($p['classe'])->toBe('EXECUÇÃO FISCAL')
        ->and($p['vara'])->toBe('Juízo Federal da 1ª VF de Rio Grande')
        ->and($p['valor_acao'])->toBe('R$ 2.132,61')
        ->and($p['exequente'])->toBe('FUNDO DE GARANTIA DO TEMPO DE SERVIÇO - FGTS Advogado: LEONARDO SCHMALZ TATIM')
        ->and($p['ultimas_movimentacoes'])->toHaveCount(10)
        ->and($p['eventos_janela'])->toMatchArray(['maior' => 36, 'menor' => 27])
        // Faltam os eventos 1–26: a janela se declara parcial, nunca "trilha inteira".
        ->and($p['janela_movimentacoes'])->toBe('eventos_publicos_parciais')
        ->and(implode(' ', array_column($p['ultimas_movimentacoes'], 'movimento')))->toContain('Prazo: 15 dias');
    $normalizado = (new Trf4ProcessosPrimeiroGrauFonte)->normalizar($r->raw, $r->status);
    expect($normalizado['trf4_processos_primeiro_grau']['relacao_parcial'] ?? false)->toBeFalse();
});

it('por CNPJ no 1º grau percorre PR, RS e SC e junta as relações', function () {
    // PR: não cadastrado · RS: relação (1 ficha aberta na sessão) · SC: não cadastrado.
    trf4Sequencia(['formulario', 'documento_nao_cadastrado', 'formulario', 'relacao_por_cnpj', 'ficha', 'formulario', 'documento_nao_cadastrado']);

    $r = (new Trf4ConsultaProvider(capsolver: trf4Turnstile(3)))->consultar('trf4/primeiro-grau', ['documento' => '00360305000104']);
    $processos = $r->raw['data'][0]['processos'];

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.03)
        ->and($processos)->toHaveCount(19)
        ->and($processos[0]['exequente'] ?? null)->not->toBeNull()
        ->and($processos[1]['leitura_rasa'])->toBeTrue()
        ->and($processos[1]['vara'])->toBe('3ª Vara Federal de Santo Ângelo')
        ->and($processos[1]['comarca'])->toBe('Santo Ângelo')
        ->and($r->raw['data'][0]['fichas_truncadas'])->toBe(18);
});

it('"CPF/CNPJ não cadastrado" nas três seções é nada consta, com os tokens declarados', function () {
    trf4Sequencia(['formulario', 'documento_nao_cadastrado', 'formulario', 'documento_nao_cadastrado', 'formulario', 'documento_nao_cadastrado']);

    $r = (new Trf4ConsultaProvider(capsolver: trf4Turnstile(3)))->consultar('trf4/primeiro-grau', ['documento' => '29979036000140']);

    expect($r->status)->toBe('nao_encontrado')->and($r->price)->toBe(0.03);
    $normalizado = (new Trf4ProcessosPrimeiroGrauFonte)->normalizar($r->raw, $r->status);
    expect($normalizado['trf4_processos_primeiro_grau']['relacao_parcial'])->toBeTrue();
});

it('uma seção que devolve página desconhecida derruba para retry — nunca nada consta', function () {
    trf4Sequencia(['formulario', 'documento_nao_cadastrado', 'formulario', 'formulario']);

    $r = (new Trf4ConsultaProvider(capsolver: trf4Turnstile(2)))->consultar('trf4/primeiro-grau', ['documento' => '29979036000140']);

    expect($r->status)->toBe('retry');
});

it('2º grau consulta a origem TRF', function () {
    trf4Sequencia(['formulario', 'documento_nao_cadastrado']);

    (new Trf4ConsultaProvider(capsolver: trf4Turnstile(1)))->consultar('trf4/segundo-grau', ['documento' => '29979036000140']);

    Http::assertSent(fn ($req) => $req->method() === 'GET' && str_contains($req->url(), 'selOrigem=TRF'));
});

it('desligado não sai: sem requisição nem captcha', function () {
    Http::fake();
    config()->set('consultas.providers.trf4_consulta.habilitado', false);
    $m = Mockery::mock(CapSolver::class);
    $m->shouldNotReceive('resolverTurnstileSemProxy');

    $r = (new Trf4ConsultaProvider(capsolver: $m))->consultar('trf4/primeiro-grau', ['documento' => '00360305000104']);

    expect($r->status)->toBe('retry');
    Http::assertNothingSent();
});

it('as fontes atendem 4.04 nos dois graus e o roteador as escolhe quando prontas', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau']);
    config()->set('advocacia.fontes_em_manutencao', []);

    $um = new Trf4ProcessosPrimeiroGrauFonte;
    $dois = new Trf4ProcessosSegundoGrauFonte;

    expect($um->slug())->toBe('trf4/primeiro-grau')
        ->and($dois->slug())->toBe('trf4/segundo-grau')
        ->and($um->provider())->toBe('trf4_consulta')
        ->and($um->tribunaisAtendidos())->toBe(['4.04'])
        ->and($um->pronta())->toBeTrue()
        ->and(config('advocacia.precos_por_plano.trf4_processos_primeiro_grau'))->toBe(config('advocacia.precos_por_plano.trf6_eproc_processos'))
        ->and(config('orgaos.por_fonte.trf4_processos_primeiro_grau'))->toBe('trf4')
        ->and(app(TribunalRouter::class)->resolver('50000212720104047101', 1)?->chave())->toBe('trf4_processos_primeiro_grau')
        ->and(app(TribunalRouter::class)->resolver('50000212720104040000', 2)?->chave())->toBe('trf4_processos_segundo_grau');
});

it('PR e SC que só devolvem numeração antiga não viram nada consta, e o resultado avisa', function () {
    // RS: relação recortada (19 CNJ + 22 antigos); PR e SC: não cadastrado.
    trf4Sequencia(['formulario', 'documento_nao_cadastrado', 'formulario', 'relacao_por_cnpj', 'formulario', 'documento_nao_cadastrado']);
    config()->set('consultas.providers.trf4_consulta.max_fichas', 0);

    $r = (new Trf4ConsultaProvider(capsolver: trf4Turnstile(3)))->consultar('trf4/primeiro-grau', ['documento' => '00360305000104']);
    $bloco = (new Trf4ProcessosPrimeiroGrauFonte)->normalizar($r->raw, $r->status)['trf4_processos_primeiro_grau'];

    expect($r->raw['data'][0]['processos_numeracao_antiga'])->toBe(22)
        ->and($bloco['mensagem'])->toContain('No Paraná e em Santa Catarina')
        ->and($bloco['relacao_parcial'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('22 processo(s) com numeração antiga');
});

it('relação maior que o corte guarda os primeiros e declara o total real', function () {
    trf4Sequencia(['formulario', 'relacao_por_cnpj']);
    config()->set('consultas.providers.trf4_consulta.max_fichas', 0);
    config()->set('consultas.providers.trf4_consulta.max_processos', 5);

    $r = (new Trf4ConsultaProvider(capsolver: trf4Turnstile(1)))->consultar('trf4/segundo-grau', ['documento' => '00360305000104']);
    $bloco = (new Trf4ProcessosSegundoGrauFonte)->normalizar($r->raw, $r->status)['trf4_processos_segundo_grau'];

    expect($r->raw['data'][0]['processos'])->toHaveCount(5)
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(19)
        ->and($bloco['relacao_limitada'])->toBeTrue();
});

it('toda requisição sai pela ISP, da busca ao POST do Turnstile e à ficha', function () {
    Http::preventStrayRequests();
    $proxies = [];
    $respostas = ['formulario', 'relacao_por_cnpj', 'ficha'];
    Http::fake(function ($request, $options) use (&$proxies, &$respostas) {
        $proxies[] = [$request->method(), $options['proxy'] ?? null];

        return trf4Html(array_shift($respostas));
    });

    $r = (new Trf4ConsultaProvider(capsolver: trf4Turnstile(1)))->consultar('trf4/segundo-grau', ['documento' => '00360305000104']);
    $isp = 'http://i:j@isp.test:12323';

    expect($r->status)->toBe('sucesso')
        ->and($proxies)->toBe([['GET', $isp], ['POST', $isp], ['GET', $isp]]);
});

it('sem a ISP a consulta recusa: nenhuma requisição, nenhum captcha, e a fonte não fica pronta', function () {
    Http::fake();
    config()->set('advocacia.fontes_publicas_liberadas', ['trf4_processos_primeiro_grau']);
    config()->set('rpa.proxy_isp.host', '');
    $m = Mockery::mock(CapSolver::class);
    $m->shouldNotReceive('resolverTurnstileSemProxy');

    $r = (new Trf4ConsultaProvider(capsolver: $m))->consultar('trf4/primeiro-grau', ['documento' => '00360305000104']);

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        ->and(App\Support\Egresso\Egresso::para('trf4_consulta')->recusa())->toBeTrue();
    Http::assertNothingSent();

    config()->set('rpa.proxy_isp.ativo', false);
    expect((new Trf4ProcessosPrimeiroGrauFonte)->pronta())->toBeFalse();
});

it('com `proxy_isp` desligado volta a sair direto', function () {
    config()->set('consultas.providers.trf4_consulta.proxy_isp', false);
    $proxies = [];
    $respostas = ['formulario', 'documento_nao_cadastrado'];
    Http::fake(function ($request, $options) use (&$proxies, &$respostas) {
        $proxies[] = $options['proxy'] ?? null;

        return trf4Html(array_shift($respostas));
    });

    (new Trf4ConsultaProvider(capsolver: trf4Turnstile(1)))->consultar('trf4/segundo-grau', ['documento' => '29979036000140']);

    expect(App\Support\Egresso\Egresso::para('trf4_consulta')->tipo)->toBe('direto')
        ->and($proxies)->toBe([null, null]);
});
