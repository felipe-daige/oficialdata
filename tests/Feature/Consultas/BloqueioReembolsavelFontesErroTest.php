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
        ->and($dados['_fontes_erro']['crf_fgts']['origem_respondeu'] ?? null)->toBeTrue()
        // A mensagem é DA FONTE: a coluna `error_message` é uma só para o alvo inteiro, e a
        // trilha repetia a do CRF na linha da CND Federal (lote #949).
        ->and($dados['_fontes_erro']['crf_fgts']['mensagem'] ?? '')->toContain('inscrição de empregador');

    $retry = app(\App\Services\Consultas\RetryConsultaService::class)->pendentesRetry(\App\Models\ConsultaLote::findOrFail($loteId));
    $elegiveis = collect($retry['elegiveis'])->pluck('fonte')->all();

    expect($elegiveis)->not->toContain('crf_fgts');
});

it('fatal em que o PROVIDER diz que a origem respondeu também é sem emissão, com a mensagem da fonte', function () {
    // CNDT pelo robô: o TST atendeu e recusou o documento do alvo. Nada a emitir, estornado —
    // a mesma história do CRF sem empregador, vinda de outro caminho (`origemRespondeu`).
    config()->set('consultas.cndt_provider', 'rpa_cndt');
    config()->set('rpa.cndt.permitir_emissao', true);
    config()->set('rpa.cndt.ocr_provider', 'capsolver');
    config()->set('services.capsolver.base_url', 'https://capsolver.test');
    config()->set('services.capsolver.key', 'chave-ocr');
    config()->set('services.capsolver.intervalo_segundos', 1);
    config()->set('services.capsolver.espera_maxima_segundos', 5);
    (new \App\Services\Rpa\CndtDisponibilidade)->fechar();
    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response(['token' => 'tok', 'imagem' => 'AQID']),
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => 'abcd']]),
        'cndt-certidao.tst.jus.br/api/certidao' => Http::response(['erro' => 'O CNPJ / CPF informado é inválido.'], 422),
    ]);

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '11111111111111', 'documento' => '11111111111111', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
    );

    $erro = ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados['_fontes_erro']['cndt'] ?? [];

    expect($erro['status'] ?? null)->toBe('fatal')
        ->and($erro['origem_respondeu'] ?? null)->toBeTrue()
        ->and($erro['mensagem'] ?? null)->not->toBeEmpty();
});
