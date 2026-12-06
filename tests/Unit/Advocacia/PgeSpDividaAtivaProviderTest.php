<?php

use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PgeSpDividaAtivaFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\PgeSpDividaAtivaProvider;
use Illuminate\Support\Facades\Http;

/**
 * Caminho próprio da `pge_sp_divida_ativa`: a consulta pública de débitos do Site do Contribuinte
 * da PGE-SP (JSF/RichFaces + reCAPTCHA v2). Páginas REAIS colhidas em 2026-10-01: o formulário, a
 * resposta AJAX da troca de tipo, a recusa sem token, um CNPJ fictício sem débito e um devedor com
 * 4 tipos de débito (27 CDAs), com o detalhe de cada tipo e as voltas ao resumo.
 */
function paginaPge(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/PgeSp/{$arquivo}"));
}

function recaptchaPge(?string ...$tokens): RecaptchaV2Cascata
{
    $captcha = Mockery::mock(RecaptchaV2Cascata::class);
    $captcha->shouldReceive('resolver')->andReturn(...$tokens);

    return $captcha;
}

/**
 * @param  list<string>  $consultas  resposta de cada POST "Consultar", em ordem
 */
function fakePge(array $consultas, bool $comDrill = true): void
{
    $seqConsulta = Http::sequence();
    foreach ($consultas as $arquivo) {
        $seqConsulta->push(paginaPge($arquivo), 200);
    }

    Http::fake(function ($request) use ($seqConsulta, $comDrill) {
        if ($request->method() === 'GET') {
            return Http::response(paginaPge('formulario.html'), 200);
        }

        $corpo = $request->data();

        if (isset($corpo['AJAXREQUEST'])) {
            return Http::response(paginaPge('ajax-tipo-cnpj.html'), 200);
        }
        if (in_array('Consultar', $corpo, true)) {
            return $seqConsulta($request);
        }
        if (in_array('Voltar', $corpo, true)) {
            return Http::response(paginaPge('voltar-0.html'), 200);
        }
        foreach (array_keys($corpo) as $campo) {
            if ($comDrill && preg_match('/dataTable:(\d+):lnkConsultaDebito$/', $campo, $m) === 1) {
                return Http::response(paginaPge("drill-{$m[1]}.html"), 200);
            }
        }

        return Http::response('<html>inesperado</html>', 500);
    });
}

beforeEach(function () {
    config()->set('consultas.providers.pge_sp.base_url', 'https://pge.test');
    config()->set('consultas.providers.pge_sp.custo_captcha', 0.02);
    config()->set('advocacia.fontes_publicas_liberadas', ['pge_sp_divida_ativa']);
});

it('provider: devedor com 4 tipos abre cada tipo e devolve as 27 CDAs, com o total da origem', function () {
    fakePge(['resumo-4-tipos.html']);

    $resp = (new PgeSpDividaAtivaProvider(recaptchaPge('tok')))->consultar('pge/sp/divida-ativa', ['cnpj' => '04483021000166']);
    $data = $resp->raw['data'][0];

    expect($resp->status)->toBe('sucesso')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->price)->toBe(0.02)
        ->and($resp->origemRespondeu)->toBeTrue()
        ->and($data['cdas_quantidade'])->toBe(27)
        ->and($data['cdas_lista'])->toHaveCount(27)
        ->and($data['cdas_valor_total'])->toBeFloat()
        ->and($data['cdas_lista'][0])->toMatchArray([
            'tipo' => 'ICMS Autuação',
            'cnpj' => '04.483.021/0001-66',
            'inscricao_estadual' => '582603543116',
            'cda' => '1076821764',
            'referencia' => '01/01/2005',
            'data_inscricao' => '22/03/2012',
            'valor_atualizado' => '18.156,17',
            'normalizado_valor_atualizado' => 18156.17,
        ])
        ->and(collect($data['cdas_lista'])->pluck('tipo')->unique()->values()->all())
        ->toBe(['ICMS Autuação', 'ICMS Declarado', 'IPVA', 'Taxa Judiciária']);
});

it('provider: a origem de cada CDA vem do resumo, pelo tipo', function () {
    fakePge(['resumo-4-tipos.html']);

    $resp = (new PgeSpDividaAtivaProvider(recaptchaPge('tok')))->consultar('x', ['cnpj' => '04483021000166']);

    expect($resp->raw['data'][0]['cdas_lista'][0]['origem'])->not->toBe('');
});

it('provider: a troca de tipo vai por AJAX e a consulta leva o token e o documento formatado', function () {
    fakePge(['negativo.html']);

    (new PgeSpDividaAtivaProvider(recaptchaPge('token-xyz')))->consultar('x', ['cnpj' => '11222333000181']);

    Http::assertSent(fn ($r) => $r->method() === 'POST'
        && ($r->data()['AJAXREQUEST'] ?? null) === '_viewRoot'
        && $r->data()['consultaDebitoForm:decLblTipoConsulta:opcoesPesquisa'] === 'CNPJ');
    Http::assertSent(fn ($r) => $r->method() === 'POST'
        && in_array('Consultar', $r->data(), true)
        && $r->data()['g-recaptcha-response'] === 'token-xyz'
        && $r->data()['consultaDebitoForm:decTxtTipoConsulta:cnpj'] === '11.222.333/0001-81'
        && $r->data()['consultaDebitoForm:decTxtTipoConsulta:tiposDebitosCnpj'] === '0');
});

it('provider: CPF troca o tipo para CPF', function () {
    fakePge(['negativo.html']);

    (new PgeSpDividaAtivaProvider(recaptchaPge('tok')))->consultar('x', ['cpf' => '11144477735']);

    Http::assertSent(fn ($r) => ($r->data()['AJAXREQUEST'] ?? null) === '_viewRoot'
        && $r->data()['consultaDebitoForm:decLblTipoConsulta:opcoesPesquisa'] === 'CPF');
});

it('provider: "Nenhum resultado com os critérios de consulta" é nada consta (612)', function () {
    fakePge(['negativo.html']);

    $resp = (new PgeSpDividaAtivaProvider(recaptchaPge('tok')))->consultar('x', ['cnpj' => '11222333000181']);

    expect($resp->status)->toBe('nao_encontrado')
        ->and($resp->raw['code'])->toBe(612)
        ->and($resp->price)->toBe(0.02);
});

it('provider: "Recaptcha não validado" pede outro token e soma o custo', function () {
    fakePge(['recaptcha-nao-validado.html', 'negativo.html']);

    $resp = (new PgeSpDividaAtivaProvider(recaptchaPge('ruim', 'bom')))->consultar('x', ['cnpj' => '11222333000181']);

    expect($resp->status)->toBe('nao_encontrado')->and($resp->price)->toBe(0.04);
});

it('provider: token não resolvido nas tentativas é retry, sem cobrar o cliente', function () {
    config()->set('consultas.providers.pge_sp.tentativas_captcha', 2);
    fakePge(['recaptcha-nao-validado.html']);

    $resp = (new PgeSpDividaAtivaProvider(recaptchaPge(null, 'ruim')))->consultar('x', ['cnpj' => '11222333000181']);

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->price)->toBe(0.04);
});

it('provider: tipo cujo detalhe não abre fica na relação pelo resumo, sem perder o total', function () {
    fakePge(['resumo-4-tipos.html'], comDrill: false);

    $resp = (new PgeSpDividaAtivaProvider(recaptchaPge('tok')))->consultar('x', ['cnpj' => '04483021000166']);
    $data = $resp->raw['data'][0];

    expect($resp->status)->toBe('sucesso')
        ->and($data['cdas_quantidade'])->toBe(27)
        ->and($data['cdas_lista'])->toHaveCount(4)
        ->and($data['cdas_lista'][1])->toMatchArray(['tipo' => 'ICMS Declarado', 'quantidade' => 18])
        ->and($data['mensagem'])->toContain('detalhe');
});

it('provider: resposta que não se reconhece é retry, nunca nada consta', function () {
    fakePge(['ajax-tipo-cnpj.html']);

    expect((new PgeSpDividaAtivaProvider(recaptchaPge('tok')))->consultar('x', ['cnpj' => '11222333000181'])->status)->toBe('retry');
});

it('provider: origem fora do ar é retry', function () {
    Http::fake(['*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);

    expect((new PgeSpDividaAtivaProvider(recaptchaPge('tok')))->consultar('x', ['cnpj' => '11222333000181'])->status)->toBe('retry');
});

it('provider: documento inválido é fatal sem cobrança e não sai para a rede', function () {
    Http::fake();

    $resp = (new PgeSpDividaAtivaProvider(recaptchaPge('tok')))->consultar('x', ['cnpj' => '123']);

    expect($resp->status)->toBe('fatal')->and($resp->billable)->toBeFalse();
    Http::assertNothingSent();
});

it('contrato: o positivo passa pelo normalizar() da fonte sem ramo novo', function () {
    fakePge(['resumo-4-tipos.html']);
    $fonte = new PgeSpDividaAtivaFonte;

    $resp = (new PgeSpDividaAtivaProvider(recaptchaPge('tok')))->consultar($fonte->slug(), ['cnpj' => '04483021000166']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['pge_sp_divida_ativa'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_registros'])->toBe(27)
        ->and($bloco['valor_total'])->toBeFloat()->toBeGreaterThan(0)
        ->and($bloco['registros'][0])->toMatchArray(['tipo' => 'ICMS Autuação', 'cda' => '1076821764']);
});

it('contrato: o nada consta vira Negativa', function () {
    fakePge(['negativo.html']);
    $fonte = new PgeSpDividaAtivaFonte;

    $resp = (new PgeSpDividaAtivaProvider(recaptchaPge('tok')))->consultar($fonte->slug(), ['cnpj' => '11222333000181']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['pge_sp_divida_ativa'];

    expect($bloco['status'])->toBe('Negativa')->and($bloco['nada_consta'])->toBeTrue();
});

it('troca por env: provider e gate seguem a chave, sem token da revenda', function () {
    config()->set('consultas.infosimples_ativo', false);

    config()->set('consultas.pge_sp_divida_ativa_provider', 'infosimples');
    expect((new PgeSpDividaAtivaFonte)->provider())->toBe('infosimples')
        ->and((new PgeSpDividaAtivaFonte)->pronta())->toBeFalse();

    config()->set('consultas.pge_sp_divida_ativa_provider', 'pge_sp');
    expect((new PgeSpDividaAtivaFonte)->provider())->toBe('pge_sp')
        ->and((new PgeSpDividaAtivaFonte)->pronta())->toBeTrue()
        ->and(app(ProviderResolver::class)->resolver('pge_sp')->nome())->toBe('pge_sp');

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new PgeSpDividaAtivaFonte)->pronta())->toBeFalse();
});

it('registry: a chave da fonte não muda com o caminho', function () {
    config()->set('consultas.pge_sp_divida_ativa_provider', 'pge_sp');

    expect(app(FonteRegistry::class)->get('pge_sp_divida_ativa'))->toBeInstanceOf(PgeSpDividaAtivaFonte::class);
});

it('informa o bloqueio HTTP no formulário sem comprar captcha', function () {
    Http::fake(['*' => Http::response('Acesso bloqueado', 451)]);
    $captcha = Mockery::mock(RecaptchaV2Cascata::class);
    $captcha->shouldNotReceive('resolver');

    $resposta = (new PgeSpDividaAtivaProvider($captcha))->consultar('x', ['cnpj' => '11222333000181']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('HTTP 451')
        ->and($resposta->price)->toBe(0.0);
    Http::assertSentCount(1);
});

it('provider: os ids JSF do gatilho e do "Consultar" saem da página, não de constante (06/12/2026)', function () {
    // A página de 06/12/2026 renumerou os `j_idNN`: gatilho j_id89→j_id72, "Consultar" j_id117→j_id100.
    // Com o id fixo o JSF ignorava o clique e devolvia o formulário: "formato não reconhecido" no lote 1268.
    $formularioNovo = str_replace(
        ['decLblTipoConsulta:j_id89', 'consultaDebitoForm:j_id117'],
        ['decLblTipoConsulta:j_id72', 'consultaDebitoForm:j_id100'],
        paginaPge('formulario.html'),
    );
    expect($formularioNovo)->toContain('j_id72')->toContain('j_id100')->not->toContain('j_id117');

    $consultas = Http::sequence()->push(paginaPge('negativo.html'), 200);
    Http::fake(function ($request) use ($formularioNovo, $consultas) {
        if ($request->method() === 'GET') {
            return Http::response($formularioNovo, 200);
        }
        if (isset($request->data()['AJAXREQUEST'])) {
            return Http::response(paginaPge('ajax-tipo-cnpj.html'), 200);
        }

        return $consultas($request);
    });

    $resposta = (new PgeSpDividaAtivaProvider(recaptchaPge('tok')))->consultar('x', ['cnpj' => '11222333000181']);

    expect($resposta->status)->toBe('nao_encontrado');
    Http::assertSent(fn ($r) => ($r->data()['AJAXREQUEST'] ?? null) === '_viewRoot'
        && ($r->data()['consultaDebitoForm:decLblTipoConsulta:j_id72'] ?? null) === 'consultaDebitoForm:decLblTipoConsulta:j_id72'
        && ! array_key_exists('consultaDebitoForm:decLblTipoConsulta:j_id89', $r->data()));
    Http::assertSent(fn ($r) => ($r->data()['consultaDebitoForm:j_id100'] ?? null) === 'Consultar'
        && ! array_key_exists('consultaDebitoForm:j_id117', $r->data()));
});

it('provider: formulário sem o botão "Consultar" é retry sem comprar captcha', function () {
    $semBotao = str_replace('value="Consultar"', 'value="Pesquisar"', paginaPge('formulario.html'));
    Http::fake(['*' => Http::response($semBotao, 200)]);
    $captcha = Mockery::mock(RecaptchaV2Cascata::class);
    $captcha->shouldNotReceive('resolver');

    $resposta = (new PgeSpDividaAtivaProvider($captcha))->consultar('x', ['cnpj' => '11222333000181']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->price)->toBe(0.0);
});
