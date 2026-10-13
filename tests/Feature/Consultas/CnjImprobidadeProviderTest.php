<?php

use App\Services\Consultas\Providers\CnjImprobidadeProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * `CnjImprobidadeProvider` — orquestra o caminho NATIVO do CNJ improbidade (sessão sajax + reCAPTCHA
 * v2 + parser + certidão oficial) e envolve a revenda InfoSimples como fallback.
 *
 * 🔴 O que se prende aqui:
 *  1. Nada consta pelo motor → `sucesso` com `data[0]` InfoSimples-compatível, `certidao_negativa`,
 *     `certidao_codigo` do PDF oficial, `_provider_efetivo=cnj`, `_certidao_oficial=true`, PDF arquivado.
 *  2. reCAPTCHA não resolvido → `retry`, `billable=false`, NADA cobrado (com fallback desligado).
 *  3. Documento inválido (len != 11 e != 14) → `fatal` billable:false — defeito NOSSO, nunca `erro_participante`.
 *  4. Caminho nativo falha + fallback ligado → delega ao `InfoSimplesProvider` e carimba
 *     `_provider_efetivo=infosimples` / `_certidao_oficial=false` no `data[0]`.
 *  5. Falha só na EMISSÃO da certidão (veredito entregue) = SUCESSO degradado, sem estorno.
 *
 * O exercício PELO MOTOR (`ProcessarConsultaJob::dispatchSync`) depende do roteamento
 * `ImprobidadeFonte::provider()='cnj_improbidade'` + `ProviderResolver` → Tasks 9/10, ainda não no
 * código. Aqui o provider é chamado direto; o `data[0]` que ele devolve é exatamente o que a
 * `ImprobidadeFonte` (T10) vai reidratar via `ImprobidadeResultadoV1::deProvider`.
 */
/**
 * O PDF da Certidão é gravado no VOLUME real (`storage/app/rpa/improbidade/…`) pelo
 * `CnjCertidaoEmissor` — é de lá que o `ProcessarConsultaJob` o adota. `Storage::fake` não cobre
 * essa escrita; a limpeza é manual.
 */
function limparVolumeImprobidadeProvider(): void
{
    $dir = storage_path('app/rpa/improbidade');

    if (is_file($dir)) {
        @unlink($dir);

        return;
    }

    if (is_dir($dir)) {
        foreach (glob($dir.'/*') ?: [] as $arquivo) {
            @unlink($arquivo);
        }
        @rmdir($dir);
    }
}

afterEach(fn () => limparVolumeImprobidadeProvider());

beforeEach(function () {
    limparVolumeImprobidadeProvider();
    Storage::fake('local');

    config([
        'consultas.improbidade_provider' => 'cnj_improbidade',
        'consultas.improbidade_fallback_infosimples' => true,
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 't',
        'consultas.providers.infosimples.base_url' => 'https://api.infosimples.com/api/v2/consultas',
        'consultas.providers.cnj_improbidade.base_url' => 'https://www.cnj.jus.br/improbidade_adm/',
        'consultas.providers.cnj_improbidade.timeout' => 40,
        'consultas.providers.cnj_improbidade.recaptcha_sitekey' => '6Lf3eX8UAAAAAALvetl_ejEffDUcPP1Ir8sw9lJi',
        'consultas.fontes.improbidade' => 1.00,
        'services.twocaptcha.key' => 'k',
        'services.twocaptcha.base_url' => 'https://api.2captcha.com',
        'services.twocaptcha.intervalo_segundos' => 1,
        'services.twocaptcha.espera_maxima_segundos' => 5,
    ]);
});

/** Fixture sajax cru, reservido como a origem manda: ISO-8859-1 (o provider desconverte). */
function sajaxIso(string $nome): string
{
    $utf8 = file_get_contents(base_path("tests/Fixtures/CnjImprobidade/{$nome}"));

    return mb_convert_encoding($utf8, 'ISO-8859-1', 'UTF-8');
}

/**
 * Fake do caminho nativo FELIZ: landing → 2Captcha pronto → `verificarCamposPesquisa=ok` →
 * a tabela de `pesquisarRequeridoGetTabela` (`$tabela`) → `certidao.php` devolvendo `$pdf`.
 */
function fakeCnjNativo(string $tabela = 'nada-consta-cnpj.sajax.txt', string $pdf = "%PDF-1.4\nSua autenticidade pode ser por meio do número de controle 6A99.E6FF.27E0.B039 no seguinte\n%%EOF"): void
{
    Http::fake(function ($request) use ($tabela, $pdf) {
        $url = $request->url();

        return match (true) {
            str_contains($url, '/createTask') => Http::response(['taskId' => 't']),
            str_contains($url, '/getTaskResult') => Http::response([
                'status' => 'ready',
                'solution' => ['gRecaptchaResponse' => 'TOK'],
            ]),
            str_contains($url, 'rs=verificarCamposPesquisa') => Http::response(sajaxIso('verificar-ok.sajax.txt')),
            str_contains($url, 'rs=pesquisarRequeridoGetTabela') => Http::response(sajaxIso($tabela)),
            str_contains($url, 'certidao.php') => Http::response($pdf, 200, ['Content-Type' => 'application/x-download']),
            str_contains($url, 'consultar_requerido.php') => Http::response('<form id="frmConsulta"></form>'),
            default => Http::response('', 404),
        };
    });
}

it('nome() é a chave do ramo nativo', function () {
    expect((new CnjImprobidadeProvider)->nome())->toBe('cnj_improbidade');
});

it('nada consta pelo motor → sucesso, certidão oficial emitida e arquivada, sem tocar o fallback', function () {
    fakeCnjNativo('nada-consta-cnpj.sajax.txt');

    $resp = app(CnjImprobidadeProvider::class)->consultar('cnj/improbidade', ['documento' => '19131243000197']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->billable)->toBeTrue()
        ->and($resp->foiFaturada())->toBeTrue()
        // Custo NOSSO (1 reCAPTCHA), nunca o preço de venda de `consultas.fontes.improbidade`.
        ->and($resp->price)->toBe(0.015);

    $d = $resp->raw['data'][0];

    expect($d['certidao_negativa'])->toBeTrue()
        ->and($d['certidao_positiva'])->toBeFalse()
        ->and($d['registros'])->toBe(0)
        ->and($d['certidao_codigo'])->toBe('6A99.E6FF.27E0.B039')
        ->and($d['_provider_efetivo'])->toBe('cnj')
        ->and($d['_certidao_oficial'])->toBeTrue()
        ->and($d['arquivo_rpa'])->toStartWith('rpa/improbidade/');

    // Gravado no VOLUME real (não no disco `local`), de onde `adotarArquivoDoRpa` o lê.
    expect(file_exists(storage_path('app/'.$d['arquivo_rpa'])))->toBeTrue();

    // Nunca chamou a InfoSimples — o caminho nativo bastou.
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples.com'));
});

it('emissão da certidão falha, mas o veredito foi entregue → sucesso degradado, sem estorno', function () {
    // `certidao.php` devolve HTML de erro (não-PDF): o emissor reporta `erro`, o provider segue.
    fakeCnjNativo('nada-consta-cnpj.sajax.txt', '<html>erro 500</html>');

    $resp = app(CnjImprobidadeProvider::class)->consultar('cnj/improbidade', ['documento' => '19131243000197']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->billable)->toBeTrue();

    $d = $resp->raw['data'][0];

    expect($d['certidao_negativa'])->toBeTrue()
        ->and($d['certidao_codigo'])->toBeNull()
        ->and($d['arquivo_rpa'])->toBeNull()
        ->and($d['_certidao_oficial'])->toBeFalse();
});

it('reCAPTCHA não resolvido → retry, billable false, nada cobrado (fallback desligado)', function () {
    config()->set('consultas.improbidade_fallback_infosimples', false);

    Http::fake(function ($request) {
        $url = $request->url();

        return match (true) {
            str_contains($url, '/createTask') => Http::response(['errorId' => 1, 'errorDescription' => 'ERROR_ZERO_BALANCE']),
            str_contains($url, 'consultar_requerido.php') => Http::response('<form id="frmConsulta"></form>'),
            default => Http::response('', 404),
        };
    });

    $resp = app(CnjImprobidadeProvider::class)->consultar('cnj/improbidade', ['documento' => '19131243000197']);

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->foiFaturada())->toBeFalse()
        ->and($resp->price)->toBe(0.0);

    // Sem token não se pesquisa nem se emite: o alvo nunca sai para o portal do CNJ.
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'rs=pesquisarRequeridoGetTabela'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'certidao.php'));
});

it('documento inválido → fatal billable:false, nunca erro_participante, sem chamada nenhuma', function () {
    Http::fake();

    $resp = app(CnjImprobidadeProvider::class)->consultar('cnj/improbidade', ['documento' => '123']);

    expect($resp->status)->toBe('fatal')
        ->and($resp->httpCode)->toBe(422)
        ->and($resp->billable)->toBeFalse()
        ->and($resp->foiFaturada())->toBeFalse()
        ->and($resp->price)->toBe(0.0);

    Http::assertNothingSent();
});

it('caminho nativo falha + fallback ligado → delega InfoSimples e carimba a procedência', function () {
    Http::fake(function ($request) {
        $url = $request->url();

        return match (true) {
            str_contains($url, '/createTask') => Http::response(['taskId' => 't']),
            str_contains($url, '/getTaskResult') => Http::response([
                'status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'TOK'],
            ]),
            // token recusado pela origem → objeto de erro, cai no fallback
            str_contains($url, 'rs=verificarCamposPesquisa') => Http::response(sajaxIso('verificar-erro.sajax.txt')),
            str_contains($url, 'infosimples.com') => Http::response([
                'code' => 200,
                'code_message' => 'OK',
                'header' => ['billable' => true, 'price' => '1.0'],
                'errors' => null,
                'data' => [['certidao_negativa' => true, 'certidao_positiva' => false, 'registros' => 0, 'registros_lista' => []]],
            ], 200),
            str_contains($url, 'consultar_requerido.php') => Http::response('<form id="frmConsulta"></form>'),
            default => Http::response('', 404),
        };
    });

    $resp = app(CnjImprobidadeProvider::class)->consultar('cnj/improbidade', ['documento' => '19131243000197']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->billable)->toBeTrue();

    $d = $resp->raw['data'][0];

    expect($d['certidao_negativa'])->toBeTrue()
        ->and($d['_provider_efetivo'])->toBe('infosimples')
        ->and($d['_certidao_oficial'])->toBeFalse();

    // Foi mesmo à InfoSimples, no slug recebido.
    Http::assertSent(fn ($r) => str_contains($r->url(), 'infosimples.com/api/v2/consultas/cnj/improbidade'));
});

it('nativo falha + fallback DESLIGADO → retry sem cobrar, sem tocar a InfoSimples', function () {
    config()->set('consultas.improbidade_fallback_infosimples', false);

    Http::fake(function ($request) {
        $url = $request->url();

        return match (true) {
            str_contains($url, '/createTask') => Http::response(['taskId' => 't']),
            str_contains($url, '/getTaskResult') => Http::response([
                'status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'TOK'],
            ]),
            str_contains($url, 'rs=verificarCamposPesquisa') => Http::response(sajaxIso('verificar-erro.sajax.txt')),
            str_contains($url, 'consultar_requerido.php') => Http::response('<form id="frmConsulta"></form>'),
            default => Http::response('', 404),
        };
    });

    $resp = app(CnjImprobidadeProvider::class)->consultar('cnj/improbidade', ['documento' => '19131243000197']);

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->price)->toBe(0.0);

    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples.com'));
});

it('condenação encontrada → sucesso Positiva com a relação e a certidão P', function () {
    fakeCnjNativo('positivo-doc-SINTETICO.sajax.txt', "%PDF-1.4\nSua autenticidade pode ser por meio do número de controle 1234.ABCD.5678.EF90 no seguinte\n%%EOF");

    $resp = app(CnjImprobidadeProvider::class)->consultar('cnj/improbidade', ['documento' => '19131243000197']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->billable)->toBeTrue();

    $d = $resp->raw['data'][0];

    expect($d['certidao_positiva'])->toBeTrue()
        ->and($d['certidao_negativa'])->toBeFalse()
        ->and($d['registros'])->toBeGreaterThan(0)
        ->and($d['registros_lista'])->not->toBeEmpty()
        ->and($d['certidao_codigo'])->toBe('1234.ABCD.5678.EF90');

    // Pediu a certidão POSITIVA.
    Http::assertSent(fn ($r) => str_contains($r->url(), 'certidao.php') && str_contains($r->url(), 'tipoCertidao=P'));
});
