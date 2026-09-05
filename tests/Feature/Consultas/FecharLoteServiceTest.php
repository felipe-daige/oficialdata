<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Cache;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('fecha o lote como concluido e grava resumo', function () {
    [$loteId] = montarLoteParticipante();

    app(FecharLoteService::class)->fechar($loteId, resumo: ['ok' => 1]);

    $lote = ConsultaLote::find($loteId);
    expect($lote->status)->toBe('concluido');
    expect($lote->resultado_resumo['ok'])->toBe(1);
    expect($lote->processado_em)->not->toBeNull();
});

it('estorna a soma do estorno por alvo (cache) das fontes que falharam', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    // precisa existir uma linha consulta_resultados p/ o alvo ser somado
    app(PersistenciaCnpj::class)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte('cnd_federal', [], 'fatal', 4, 'erro'));
    Cache::put("consulta_estorno:{$loteId}:participante:{$participanteId}", 4, 600);

    $user = User::find($userId);
    $saldoAntes = app(SaldoService::class)->getBalance($user);

    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    expect(app(SaldoService::class)->getBalance($user->refresh()))->toBe($saldoAntes + 4);
});

it('não estorna quando não houve falha estornável', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    app(PersistenciaCnpj::class)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte('cadastro', ['razao_social' => 'X'], 'sucesso', 0));

    $user = User::find($userId);
    $saldoAntes = app(SaldoService::class)->getBalance($user);

    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    expect(app(SaldoService::class)->getBalance($user->refresh()))->toBe($saldoAntes);
});

/**
 * 🔴 O lote que COBRA e não entrega NADA — o defeito do lote #423 (2026-08-27).
 *
 * Três fontes novas foram registradas no `AppServiceProvider` depois do último restart dos workers.
 * O worker é processo longo e carrega o registry na memória ao subir: `fontesDe(['titular_telefone'])`
 * devolveu vazio, o job não rodou fonte nenhuma, o batch fechou em 0 segundo e o cliente pagou
 * R$ 1,00 por uma tela em branco. Nada estornou, porque o estorno preciso soma o que os JOBS
 * registraram no cache — e não houve job de fonte para registrar coisa alguma.
 *
 * A causa imediata foi um deploy sem `queue:restart`. A classe do defeito é maior: qualquer lote
 * cujo job morra antes da primeira fonte termina assim. A rede de segurança pergunta o que importa
 * para quem pagou — saiu alguma coisa? — e devolve tudo quando a resposta é não.
 */
it('devolve o lote inteiro quando nenhuma fonte chegou a entregar', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ConsultaLote::whereKey($loteId)->update(['creditos_cobrados' => 1.00]);
    // A linha do alvo existe — o job chegou a gravar o `_alvo_contexto` — mas nenhuma fonte
    // entregou: `consultado_em` continua nulo. É exatamente o estado do resultado #1313.
    app(PersistenciaCnpj::class)->gravarContextoAlvo($loteId, 'participante', $participanteId, [
        'documento' => '19131243000197',
        'tipo_pessoa' => 'PJ',
    ]);

    $user = User::find($userId);
    $saldoAntes = app(SaldoService::class)->getBalance($user);

    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    expect(app(SaldoService::class)->getBalance($user->refresh()))->toBe($saldoAntes + 1.00);
});

// ⚠️ Reexecutar o fechamento não pode devolver duas vezes. `fechar()` roda de novo em batch
// reprocessado e em comando manual de reconciliação — sem a trava, cada passada viraria um crédito.
it('não devolve o lote em dobro se o fechamento rodar de novo', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ConsultaLote::whereKey($loteId)->update(['creditos_cobrados' => 1.00]);
    app(PersistenciaCnpj::class)->gravarContextoAlvo($loteId, 'participante', $participanteId, [
        'documento' => '19131243000197',
        'tipo_pessoa' => 'PJ',
    ]);

    $user = User::find($userId);
    $saldoAntes = app(SaldoService::class)->getBalance($user);

    app(FecharLoteService::class)->fechar($loteId, resumo: []);
    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    expect(app(SaldoService::class)->getBalance($user->refresh()))->toBe($saldoAntes + 1.00);
});

// Entregou? Então não há o que devolver, mesmo que o resultado seja "nada consta" — busca feita e
// respondida é serviço prestado.
it('não devolve nada quando alguma fonte entregou', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ConsultaLote::whereKey($loteId)->update(['creditos_cobrados' => 1.00]);
    app(PersistenciaCnpj::class)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte('cadastro', ['razao_social' => 'X'], 'sucesso', 0));

    $user = User::find($userId);
    $saldoAntes = app(SaldoService::class)->getBalance($user);

    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    expect(app(SaldoService::class)->getBalance($user->refresh()))->toBe($saldoAntes);
});

// 🔴 O estorno por fonte já cobriu o lote inteiro: somar o total por cima devolveria em dobro.
it('não soma o estorno total quando o estorno por fonte já cobriu tudo', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ConsultaLote::whereKey($loteId)->update(['creditos_cobrados' => 1.00]);
    app(PersistenciaCnpj::class)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte('cnd_federal', [], 'fatal', 4, 'erro'));
    Cache::put("consulta_estorno:{$loteId}:participante:{$participanteId}", 1.00, 600);

    $user = User::find($userId);
    $saldoAntes = app(SaldoService::class)->getBalance($user);

    app(FecharLoteService::class)->fechar($loteId, resumo: []);

    expect(app(SaldoService::class)->getBalance($user->refresh()))->toBe($saldoAntes + 1.00);
});
