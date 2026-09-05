<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * T11 — fallback InfoSimples PELO MOTOR (`ProcessarConsultaJob::dispatchSync`), com o flip
 * `consultas.improbidade_provider = cnj_improbidade` ligado e o portal do CNJ fora do ar.
 *
 * A T8 já prova o fallback no nível do provider; aqui a garantia é a do caminho completo:
 * o job normaliza o `data[0]` da revenda, persiste o bloco `improbidade` e carimba a procedência.
 *
 * Ver .superpowers/sdd/2026-09-03-cnj-improbidade-nativo/task-11-{brief,augment}.md
 */

/**
 * O PDF da Certidão (quando há) é gravado no VOLUME real (`storage/app/rpa/improbidade/…`) pelo
 * `CnjCertidaoEmissor`, fora do `Storage::fake`. No fallback ele nem chega a ser emitido, mas a
 * limpeza fica de pé por segurança.
 */
function limparVolumeImprobidadeFallback(): void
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

afterEach(fn () => limparVolumeImprobidadeFallback());

beforeEach(function () {
    limparVolumeImprobidadeFallback();
    Storage::fake('local');

    config([
        'consultas.improbidade_provider' => 'cnj_improbidade',
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 't',
        'consultas.providers.infosimples.base_url' => 'https://api.infosimples.com/api/v2/consultas',
        'consultas.providers.cnj_improbidade.base_url' => 'https://www.cnj.jus.br/improbidade_adm/',
        'consultas.providers.cnj_improbidade.timeout' => 40,
        'consultas.providers.cnj_improbidade.recaptcha_sitekey' => '6Lf3eX8UAAAAAALvetl_ejEffDUcPP1Ir8sw9lJi',
        'consultas.fontes.improbidade' => 1.00,
        'consultas.comprovantes.arquivar' => true,
        // Sem auto-retry: a fonte cai direto no desfecho, sem backoff nem sleep no teste.
        'consultas.retry.auto.max_tentativas' => 0,
        'services.twocaptcha.key' => 'k',
        'services.twocaptcha.base_url' => 'https://api.2captcha.com',
        'services.twocaptcha.intervalo_segundos' => 1,
        'services.twocaptcha.espera_maxima_segundos' => 5,
        'advocacia.fontes_publicas_liberadas' => ['improbidade'],
    ]);
});

function dispatchImprobidade(int $loteId, int $participanteId, int $userId): void
{
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 't',
        consultasIncluidas: ['improbidade'],
        alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta', 'Sanções'],
    );
}

it('fallback ON: CNJ fora do ar → o job persiste o resultado InfoSimples marcado como revenda', function () {
    config(['consultas.improbidade_fallback_infosimples' => true]);

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    // Callback matcher: URL glob briga com o querystring `rsargs[]` (lição da T8/T10).
    Http::fake(fn ($request) => match (true) {
        str_contains($request->url(), '/createTask') => Http::response(['taskId' => 't']),
        str_contains($request->url(), '/getTaskResult') => Http::response([
            'status' => 'ready',
            'solution' => ['gRecaptchaResponse' => 'TOK'],
        ]),
        str_contains($request->url(), 'api.infosimples.com') => Http::response([
            'code' => 200,
            'code_message' => 'OK',
            'header' => ['billable' => true, 'price' => 0.24],
            'errors' => null,
            'data' => [[
                'registros_lista' => [],
                'registros' => 0,
                'certidao_negativa' => true,
                'certidao_positiva' => false,
            ]],
        ]),
        // landing do CNJ derrubada → `CnjImprobidadeSessao::abrir()` lança, cai no fallback.
        str_contains($request->url(), 'consultar_requerido.php') => Http::response('', 503),
        default => Http::response('', 404),
    });

    try {
        dispatchImprobidade($loteId, $participanteId, $userId);
    } finally {
        limparVolumeImprobidadeFallback();
    }

    $dados = ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados;
    $bloco = $dados['improbidade'] ?? null;

    expect($bloco)->toBeArray()
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'] ?? null)->toBeTrue();

    // O marcador que a T10 propaga do `paraBlocoResultado()`: procedência da revenda.
    expect(($bloco['provider_efetivo'] ?? null) === 'infosimples' || ($bloco['certidao_oficial'] ?? null) === false)->toBeTrue();

    // A fonte respondeu (via revenda) — meta de sucesso, sem marca de erro de integração.
    expect($dados['_fontes_meta']['improbidade']['status'] ?? null)->toBe('sucesso')
        ->and($dados['_fontes_erro']['improbidade'] ?? null)->toBeNull();

    Http::assertSent(fn ($r) => str_contains($r->url(), 'infosimples.com/api/v2/consultas/cnj/improbidade'));
});

it('fallback OFF: CNJ fora do ar → sem veredito de improbidade, nada faturado, sem tocar a revenda', function () {
    config(['consultas.improbidade_fallback_infosimples' => false]);

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    Http::fake(fn ($request) => match (true) {
        str_contains($request->url(), '/createTask') => Http::response(['taskId' => 't']),
        str_contains($request->url(), '/getTaskResult') => Http::response([
            'status' => 'ready',
            'solution' => ['gRecaptchaResponse' => 'TOK'],
        ]),
        str_contains($request->url(), 'consultar_requerido.php') => Http::response('', 503),
        default => Http::response('', 404),
    });

    try {
        dispatchImprobidade($loteId, $participanteId, $userId);
    } finally {
        limparVolumeImprobidadeFallback();
    }

    $dados = ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados;

    // Nenhum veredito: bloco ausente, ou (se algum dia vier) nunca "Negativa"/"Positiva".
    if (array_key_exists('improbidade', $dados)) {
        expect($dados['improbidade']['status'] ?? null)->not->toBeIn(['Negativa', 'Positiva']);
    } else {
        expect($dados)->not->toHaveKey('improbidade');
    }

    // A falha de integração ficou registrada, e NADA foi faturado nesta fonte.
    expect($dados['_fontes_erro']['improbidade'] ?? null)->not->toBeNull()
        ->and($dados['_fontes_meta']['improbidade']['billable'] ?? null)->not->toBeTrue();

    // Saldo intocado e revenda jamais chamada.
    expect(SaldoTransacao::count())->toBe(0);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples.com'));
});

it('improbidade:smoke não persiste nem mexe em saldo, mesmo com o provider respondendo', function () {
    // Caminho nativo FELIZ, todo fingido: nada consta + certidão emitida.
    $sajaxIso = fn (string $nome) => mb_convert_encoding(
        (string) file_get_contents(base_path("tests/Fixtures/CnjImprobidade/{$nome}")),
        'ISO-8859-1',
        'UTF-8',
    );

    Http::fake(fn ($request) => match (true) {
        str_contains($request->url(), '/createTask') => Http::response(['taskId' => 't']),
        str_contains($request->url(), '/getTaskResult') => Http::response([
            'status' => 'ready',
            'solution' => ['gRecaptchaResponse' => 'TOK'],
        ]),
        str_contains($request->url(), 'rs=verificarCamposPesquisa') => Http::response($sajaxIso('verificar-ok.sajax.txt')),
        str_contains($request->url(), 'rs=pesquisarRequeridoGetTabela') => Http::response($sajaxIso('nada-consta-cnpj.sajax.txt')),
        str_contains($request->url(), 'certidao.php') => Http::response(
            "%PDF-1.4\nCertidão nº: 555/2026\n%%EOF",
            200,
            ['Content-Type' => 'application/x-download'],
        ),
        str_contains($request->url(), 'consultar_requerido.php') => Http::response('<form id="frmConsulta"></form>'),
        default => Http::response('', 404),
    });

    try {
        $this->artisan('improbidade:smoke', ['documento' => '19131243000197'])
            ->assertExitCode(0);
    } finally {
        limparVolumeImprobidadeFallback();
    }

    expect(ConsultaResultado::count())->toBe(0)
        ->and(SaldoTransacao::count())->toBe(0);
});
