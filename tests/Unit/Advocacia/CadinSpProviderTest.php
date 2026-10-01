<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PrefSpCadinFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\CadinSpProvider;
use Illuminate\Support\Facades\Http;

/**
 * Caminho próprio da `pref_sp_cadin`: a consulta pública do CADIN Municipal de São Paulo. As
 * páginas são as REAIS, colhidas em 2026-10-01: o formulário, a Petrobras (139 pendências em 2
 * órgãos), a Univen (1), a CPFL (nada consta) e a resposta a um captcha errado. O JWT do componente
 * de consentimento saiu como `TOKEN_REMOVIDO`.
 */
function paginaCadinSp(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/CadinSp/{$arquivo}"));
}

function ocrCadin(?string ...$respostas): TwoCaptcha
{
    $ocr = Mockery::mock(TwoCaptcha::class);
    $ocr->shouldReceive('resolverImagem')->andReturn(...$respostas);

    return $ocr;
}

/** @param  list<string>|string  $resultados  um por POST, em ordem */
function fakeCadinSp(array|string $resultados): void
{
    $sequencia = Http::sequence();
    foreach ((array) $resultados as $arquivo) {
        $sequencia->push(paginaCadinSp($arquivo), 200);
    }

    Http::fake(function ($request) use ($sequencia) {
        if (str_contains($request->url(), 'CaptchaImage.aspx')) {
            return Http::response("\x89PNG-captcha", 200, ['Content-Type' => 'image/png']);
        }

        return $request->method() === 'POST'
            ? $sequencia($request)
            : Http::response(paginaCadinSp('formulario.html'), 200);
    });
}

beforeEach(function () {
    config()->set('consultas.providers.cadin_sp.base_url', 'https://cadin.test/cadin/');
    config()->set('consultas.providers.cadin_sp.custo_captcha', 0.01);
    config()->set('advocacia.fontes_publicas_liberadas', ['pref_sp_cadin']);
});

it('provider: CNPJ com pendências vira sucesso com a relação por órgão e o custo do OCR', function () {
    fakeCadinSp('positivo-petrobras.html');

    $resp = (new CadinSpProvider(ocrCadin('6N4K')))->consultar('pref/sp/sao-paulo/cadin', ['cnpj' => '33000167000101']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->price)->toBe(0.01)
        ->and($resp->origemRespondeu)->toBeTrue()
        ->and($resp->raw['data'][0]['pendencias'])->toHaveCount(2)
        ->and($resp->raw['data'][0]['pendencias'][0])->toBe([
            'orgao_responsavel' => 'Procuradoria Geral do Município - Departamento Fiscal da Procuradoria Geral do Município',
            'pendencias' => 110,
            'local_para_regularizacao' => 'Acesse o portal eletrônico em: https://dividaativa.prefeitura.sp.gov.br',
        ])
        ->and($resp->raw['data'][0]['pendencias'][1]['pendencias'])->toBe(29)
        ->and($resp->raw['data'][0]['mensagem'])->toContain('139 pendências')->toContain('CNPJ Raiz 33.000.167/0000-00')
        ->and($resp->paginas)->toHaveCount(1);
});

it('provider: o POST leva o captcha, o CNPJ formatado e o posicionador sem o qual a origem dá 500', function () {
    fakeCadinSp('negativo.html');

    (new CadinSpProvider(ocrCadin('4YWM')))->consultar('x', ['cnpj' => '33050196000188']);

    Http::assertSent(function ($r) {
        if ($r->method() !== 'POST') {
            return false;
        }
        $corpo = $r->data();

        return $corpo['txt_CNPJ'] === '33.050.196/0001-88'
            && $corpo['txtimg'] === '4YWM'
            && $corpo['txt_Esconde'] === 'cnpj'
            && $corpo['cmd_Pesq'] === 'Pesquisar'
            && $corpo['PageProdamSPPosicao'] !== ''
            && $corpo['__VIEWSTATE'] !== ''
            // O navegador NÃO envia o token do componente de consentimento.
            && ! array_key_exists('consentimento:__tokencac', $corpo);
    });
    Http::assertSent(fn ($r) => str_contains($r->url(), 'CaptchaImage.aspx?guid=6a3a9778-ef00-4e26-9060-8517e7c9e61f'));
});

it('provider: o OCR minúsculo vai em maiúsculas (a tela pede "letras em maiúsculo")', function () {
    fakeCadinSp('negativo.html');

    (new CadinSpProvider(ocrCadin('4ywm')))->consultar('x', ['cnpj' => '33050196000188']);

    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->data()['txtimg'] === '4YWM');
});

it('provider: CPF vai com a máscara de CPF', function () {
    fakeCadinSp('negativo.html');

    (new CadinSpProvider(ocrCadin('4YWM')))->consultar('x', ['cpf' => '11144477735']);

    Http::assertSent(fn ($r) => $r->method() === 'POST'
        && $r->data()['txt_CNPJ'] === '111.444.777-35'
        && $r->data()['txt_Esconde'] === 'cpf');
});

it('provider: "não foram encontradas pendências" é nada consta (612), com a frase da origem', function () {
    fakeCadinSp('negativo.html');

    $resp = (new CadinSpProvider(ocrCadin('4YWM')))->consultar('x', ['cnpj' => '33050196000188']);

    expect($resp->status)->toBe('nao_encontrado')
        ->and($resp->raw['code'])->toBe(612)
        ->and($resp->mensagem)->toContain('NÃO FORAM ENCONTRADAS PENDÊNCIAS')
        ->and($resp->price)->toBe(0.01)
        ->and($resp->paginas)->toHaveCount(1);
});

it('provider: captcha errado pede outro desafio e soma o custo de cada OCR', function () {
    fakeCadinSp(['captcha-errado.html', 'positivo-1.html']);

    $resp = (new CadinSpProvider(ocrCadin('AAAA', 'EUYP')))->consultar('x', ['cnpj' => '67276923000141']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->price)->toBe(0.02)
        ->and($resp->raw['data'][0]['pendencias'])->toHaveCount(1)
        ->and($resp->raw['data'][0]['pendencias'][0]['pendencias'])->toBe(1);
});

it('provider: captcha não resolvido nas tentativas é retry, sem cobrar o cliente', function () {
    config()->set('consultas.providers.cadin_sp.tentativas_captcha', 3);
    fakeCadinSp(['captcha-errado.html', 'captcha-errado.html']);

    $resp = (new CadinSpProvider(ocrCadin('AAAA', null, 'BBBB')))->consultar('x', ['cnpj' => '67276923000141']);

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->price)->toBe(0.03);
});

it('provider: página que não se reconhece é retry, nunca nada consta', function () {
    Http::fake(function ($request) {
        if (str_contains($request->url(), 'CaptchaImage.aspx')) {
            return Http::response('png', 200);
        }

        return $request->method() === 'POST'
            ? Http::response('<html>Runtime Error</html>', 500)
            : Http::response(paginaCadinSp('formulario.html'), 200);
    });

    expect((new CadinSpProvider(ocrCadin('XXXX')))->consultar('x', ['cnpj' => '33050196000188'])->status)->toBe('retry');
});

it('provider: origem fora do ar é retry', function () {
    Http::fake(['*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);

    expect((new CadinSpProvider(ocrCadin('XXXX')))->consultar('x', ['cnpj' => '33050196000188'])->status)->toBe('retry');
});

it('provider: documento inválido é fatal sem cobrança e não sai para a rede', function () {
    Http::fake();

    $resp = (new CadinSpProvider(ocrCadin('XXXX')))->consultar('x', ['cnpj' => '123']);

    expect($resp->status)->toBe('fatal')->and($resp->billable)->toBeFalse();
    Http::assertNothingSent();
});

it('contrato: o positivo passa pelo normalizar() da fonte sem ramo novo', function () {
    fakeCadinSp('positivo-petrobras.html');
    $fonte = new PrefSpCadinFonte;

    $resp = (new CadinSpProvider(ocrCadin('6N4K')))->consultar($fonte->slug(), ['cnpj' => '33000167000101']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['pref_sp_cadin'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_registros'])->toBe(2)
        ->and($bloco['total_pendencias'])->toBe(139)
        ->and($bloco['registros'][1]['orgao_responsavel'])->toContain('Tributos Imobiliários');
});

it('contrato: o nada consta vira Negativa', function () {
    fakeCadinSp('negativo.html');
    $fonte = new PrefSpCadinFonte;

    $resp = (new CadinSpProvider(ocrCadin('4YWM')))->consultar($fonte->slug(), ['cnpj' => '33050196000188']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['pref_sp_cadin'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue();
});

it('troca por env: provider e gate seguem a chave, sem token da revenda', function () {
    config()->set('consultas.infosimples_ativo', false);

    config()->set('consultas.pref_sp_cadin_provider', 'infosimples');
    expect((new PrefSpCadinFonte)->provider())->toBe('infosimples')
        ->and((new PrefSpCadinFonte)->pronta())->toBeFalse();

    config()->set('consultas.pref_sp_cadin_provider', 'cadin_sp');
    expect((new PrefSpCadinFonte)->provider())->toBe('cadin_sp')
        ->and((new PrefSpCadinFonte)->pronta())->toBeTrue()
        ->and(app(ProviderResolver::class)->resolver('cadin_sp')->nome())->toBe('cadin_sp');

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new PrefSpCadinFonte)->pronta())->toBeFalse();
});

it('registry: a chave da fonte não muda com o caminho', function () {
    config()->set('consultas.pref_sp_cadin_provider', 'cadin_sp');

    expect(app(FonteRegistry::class)->get('pref_sp_cadin'))->toBeInstanceOf(PrefSpCadinFonte::class);
});
