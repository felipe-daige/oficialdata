<?php

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Fontes\Advocacia\TjrjEprocPrimeiroGrauFonte;
use App\Services\Consultas\Providers\EprocProvider;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Support\Facades\Http;

/**
 * TJRJ pelo eproc — medido em 2026-09-17, do IP de produção, SEM proxy.
 *
 * Mesma aplicação do TRF6 e do TJMG, com TRÊS diferenças que o `EprocProvider` não conhecia. As
 * fixtures são o HTML real da origem, em latin-1, como ela serve:
 *
 *  1. **O captcha é Cloudflare Turnstile, não imagem.** O `divInfraCaptcha` traz `cf-turnstile` com
 *     sitekey, e não há `txtInfraCaptcha` no formulário. O token resolvido SEM proxy foi aceito —
 *     ao contrário do Turnstile da unificada do TJSP, este não amarra o token ao IP.
 *  2. **Só um dos três nós do balanceador atende a consulta pública.** `eproc1g.tjrj.jus.br`
 *     resolve para três IPs da AWS; dois respondem `403` de 199 bytes a TODA requisição, direto ou
 *     pelo proxy residencial, e um responde `200`. Sem fixar o nó, metade das consultas morre na
 *     porta e o POST pode cair num nó diferente do formulário.
 *  3. **A ficha NÃO abre fora de uma sessão que passou pelo captcha.** No TJMG o `hash` da linha
 *     abre sem cookie; aqui devolve o formulário. Mas abre em QUALQUER sessão que já resolveu um
 *     captcha, não só na da busca que o gerou — então completar custa um token por sessão, não
 *     um por ficha.
 *
 * 🔴 **E uma quarta, que foi erro de medição corrigido no mesmo dia.** O 2º grau EXISTE: o `403`
 * era do host de LOGIN (`eproc2g`), e a consulta pública mora no `-cp` (`eproc2g-cp`), que responde
 * `200` pela saída RESIDENCIAL — daqui o balanceador da AWS recusa. Medir o host errado produz
 * exatamente a frase que uma origem fechada produziria.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_eproc_primeiro_grau']);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.providers.eproc.portais.tjrj', [
        'primeiro-grau' => [
            'url' => 'https://tjrj1g.test',
            'app' => 'eproc',
            'via_proxy' => false,
            'captcha' => 'turnstile',
            'custo_captcha' => 0.01,
            'fixar_no' => true,
            'ficha_exige_sessao' => true,
            'teto_relacao' => 1000,
        ],
    ]);
    config()->set('consultas.providers.eproc.custo_captcha', 0.015);
    config()->set('consultas.providers.eproc.pausa_ms', 0);
    config()->set('consultas.providers.eproc.max_fichas', 1);
    config()->set('rpa.proxy.ativo', false);
});

const TJRJ_SLUG = 'eproc/tjrj/primeiro-grau';
const TJRJ_SITEKEY = '0x4AAAAAABrT2I820M7cd07z';

function tjrjResposta(string $nome, int $status = 200)
{
    return Http::response(
        file_get_contents(base_path("tests/Fixtures/Eproc/{$nome}.html")),
        $status,
        ['Content-Type' => 'text/html; charset=ISO-8859-1'],
    );
}

/** O `403` de 199 bytes que os nós quebrados devolvem — é o corpo real, não um genérico. */
function tjrjNoRecusado()
{
    return Http::response(
        "<!DOCTYPE HTML PUBLIC \"-//IETF//DTD HTML 2.0//EN\">\n<html><head>\n<title>403 Forbidden</title>\n</head><body>\n<h1>Forbidden</h1>\n<p>You don't have permission to access this resource.</p>\n</body></html>\n",
        403,
    );
}

function tjrjSequencia(array $respostas): void
{
    $seq = Http::fakeSequence();

    foreach ($respostas as $r) {
        $seq->pushResponse(is_string($r) ? tjrjResposta($r) : $r);
    }
}

function tjrjTurnstile(int $vezes): CapSolver
{
    $m = Mockery::mock(CapSolver::class);
    $m->shouldReceive('resolverTurnstileSemProxy')
        ->times($vezes)
        ->with(TJRJ_SITEKEY, Mockery::pattern('/processo_consulta_publica/'))
        ->andReturn('token-turnstile');

    return $m;
}

/** O captcha de imagem nunca pode ser chamado num portal Turnstile — seria um token pago por nada. */
function tjrjSemImagem(): TwoCaptcha
{
    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldNotReceive('resolverImagem');

    return $m;
}

function tjrjProvider(CapSolver $capsolver, array $nos = []): EprocProvider
{
    return new EprocProvider(solver: tjrjSemImagem(), capsolver: $capsolver, dns: fn () => $nos);
}

// ------------------------------------------------------------------ Turnstile

it('resolve o Turnstile sem proxy e posta o token no campo que o eproc valida', function () {
    tjrjSequencia(['tjrj_formulario', 'tjrj_ficha_10_eventos', 'tjrj_ficha_completa']);

    $r = tjrjProvider(tjrjTurnstile(1))->consultar(TJRJ_SLUG, ['processo' => '30294723620248190038']);

    Http::assertSent(fn ($req) => $req->method() === 'POST'
        && $req['cf-turnstile-response'] === 'token-turnstile'
        && (string) $req['hdnInfraCaptcha'] === '1'
        && $req['hdnInfraPrefixoCookie'] === 'TJRJ_Eproc_'
        && $req['txtNumProcesso'] === '30294723620248190038'
        // O formulário do TJRJ não tem o campo do captcha de imagem.
        && ! isset($req['txtInfraCaptcha']));

    expect($r->status)->toBe('sucesso')
        // O custo é o do Turnstile DESTE portal, não o do captcha de imagem da família.
        ->and($r->price)->toBe(0.01);
});

it('lê a ficha do TJRJ com a trilha inteira e o prazo escrito no evento', function () {
    tjrjSequencia(['tjrj_formulario', 'tjrj_ficha_10_eventos', 'tjrj_ficha_completa']);

    $p = tjrjProvider(tjrjTurnstile(1))
        ->consultar(TJRJ_SLUG, ['processo' => '30294723620248190038'])
        ->raw['data'][0]['processos'][0];

    $texto = implode(' ', array_column($p['ultimas_movimentacoes'], 'movimento'));

    // 10 na primeira tela, 14 no `eventos=true` — do 1 ao 14.
    expect($p['ultimas_movimentacoes'])->toHaveCount(14)
        ->and($p['eventos_janela'])->toMatchArray(['menor' => 1, 'maior' => 14])
        ->and($p)->not->toHaveKey('janela_movimentacoes')
        ->and($p['processo'])->toBe('3029472-36.2024.8.19.0038')
        ->and($texto)->toContain('Data inicial da contagem do prazo');
});

it('busca por CNPJ devolve a relação com autor, réu e o endereço da ficha de cada linha', function () {
    tjrjSequencia(['tjrj_formulario', 'tjrj_relacao_por_cnpj', 'tjrj_ficha_10_eventos', 'tjrj_ficha_completa']);

    $r = tjrjProvider(tjrjTurnstile(1))->consultar(TJRJ_SLUG, ['documento' => '60444437000146']);

    Http::assertSent(fn ($req) => $req->method() === 'POST'
        && $req['txtCpfCnpj'] === '60444437000146'
        && $req['rdoTipo'] === 'CNPJ');

    $processos = $r->raw['data'][0]['processos'];

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(3)
        ->and($processos[0]['ultimas_movimentacoes'])->toHaveCount(14)
        ->and($processos[1]['leitura_rasa'])->toBeTrue()
        ->and($processos[1]['autor'])->toBe('MUNICIPIO DE VOLTA REDONDA')
        ->and($processos[1]['reu'])->toBe('LIGHT SERVICOS DE ELETRICIDADE S A')
        ->and($processos[1]['ficha_url'])->toContain('hash=');
});

// ------------------------------------------------------------------ nó do balanceador

it('passa pelo nó que recusa e fixa o que atende', function () {
    tjrjSequencia([tjrjNoRecusado(), 'tjrj_formulario', 'tjrj_ficha_10_eventos', 'tjrj_ficha_completa']);

    $r = tjrjProvider(tjrjTurnstile(1), ['10.0.0.1', '10.0.0.2'])
        ->consultar(TJRJ_SLUG, ['processo' => '30294723620248190038']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['processos'][0]['ultimas_movimentacoes'])->toHaveCount(14);
});

it('nenhum nó atendendo é retry sem gastar captcha — nunca nada consta', function () {
    tjrjSequencia([tjrjNoRecusado(), tjrjNoRecusado()]);

    $r = tjrjProvider(tjrjTurnstile(0), ['10.0.0.1', '10.0.0.2'])
        ->consultar(TJRJ_SLUG, ['processo' => '30294723620248190038']);

    expect($r->status)->toBe('retry')
        ->and($r->price)->toBe(0.0)
        ->and($r->mensagem)->toContain('formulário');
});

// ------------------------------------------------------------------ ficha que exige sessão

it('a ficha endereçada sem sessão abre pela busca por número, e a seguinte reusa a sessão', function () {
    tjrjSequencia([
        // 1ª ficha: formulário, POST por número (ficha), eventos=true.
        'tjrj_formulario', 'tjrj_ficha_10_eventos', 'tjrj_ficha_completa',
        // 2ª ficha: o hash abre direto na sessão que já passou pelo captcha.
        'tjrj_ficha_10_eventos', 'tjrj_ficha_completa',
    ]);

    $provider = tjrjProvider(tjrjTurnstile(1));
    $endereco = 'externo_controlador.php?acao=processo_seleciona_publica&num_processo=30294723620248190038&hash=aaa';

    $primeira = $provider->consultar(TJRJ_SLUG, ['ficha_url' => $endereco, 'processo' => '3029472-36.2024.8.19.0038']);
    $segunda = $provider->consultar(TJRJ_SLUG, ['ficha_url' => $endereco.'b', 'processo' => '3029472-36.2024.8.19.0038']);

    expect($primeira->status)->toBe('sucesso')
        ->and($primeira->price)->toBe(0.01)
        // O endereço volta no registro: sem ele a gravação apagaria o `ficha_url` do acervo.
        ->and($primeira->raw['data'][0]['processos'][0]['ficha_url'])->toBe($endereco)
        ->and($segunda->status)->toBe('sucesso')
        ->and($segunda->price)->toBe(0.0)
        ->and($segunda->raw['data'][0]['processos'][0]['ultimas_movimentacoes'])->toHaveCount(14);
});

it('sessão que caiu é refeita pela busca por número, com um captcha novo', function () {
    tjrjSequencia([
        'tjrj_formulario', 'tjrj_ficha_10_eventos', 'tjrj_ficha_completa',
        // O hash devolve o FORMULÁRIO: a sessão expirou na origem.
        'tjrj_formulario',
        'tjrj_formulario', 'tjrj_ficha_10_eventos', 'tjrj_ficha_completa',
    ]);

    $provider = tjrjProvider(tjrjTurnstile(2));
    $endereco = 'externo_controlador.php?acao=processo_seleciona_publica&num_processo=30294723620248190038&hash=aaa';

    $provider->consultar(TJRJ_SLUG, ['ficha_url' => $endereco, 'processo' => '30294723620248190038']);
    $segunda = $provider->consultar(TJRJ_SLUG, ['ficha_url' => $endereco, 'processo' => '30294723620248190038']);

    expect($segunda->status)->toBe('sucesso')
        ->and($segunda->price)->toBe(0.01)
        ->and($segunda->raw['data'][0]['processos'][0]['ultimas_movimentacoes'])->toHaveCount(14);
});

it('ficha endereçada sem sessão e sem número é retry, sem requisição nem captcha', function () {
    Http::fake();

    $r = tjrjProvider(tjrjTurnstile(0))->consultar(TJRJ_SLUG, [
        'ficha_url' => 'externo_controlador.php?acao=processo_seleciona_publica&hash=aaa',
    ]);

    expect($r->status)->toBe('retry')
        ->and($r->price)->toBe(0.0);

    Http::assertNothingSent();
});

// ------------------------------------------------------------------ a fonte

it('a fonte fala com o eproc do TJRJ no 1º grau, busca por documento e declara o custo do Turnstile', function () {
    $f = new TjrjEprocPrimeiroGrauFonte;

    expect($f->chave())->toBe('tjrj_eproc_primeiro_grau')
        ->and($f->provider())->toBe('eproc')
        ->and($f->slug())->toBe(TJRJ_SLUG)
        ->and($f->tribunaisAtendidos())->toBe(['8.19'])
        ->and($f->grausAtendidos())->toBe([1])
        ->and($f->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($f->custoCreditos())->toBe(0.01)
        ->and($f->tetoDaRelacao())->toBe(1000)
        ->and($f->siglaCurta())->toBe('TJRJ-1')
        ->and($f->origemPorExtenso())->toBe('O Tribunal de Justiça do Rio de Janeiro (TJRJ)')
        ->and($f->pronta())->toBeTrue();
});

it('o custo do portal sem Turnstile continua sendo o da família', function () {
    config()->set('consultas.providers.eproc.portais.tjmg.primeiro-grau', [
        'url' => 'https://tjmg1g.test', 'app' => 'eproc', 'via_proxy' => false,
    ]);
    config()->set('advocacia.fontes_publicas_liberadas', ['tjmg_eproc_primeiro_grau']);

    expect((new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte)->custoCreditos())->toBe(0.015);
});

it('o card processual do Rio é o eproc direto, e as duas revendas saem da prateleira', function () {
    // Mesmo desfecho do TJMG: as duas pagas estavam na vitrine como "em manutenção" — o legado
    // travado no `600` e o eproc da InfoSimples que não trazia movimentação. Três cards do mesmo
    // tribunal, dois mortos, seria o cliente escolhendo entre o que funciona e o que não funciona.
    // As classes seguem registradas: o kit de conferência e processo antigo não ficam órfãos.
    expect(config('advocacia.grupos.processual.fontes'))
        ->toContain('tjrj_eproc_primeiro_grau')
        ->not->toContain('tjrj_eproc_processos')
        ->not->toContain('tjrj_processos')
        ->and(config('advocacia.esferas.tjrj_eproc_primeiro_grau'))->toBe('estadual')
        ->and(config('consultas.fonte_nome.tjrj_eproc_primeiro_grau'))->toBe('TJRJ / eproc — Processos do 1º grau (Rio de Janeiro)')
        ->and(config('advocacia.precos_por_plano.tjrj_eproc_primeiro_grau'))->toBe(config('advocacia.precos_por_plano.tjmg_eproc_primeiro_grau'));
});

it('o monitoramento e a vigilância passam a cobrir o 1º grau do Rio, e só ele', function () {
    $router = app(TribunalRouter::class);

    expect($router->fonteDoDestino('8.19', 1)?->chave())->toBe('tjrj_eproc_primeiro_grau')
        ->and($router->cobreDestino('8.19', 1))->toBeTrue()
        ->and($router->cobreDestinoPorDocumento('8.19', 1))->toBeTrue()
        // Sem consulta pública no 2º grau: prometer cobertura ali seria vender o que não se lê.
        ->and($router->cobreDestino('8.19', 2))->toBeFalse();
});

// ------------------------------------------------------------------ 2º grau (host -cp, saída residencial)

/**
 * O 2º grau do TJRJ existe, e a primeira medição (2026-09-17) disse o contrário por bater no host
 * ERRADO. `eproc2g.tjrj.jus.br` é o host de LOGIN e devolve `403` à consulta pública em todos os
 * nós; quem serve a consulta pública é `eproc2g-cp.tjrj.jus.br` — o `-cp` que a própria InfoSimples
 * usa. E ele tem a trava inversa do 1º grau: o balanceador da AWS recusa o nosso datacenter
 * (`403` de 520 b, `Server: awselb/2.0`) e responde `200` pela saída RESIDENCIAL.
 */
it('o 2º grau fala com o host de consulta pública e exige saída residencial', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_eproc_segundo_grau']);
    config()->set('consultas.providers.eproc.portais.tjrj.segundo-grau', [
        'url' => 'https://tjrj2gcp.test', 'app' => 'eproc', 'via_proxy' => false,
        'via_proxy_residencial' => true, 'captcha' => 'turnstile', 'custo_captcha' => 0.01,
        'ficha_exige_sessao' => true, 'teto_relacao' => 1000,
    ]);
    config()->set('rpa.proxy_residencial.ativo', true);

    $f = new \App\Services\Consultas\Fontes\Advocacia\TjrjEprocSegundoGrauFonte;

    expect($f->chave())->toBe('tjrj_eproc_segundo_grau')
        ->and($f->slug())->toBe('eproc/tjrj/segundo-grau')
        ->and($f->tribunaisAtendidos())->toBe(['8.19'])
        ->and($f->grausAtendidos())->toBe([2])
        ->and($f->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($f->tetoDaRelacao())->toBe(1000)
        ->and($f->siglaCurta())->toBe('TJRJ-2')
        ->and($f->custoCreditos())->toBe(0.01)
        ->and($f->pronta())->toBeTrue();

    // Sem saída residencial a fonte NÃO nasce: daqui a origem só devolve `403`, e uma fonte que só
    // sabe dar retry vira tribunal "coberto" que nunca responde.
    config()->set('rpa.proxy_residencial.ativo', false);

    expect((new \App\Services\Consultas\Fontes\Advocacia\TjrjEprocSegundoGrauFonte)->pronta())->toBeFalse();
});

it('sem saída residencial o provider recusa antes de gastar captcha ou requisição', function () {
    config()->set('consultas.providers.eproc.portais.tjrj.segundo-grau', [
        'url' => 'https://tjrj2gcp.test', 'app' => 'eproc', 'via_proxy' => false,
        'via_proxy_residencial' => true, 'captcha' => 'turnstile', 'custo_captcha' => 0.01,
    ]);
    config()->set('rpa.proxy_residencial.ativo', false);
    Http::fake();

    $r = tjrjProvider(tjrjTurnstile(0))->consultar('eproc/tjrj/segundo-grau', ['documento' => '60444437000146']);

    expect($r->status)->toBe('retry')
        ->and($r->price)->toBe(0.0)
        ->and($r->mensagem)->toContain('residencial');

    Http::assertNothingSent();
});

it('o Rio passa a ser coberto nos DOIS graus', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_eproc_primeiro_grau', 'tjrj_eproc_segundo_grau']);
    config()->set('consultas.providers.eproc.portais.tjrj.segundo-grau', [
        'url' => 'https://tjrj2gcp.test', 'app' => 'eproc', 'via_proxy' => false,
        'via_proxy_residencial' => true, 'captcha' => 'turnstile', 'ficha_exige_sessao' => true, 'teto_relacao' => 1000,
    ]);
    config()->set('rpa.proxy_residencial.ativo', true);

    $router = app(TribunalRouter::class);

    expect($router->fonteDoDestino('8.19', 2)?->chave())->toBe('tjrj_eproc_segundo_grau')
        ->and($router->cobreDestino('8.19', 2))->toBeTrue()
        ->and($router->cobreDestinoPorDocumento('8.19', 2))->toBeTrue()
        ->and(config('advocacia.grupos.processual.fontes'))->toContain('tjrj_eproc_segundo_grau')
        ->and(config('consultas.fonte_nome.tjrj_eproc_segundo_grau'))->toBe('TJRJ / eproc — Processos do 2º grau (Rio de Janeiro)');
});
