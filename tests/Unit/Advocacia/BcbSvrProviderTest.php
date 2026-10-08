<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Fontes\Advocacia\BcbValoresReceberFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\BcbSvrProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Caminho próprio da `bcb_valores_receber`: a consulta PÚBLICA do SVR. Os corpos imitam o que a
 * origem respondeu em 2026-09-30 (docs/provedores/banco-central/bcb-valores-receber.md): `{imagemBase64, hash}`
 * no captcha, `{"temValorAReceber": true|false}` na consulta e `412` no captcha errado.
 */
function ocrBcb(?string ...$respostas): TwoCaptcha
{
    $ocr = Mockery::mock(TwoCaptcha::class);
    $ocr->shouldReceive('resolverImagem')->andReturn(...$respostas);

    return $ocr;
}

/** @param  list<\Illuminate\Http\Client\Response|\GuzzleHttp\Promise\PromiseInterface>  $consultas */
function fakeSvr(array $consultas): void
{
    $fila = Http::sequence($consultas);

    Http::fake([
        '*/captcha' => Http::response(['imagemBase64' => 'iVBORw0KGgo=', 'hash' => '522CB6F248B16EFBDD982C085F34376A'], 200),
        '*/valoresAReceber/*' => $fila,
    ]);
}

beforeEach(function () {
    config()->set('consultas.providers.bcb_svr.base_url', 'https://bcb.test/publico/rest');
    config()->set('consultas.providers.bcb_svr.tentativas_captcha', 3);
    config()->set('consultas.providers.bcb_svr.custo_captcha', 0.01);
    config()->set('advocacia.fontes_publicas_liberadas', ['bcb_valores_receber']);
});

it('provider: com valores vira sucesso, com o custo do OCR como price', function () {
    fakeSvr([Http::response(['temValorAReceber' => true], 200)]);

    $resp = (new BcbSvrProvider(ocrBcb('rv9zt')))->consultar('bcb/valores-receber', [
        'cnpj' => '33000167000101', 'data_abertura_empresa' => '1966-09-28',
    ]);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->raw['data'][0]['possui_valores_receber'])->toBeTrue()
        ->and($resp->price)->toBe(0.01)
        ->and($resp->billable)->toBeFalse()
        ->and($resp->origemRespondeu)->toBeTrue();

    Http::assertSent(fn (Request $r) => $r->url() === 'https://bcb.test/publico/rest/valoresAReceber/33000167000101/1966-09-28/522CB6F248B16EFBDD982C085F34376A/rv9zt');
});

it('provider: sem valores é nada consta, e a mensagem não afirma mais do que a origem diz', function () {
    fakeSvr([Http::response(['temValorAReceber' => false], 200)]);

    $resp = (new BcbSvrProvider(ocrBcb('hmdnj')))->consultar('x', ['cpf' => '111.444.777-35', 'data_nascimento' => '1990-01-01']);

    expect($resp->status)->toBe('nao_encontrado')
        ->and($resp->raw['code'])->toBe(612)
        // Data errada também responde `false` na origem: a frase tem de caber nos dois casos.
        ->and($resp->mensagem)->toContain('documento e a data informados');

    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/valoresAReceber/11144477735/1990-01-01/'));
});

it('provider: 412 é captcha errado — pede outro desafio e soma o custo de cada OCR', function () {
    fakeSvr([Http::response('', 412), Http::response('', 412), Http::response(['temValorAReceber' => true], 200)]);

    $resp = (new BcbSvrProvider(ocrBcb('aaaaa', 'bbbbb', 'ccccc')))->consultar('x', ['cnpj' => '33000167000101', 'data_abertura_empresa' => '1966-09-28']);

    expect($resp->status)->toBe('sucesso')->and($resp->price)->toBe(0.03);
});

it('provider: captcha não resolvido nas tentativas é retry, sem cobrar o cliente e com o gasto declarado', function () {
    fakeSvr([Http::response('', 412), Http::response('', 412), Http::response('', 412)]);

    $resp = (new BcbSvrProvider(ocrBcb('aaaaa', null, 'ccccc')))->consultar('x', ['cnpj' => '33000167000101', 'data_abertura_empresa' => '1966-09-28']);

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->price)->toBe(0.03);
});

it('provider: resposta fora do formato é retry, nunca veredito', function () {
    fakeSvr([Http::response(['erro' => 'x'], 500)]);

    expect((new BcbSvrProvider(ocrBcb('aaaaa')))->consultar('x', ['cnpj' => '33000167000101', 'data_abertura_empresa' => '1966-09-28'])->status)
        ->toBe('retry');
});

it('provider: sem documento ou data é fatal sem cobrar e sem sair para a rede', function () {
    Http::fake();
    $p = new BcbSvrProvider(ocrBcb('x'));

    expect($p->consultar('x', ['cnpj' => '33000167000101'])->status)->toBe('fatal')
        ->and($p->consultar('x', ['cnpj' => '123', 'data_abertura_empresa' => '1966-09-28'])->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('contrato: o positivo passa pelo normalizar() da fonte, com os params que a fonte monta', function () {
    $fonte = new BcbValoresReceberFonte;

    fakeSvr([Http::response(['temValorAReceber' => true], 200)]);
    $resp = (new BcbSvrProvider(ocrBcb('x')))->consultar($fonte->slug(), $fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '33000167000101', 'data_inicio_atividade' => '1966-09-28']));
    $positivo = $fonte->normalizar($resp->raw, $resp->status)['bcb_valores_receber'];

    expect($positivo['status'])->toBe('Positiva')
        ->and($positivo['possui_valores_receber'])->toBeTrue()
        ->and($positivo)->not->toHaveKey('comprovante');
});

it('contrato: o negativo vira Negativa sem recibo da origem', function () {
    $fonte = new BcbValoresReceberFonte;

    fakeSvr([Http::response(['temValorAReceber' => false], 200)]);
    $resp = (new BcbSvrProvider(ocrBcb('x')))->consultar($fonte->slug(), ['cnpj' => '11222333000181', 'data_abertura_empresa' => '2000-01-01']);
    $negativo = $fonte->normalizar($resp->raw, $resp->status)['bcb_valores_receber'];

    expect($negativo['status'])->toBe('Negativa')
        ->and($negativo['possui_valores_receber'])->toBeFalse()
        ->and($negativo['mensagem'])->toContain('data informados')
        // Sem recibo da origem nos dois lados: o job gera o comprovante nosso.
        ->and($negativo)->not->toHaveKey('comprovante');
});

it('troca por env: gate exige a chave do 2Captcha, não o token da revenda', function () {
    config()->set('consultas.infosimples_ativo', false);
    config()->set('consultas.bcb_valores_receber_provider', 'bcb_svr');

    config()->set('services.twocaptcha.key', '');
    expect((new BcbValoresReceberFonte)->pronta())->toBeFalse();

    config()->set('services.twocaptcha.key', 'chave');
    expect((new BcbValoresReceberFonte)->provider())->toBe('bcb_svr')
        ->and((new BcbValoresReceberFonte)->pronta())->toBeTrue()
        ->and(app(ProviderResolver::class)->resolver('bcb_svr')->nome())->toBe('bcb_svr');

    config()->set('consultas.bcb_valores_receber_provider', 'infosimples');
    expect((new BcbValoresReceberFonte)->pronta())->toBeFalse();
});
