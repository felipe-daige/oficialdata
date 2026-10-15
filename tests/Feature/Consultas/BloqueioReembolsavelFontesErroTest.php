<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 🔴 Bloqueio reembolsável sai de `_fontes_erro` como `fatal`, não com o status cru da origem.
 *
 * O job reclassifica o `620` reembolsável para `fatal` (estorna e explica), mas gravava em
 * `_fontes_erro` o `erro_participante` que a origem devolveu. O `RetryConsultaService` trata
 * `erro_participante` como reconsultável: a tela ofereceu "Reconsultar" no lote 751 (2026-09-24),
 * cobrou R$ 0,50 por uma resposta que não muda — CPF que não é empregador — e o
 * `FecharRetryService` não estornou, porque lê `erro_participante` como entregue.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('advocacia.fontes_pf_liberadas', ['crf_fgts']);
});

it('CRF FGTS de CPF sem empregador fica fatal em _fontes_erro e não aparece para reconsulta', function () {
    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 620,
        'code_message' => 'O site ou aplicativo de origem emitiu um erro que provavelmente não mudará em breve para esta consulta.',
        'header' => ['billable' => true, 'price' => '0.21'],
        'errors' => ['Não foi possível verificar a regularidade junto à CAIXA. Solicitamos tentar mais tarde.'],
        'data' => [],
    ], 200)]);

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['crf_fgts'],
        alvo: ['cpf' => '45576901819', 'documento' => '45576901819', 'tipo_pessoa' => 'PF'],
        etapas: ['Preparando consulta'],
        precosVenda: ['crf_fgts' => 1.0],
    );

    $dados = ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados;

    expect($dados['crf_fgts']['status'] ?? null)->toBe('INDISPONIVEL')
        ->and($dados['_fontes_erro']['crf_fgts']['status'] ?? null)->toBe('fatal')
        // A origem RESPONDEU — o `fatal` existe só para estornar. Sem a marca, a trilha do admin
        // pintava "falha permanente" numa consulta que funcionou (lote #951, 2026-10-15).
        ->and($dados['_fontes_erro']['crf_fgts']['origem_respondeu'] ?? null)->toBeTrue();

    $retry = app(\App\Services\Consultas\RetryConsultaService::class)->pendentesRetry(\App\Models\ConsultaLote::findOrFail($loteId));
    $elegiveis = collect($retry['elegiveis'])->pluck('fonte')->all();

    expect($elegiveis)->not->toContain('crf_fgts');
});
