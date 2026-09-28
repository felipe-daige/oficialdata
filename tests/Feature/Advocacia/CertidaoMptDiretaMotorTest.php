<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Captcha\RecaptchaV2Cascata;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * A `certidao_mpt` vendida sai pelo site da PRT QUANDO a direta está liberada — provado pelo MOTOR
 * (`ProcessarConsultaJob`), não só pelo provider (lote 339, playbook §6.1). A PRT é fingida na rede
 * e o captcha no container; o HTML é o real da PRT2.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('services.twocaptcha.key', 'k');
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_mpt']);

    app()->instance(RecaptchaV2Cascata::class, new class extends RecaptchaV2Cascata
    {
        public function __construct() {}

        public function resolver(string $siteKey, string $pageUrl, ?array $solvers = null, ?int $tetoSegundos = null): ?string
        {
            return 'tok-captcha';
        }
    });
});

function rodarCertidaoMpt(): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['certidao_mpt'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107', 'uf' => 'SP'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    return (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados;
}

it('liberada: o job troca para o site da PRT, grava Negativa e arquiva o PDF', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_mpt_direta']);
    Http::fake([
        'www.prt2.mpt.mp.br/*?task=*' => Http::response((string) file_get_contents(base_path('tests/Fixtures/Mpt/negativa_pj.html'))),
        'www.prt2.mpt.mp.br/*' => Http::response('<input type="hidden" id="tokenProcedimento" name="d65edcec2c5bde60c19d784a703b37af" value="1"/>'),
        'api.infosimples.com/*' => Http::response(['code' => 500], 500),
    ]);

    $bloco = rodarCertidaoMpt()['certidao_mpt_direta'] ?? [];

    expect($bloco['status'] ?? null)->toBe('Negativa')
        ->and($bloco['certidao_codigo'] ?? null)->toBe('3327062916abaa16312389')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')
        ->and($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'infosimples'));
});

it('fora da liberação: a revenda roda e a PRT não é tocada', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    Http::fake([
        'www.prt2.mpt.mp.br/*' => Http::response('nao', 500),
        'api.infosimples.com/*' => Http::response([
            'code' => 200, 'code_message' => 'ok',
            'header' => ['billable' => true, 'price' => '0.24'],
            'errors' => null,
            'data' => [['nada_consta' => true, 'codigo' => '1', 'procedimentos' => []]],
        ], 200),
    ]);

    $dados = rodarCertidaoMpt();

    expect($dados)->toHaveKey('certidao_mpt')->and($dados)->not->toHaveKey('certidao_mpt_direta');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'mpt.mp.br'));
});
