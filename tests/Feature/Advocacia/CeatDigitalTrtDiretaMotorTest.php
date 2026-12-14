<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Captcha\TwoCaptcha;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * A `ceat_trt_digital` vendida sai pelo app de certidões do PJe QUANDO a direta está liberada —
 * provado pelo MOTOR (`ProcessarConsultaJob`), não só pelo provider (playbook §6.1). O alvo é do
 * MT (TRT23), onde a revenda NEM publica o acervo eletrônico: a direta é cobertura nova.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Sem isto a rota esquecida no fake vai ao TRT de verdade: o teste passava em São Paulo e falhava no CI.
    Http::preventStrayRequests();
    Storage::fake('local');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('services.twocaptcha.key', 'k');
    config()->set('consultas.providers.pje_certidoes.trts', [15, 23]);

    app()->instance(TwoCaptcha::class, new class extends TwoCaptcha
    {
        public function __construct() {}

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            return 'abc123';
        }
    });
});

function rodarCeatDigital(): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['ceat_trt_digital'],
        alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'uf' => 'MT', 'razao_social' => 'PART'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    return (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados;
}

it('liberada: o job troca para o TRT23, grava Negativa e arquiva o PDF', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['ceat_trt_digital', 'ceat_trt_digital_direta']);
    // Negativa REAL do TRT15, com o documento trocado pela raiz do alvo e a região pela 23ª.
    $html = str_replace(
        ['529.982.247-25', 'Trabalho da 15ª Região'],
        ['19.131.243', 'Trabalho da 23ª Região'],
        (string) file_get_contents(base_path('tests/Fixtures/PjeCertidoes/negativa_pf.html')),
    );
    $base = 'pje.trt23.jus.br/pje-certidoes-api/api';
    Http::fake([
        "{$base}/propriedades" => Http::response(['tipoDeCaptcha' => 'INTERNO']),
        "{$base}/captcha/solucao" => Http::response('', 200, ['PJe-Captcha-Token-Acesso' => 'tok-acesso']),
        "{$base}/captcha" => Http::response(['token' => 'tok-desafio', 'imagem' => base64_encode('jpeg')]),
        "{$base}/certidoes/trabalhistas/emissao" => Http::response(['codigo' => 81367725861], 201),
        "{$base}/certidoes/trabalhistas/*" => Http::response(['conteudoHTML' => $html]),
        'api.infosimples.com/*' => Http::response(['code' => 500], 500),
    ]);

    $bloco = rodarCeatDigital()['ceat_trt_digital_direta'] ?? [];

    expect($bloco['status'] ?? null)->toBe('Negativa')
        ->and($bloco['trt'] ?? null)->toBe(23)
        ->and($bloco['certidao_codigo'] ?? null)->toBe('81367725861')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')
        ->and($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'infosimples'));
});

it('fora da liberação: a revenda segue (no MT, indisponível sem cobrar) e o PJe não é tocado', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['ceat_trt_digital']);
    Http::fake();

    $dados = rodarCeatDigital();

    expect($dados)->toHaveKey('ceat_trt_digital')
        ->and($dados)->not->toHaveKey('ceat_trt_digital_direta')
        ->and($dados['ceat_trt_digital']['status'] ?? null)->toBe('INDISPONIVEL');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'pje-certidoes'));
});
