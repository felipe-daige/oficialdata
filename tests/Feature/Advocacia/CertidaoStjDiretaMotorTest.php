<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * A `certidao_stj` vendida sai pelo formulário do STJ QUANDO a direta está liberada — provado pelo
 * MOTOR (`ProcessarConsultaJob`), não só pelo provider: é entre o catálogo e o job que uma fonte
 * nova some e cobra sem rodar (lote 339, playbook §6.1).
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.providers.stj_certidoes.pausa_ms', 0);
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_stj']);
});

function rodarCertidaoStj(): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['certidao_stj'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    return (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados;
}

it('liberada: o job troca para o formulário do STJ, grava Negativa e arquiva o PDF', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_stj_direta']);
    Http::fake([
        'processo.stj.jus.br/*' => Http::sequence()
            ->push('<html>form</html>')
            ->push((string) file_get_contents(base_path('tests/Fixtures/Stj/negativa_pj.pdf')), 200, ['Content-Type' => 'application/pdf']),
        'api.infosimples.com/*' => Http::response(['code' => 500], 500),
    ]);

    $dados = rodarCertidaoStj();
    $bloco = $dados['certidao_stj_direta'] ?? [];

    expect($bloco['status'] ?? null)->toBe('Negativa')
        ->and($bloco['certidao_codigo'] ?? null)->toBe('5206629')
        ->and($bloco['data_validade'] ?? null)->toBe('27/12/2026')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')
        ->and($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'infosimples'));
});

it('fora da liberação: a revenda roda e o STJ direto não é tocado', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    Http::fake([
        'processo.stj.jus.br/*' => Http::response('nao', 500),
        'api.infosimples.com/*' => Http::response([
            'code' => 200, 'code_message' => 'ok',
            'header' => ['billable' => true, 'price' => '0.20'],
            'errors' => null,
            'data' => [['tipo' => 'Negativa', 'certidao_codigo' => '1', 'mensagem' => 'NÃO CONSTAM']],
        ], 200),
    ]);

    $dados = rodarCertidaoStj();

    expect($dados['certidao_stj']['status'] ?? null)->toBe('Negativa')
        ->and($dados)->not->toHaveKey('certidao_stj_direta');

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'stj.jus.br'));
});
