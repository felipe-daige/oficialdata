<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * A `certidao_mpf` vendida sai pelo robô do MPF QUANDO a direta está liberada — provado pelo MOTOR
 * (`ProcessarConsultaJob`), não só pelo provider: é entre o catálogo e o job que uma fonte nova
 * some e cobra sem rodar (lote 339, playbook §6.1). O robô é fingido na rede (`Http::fake`) e o
 * PDF que ele "gravou" está no volume, como em produção.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('rpa.token', 'test-token');
    config()->set('rpa.mpf.base_url', 'http://rpa-cjf:3000');
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_mpf']);

    $this->pdfMpf = 'rpa/mpf/mpf-teste-'.uniqid().'.pdf';
    @mkdir(dirname(storage_path('app/'.$this->pdfMpf)), 0775, true);
    file_put_contents(storage_path('app/'.$this->pdfMpf), "%PDF-1.4\n% certidao MPF de teste\n");
});

afterEach(function () {
    @unlink(storage_path('app/'.$this->pdfMpf));
});

function rodarCertidaoMpf(): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['certidao_mpf'],
        alvo: ['cnpj' => '33000167000101', 'documento' => '33000167000101'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    return (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados;
}

it('liberada: o job troca para o robô do MPF, grava Positiva com os procedimentos e adota o PDF', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_mpf_direta']);
    Http::fake([
        'rpa-cjf:3000/mpf/certidao' => Http::response([
            'estado' => 'SUCESSO',
            'selo' => 'fcfcba99c5e6b5ef7a664a9b3dbb6e5c',
            'arquivo' => $this->pdfMpf,
            'texto' => (string) file_get_contents(base_path('tests/Fixtures/Mpf/positiva_pj.txt')),
        ]),
        'api.infosimples.com/*' => Http::response(['code' => 500], 500),
    ]);

    $dados = rodarCertidaoMpf();
    $bloco = $dados['certidao_mpf_direta'] ?? [];

    expect($bloco['status'] ?? null)->toBe('Positiva')
        ->and($bloco['certidao_codigo'] ?? null)->toBe('FCFCBA99C5E6B5EF7A664A9B3DBB6E5C')
        ->and($bloco['data_validade'] ?? null)->toBe('28/10/2026')
        ->and($bloco['procedimentos'] ?? [])->toHaveCount(5)
        ->and($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'infosimples'));
});

it('fora da liberação: a revenda roda e o robô do MPF não é tocado', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    Http::fake([
        'rpa-cjf:3000/*' => Http::response(['estado' => 'FALHA'], 500),
        'api.infosimples.com/*' => Http::response([
            'code' => 200, 'code_message' => 'ok',
            'header' => ['billable' => true, 'price' => '0.26'],
            'errors' => null,
            'data' => [['tipo' => 'Negativa', 'mensagem' => 'NADA CONSTA']],
        ], 200),
    ]);

    $dados = rodarCertidaoMpf();

    expect($dados)->toHaveKey('certidao_mpf')
        ->and($dados)->not->toHaveKey('certidao_mpf_direta');

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'rpa-cjf'));
});
