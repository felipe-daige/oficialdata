<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Support\Facades\Cache;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Regressão do FURO SILENCIOSO: fonte comprada cuja origem cai ENTRE a compra e a execução.
 *
 * `FonteRegistry::fontesDe()` filtra as indisponíveis e devolve a lista já sem elas — o job nunca
 * via a chave, e o resultado saía sem bloco, sem `_fontes_erro` e sem `_fontes_meta`, idêntico a
 * uma fonte que jamais foi pedida. No lote 516 (2026-09-02) o breaker do `cnd_federal` abriu 11 min
 * depois da compra e dois clientes pagaram por uma fonte que sumiu sem rastro.
 *
 * A exclusão por COBERTURA continua sendo decisão da compra (`_fontes_excluidas`, gravada por
 * `ExecutarLoteAvulsoService`); esta aqui só dá para saber na hora de rodar.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
});

it('fonte pausada na execução vira INDISPONIVEL no resultado, em vez de sumir', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    // Kill-switch por env: mesmo efeito do breaker aberto, sem depender do histórico de saúde.
    config()->set('consultas.fontes_pausadas', ['cndt']);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['cndt' => 1.0],
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();

    // O bloco EXISTE — é isso que separa "a origem estava fora" de "nunca foi pedida".
    expect($r->resultado_dados)->toHaveKey('cndt');
    expect($r->resultado_dados['cndt']['status'])->toBe('INDISPONIVEL');
    expect($r->resultado_dados['cndt']['mensagem'])->toContain('fora do ar');

    // E o valor cobrado adiantado volta: lição do lote 297.
    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(1.0);
});

it('não estorna no lote de plano, que debita por fonte executada', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    config()->set('consultas.fontes_pausadas', ['cndt']);

    // Sem `precosVenda` = lote de plano: `valorEstornavel` devolve 0 e nada muda.
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();
    expect($r->resultado_dados['cndt']['status'])->toBe('INDISPONIVEL');
    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(0.0);
});

it('fontesForaDoArDe é o complemento exato de fontesDe', function () {
    $registry = app(FonteRegistry::class);

    config()->set('consultas.fontes_pausadas', []);
    expect($registry->fontesForaDoArDe(['cndt'], 'PJ'))->toBeEmpty();
    expect($registry->fontesDe(['cndt'], 'PJ'))->toHaveCount(1);

    config()->set('consultas.fontes_pausadas', ['cndt']);
    expect($registry->fontesDe(['cndt'], 'PJ'))->toBeEmpty();
    expect($registry->fontesForaDoArDe(['cndt'], 'PJ'))->toHaveCount(1);
});

it('fonte recusada por TIPO DE PESSOA não entra no fora do ar', function () {
    // Exclusão de cobertura é decisão da COMPRA e já tem trilha própria (`_fontes_excluidas`).
    // Carimbar "a origem estava fora do ar" nela seria mentir sobre a causa.
    $registry = app(FonteRegistry::class);
    config()->set('consultas.fontes_pausadas', ['cndt']);

    expect($registry->fontesForaDoArDe(['cndt'], 'PF'))->toBeEmpty();
    expect($registry->fontesForaDoArDe(['cndt'], 'PJ'))->toHaveCount(1);
});

it('bloco já entregue numa tentativa anterior não é sobrescrito por INDISPONIVEL', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    // Simula o worker que morreu DEPOIS de entregar a fonte: o bloco bom já está no banco.
    ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => 'sucesso',
        'resultado_dados' => ['cndt' => ['status' => 'Negativa', 'nada_consta' => true]],
    ]);

    config()->set('consultas.fontes_pausadas', ['cndt']);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['cndt' => 1.0],
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();
    // Resultado PAGO preservado — e nada a estornar, porque foi entregue.
    expect($r->resultado_dados['cndt']['status'])->toBe('Negativa');
    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(0.0);
});

/**
 * 🔴 O reteste de pendência NÃO pode receber o carimbo de INDISPONÍVEL.
 *
 * `ConsultaCnpjPendenciaHandler` monta o job com `somenteFontes = [chave]` e o
 * `ReprocessarPendenciasCommand` decide pelo que ficou persistido. Um bloco gravado ali faz ele
 * declarar "Resultado obtido no reteste automático", ENCERRAR a pendência como entregue e consumir
 * o valor retido — sem estorno e sem a certidão. Aconteceu de verdade com as pendências #6/#7/#8
 * em 2026-09-03 02:40–02:43, entre o deploy do fix e este guard.
 */
it('reteste escopado não grava INDISPONIVEL: a pendência é dona do valor e da escada', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    config()->set('consultas.fontes_pausadas', ['cndt']);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['cndt' => 1.0],
        somenteFontes: ['cndt'],
        retesteDePendencia: true,
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();

    // Nada persistido para a fonte: a pendência segue aguardando o próximo degrau.
    expect($r?->resultado_dados['cndt'] ?? null)->toBeNull();
    // E nada a estornar aqui — o valor está RETIDO na pendência, não perdido.
    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(0.0);
});

/**
 * 🔴 O BREAKER ERA UMA TRAVA, NÃO UM DISJUNTOR.
 *
 * Reabrir a fonte exige um sucesso; o sucesso exige uma chamada; e `fontesDe()` corta a fonte
 * `fora` antes do laço. Como a vitrine também não vende fonte `fora`, NADA no sistema voltava a
 * chamá-la — o ciclo de recuperação nunca fechava sozinho.
 *
 * Medido na `cnd_federal` em 2026-09-03: breaker aberto 01:01:34, último contato com a origem
 * 01:11:41, e das 01:11 às 04:45 as pendências #6–#9 subiram de tentativa 3 para 4 sem UMA chamada
 * (`provedor_custos` e `fonte_saude_eventos` vazios na janela). As 5 pendências da cliente
 * queimariam a escada inteira e estornariam em 05/09 sem nenhuma tentativa real.
 *
 * `PendenciaService::sondas()` já elegia uma pendência por fonte para ser a sonda — o que faltava
 * era o job deixá-la CHAMAR.
 */
it('a sonda atravessa o breaker e chama a origem de verdade', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    // Breaker aberto (não é pausa por env): é o estado que a sonda existe para desmentir.
    \App\Models\IntegracaoStatus::query()->updateOrCreate(
        ['chave' => 'cndt'],
        ['nome' => 'CNDT', 'grupo' => 'consultas', 'status' => \App\Models\IntegracaoStatus::STATUS_FORA],
    );
    \App\Services\Consultas\Saude\FonteSaudeService::esquecerMemo();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['cndt' => 1.0],
        somenteFontes: ['cndt'],
        sondarForaDoAr: true,
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();

    // `_fontes_meta` só nasce quando a fonte é REALMENTE chamada — é a prova de que a sonda passou.
    expect($r?->resultado_dados['_fontes_meta'] ?? [])->toHaveKey('cndt');
    // E NÃO o carimbo de indisponível: sondar é chamar, não desistir com trilha.
    expect($r->resultado_dados['cndt']['status'] ?? null)->not->toBe('INDISPONIVEL');
});

it('sem a flag, o reteste escopado continua sem chamar a origem fora do ar', function () {
    // A outra ponta do mesmo par: só a SONDA atravessa. As pendências irmãs seguem congeladas,
    // senão 50 pendências numa fonte morta viram 50 chamadas por ciclo.
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    \App\Models\IntegracaoStatus::query()->updateOrCreate(
        ['chave' => 'cndt'],
        ['nome' => 'CNDT', 'grupo' => 'consultas', 'status' => \App\Models\IntegracaoStatus::STATUS_FORA],
    );
    \App\Services\Consultas\Saude\FonteSaudeService::esquecerMemo();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['cndt' => 1.0],
        somenteFontes: ['cndt'],
        retesteDePendencia: true,
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();
    expect($r?->resultado_dados['_fontes_meta'] ?? [])->not->toHaveKey('cndt');
});

it('a sonda NÃO atravessa a pausa por env — kill-switch é decisão humana', function () {
    // `indisponivel()` soma pausa e breaker, mas as duas dizem coisas opostas: o breaker é uma
    // suspeita automática feita para ser desmentida por uma chamada; a pausa é alguém mandando não
    // chamar. Se a sonda furasse a pausa, o kill-switch deixaria de desligar.
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    config()->set('consultas.fontes_pausadas', ['cndt']);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['cndt' => 1.0],
        somenteFontes: ['cndt'],
        sondarForaDoAr: true,
        retesteDePendencia: true,
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();
    expect($r?->resultado_dados['_fontes_meta'] ?? [])->not->toHaveKey('cndt');
});

/**
 * 🔴 O GUARD DO RETESTE ESTAVA PEGANDO O LOTE AVULSO JUNTO.
 *
 * O teste acima trava o carimbo quando `somenteFontes` vem preenchido, porque numa pendência quem
 * manda é ela. Só que `somenteFontes` NÃO significa reteste: desde a matriz de aplicabilidade
 * (2026-08-17) todo lote à la carte o preenche com a LINHA daquele alvo. O efeito foi o mesmo furo
 * silencioso que este arquivo inteiro existe para fechar, de volta pela porta dos fundos — e desta
 * vez no fluxo em que o cliente já pagou tudo adiantado.
 *
 * Medido nos lotes #653 e #658 (2026-09-15): o breaker do `cadastro` abriu 04:00 do dia 14 e só
 * fechou 19:30 do dia 15. Os dois lotes rodaram no meio da janela e a fonte sumiu sem bloco, sem
 * `_fontes_meta` e sem estorno. Quem é dono do valor é a PENDÊNCIA, não o recorte — então o guard
 * passou a perguntar isso de forma explícita.
 */
it('lote avulso com recorte por alvo ainda carimba INDISPONIVEL e estorna', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    config()->set('consultas.fontes_pausadas', ['cndt']);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['cndt' => 1.0],
        // A linha da matriz daquele alvo — não é reteste de pendência.
        somenteFontes: ['cndt'],
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();

    expect($r?->resultado_dados['cndt']['status'] ?? null)->toBe('INDISPONIVEL');
    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(1.0);
});
