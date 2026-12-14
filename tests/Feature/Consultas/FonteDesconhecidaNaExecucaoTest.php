<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Support\Facades\Cache;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Regressão do TERCEIRO furo silencioso: chave VENDIDA que o processo que executa não sabe resolver.
 *
 * `fontesDe()` e `fontesForaDoArDe()` abrem as duas com `if ($fonte && …)`. Atributo ausente de
 * `porAtributo` escapa das DUAS sem deixar nada: o loop nunca vê a chave, e o alvo sai sem bloco,
 * sem `_fontes_erro`, sem `_fontes_meta` e sem estorno — idêntico a uma fonte jamais pedida. O
 * `FonteForaDoArNaExecucaoTest` cobre "conheço mas está fora do ar"; este cobre "não conheço".
 *
 * Não é hipótese: no lote 518 (2026-09-03 01:09 UTC) a cliente comprou `tjal_esaj_primeiro_grau` +
 * `tjal_esaj_segundo_grau` por R$ 2,00 e recebeu uma. O worker rodava com
 * `opcache.validate_timestamps => Off` e estava de pé desde 2026-09-01, então o `AppServiceProvider`
 * congelado nele tinha o 1º grau (registrado 09-02 06:33 UTC) e não o 2º (09-02 23:09 UTC). O
 * container web valida timestamps: a vitrine conhecia a fonte, vendeu e cobrou.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
});

it('chave vendida que o registro não conhece vira INDISPONIVEL, em vez de sumir', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    // É EXATAMENTE a visão que o worker desatualizado tinha da fonte nova: ela não existe.
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['fonte_que_este_processo_nao_conhece'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['fonte_que_este_processo_nao_conhece' => 1.0],
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();

    // O bloco EXISTE — é isso que separa "falhamos" de "nunca foi pedida".
    expect($r->resultado_dados)->toHaveKey('fonte_que_este_processo_nao_conhece');
    expect($r->resultado_dados['fonte_que_este_processo_nao_conhece']['status'])->toBe('INDISPONIVEL');
    // A mensagem assume a culpa: não foi a origem que caiu, fomos nós.
    expect($r->resultado_dados['fonte_que_este_processo_nao_conhece']['mensagem'])->toContain('falha interna');

    // E o dinheiro cobrado adiantado volta.
    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(1.0);
});

it('a fonte conhecida do mesmo lote continua entregando', function () {
    // O sintoma do lote 518 é justamente PARCIAL: uma das duas roda. O laço novo não pode
    // atrapalhar a que o processo conhece.
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['cndt', 'fonte_que_este_processo_nao_conhece'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['cndt' => 1.0, 'fonte_que_este_processo_nao_conhece' => 1.0],
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();

    expect($r->resultado_dados['fonte_que_este_processo_nao_conhece']['status'])->toBe('INDISPONIVEL');
    // A conhecida foi CHAMADA (tem trilha em `_fontes_meta`), qualquer que tenha sido o desfecho.
    expect($r->resultado_dados['_fontes_meta'] ?? [])->toHaveKey('cndt');
});

it('não estorna no lote de plano, que debita por fonte executada', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    // Sem `precosVenda` = lote de plano: `valorEstornavel` devolve 0 e nada muda.
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['fonte_que_este_processo_nao_conhece'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();
    expect($r->resultado_dados['fonte_que_este_processo_nao_conhece']['status'])->toBe('INDISPONIVEL');
    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(0.0);
});

it('bloco já entregue numa tentativa anterior não é sobrescrito por INDISPONIVEL', function () {
    // Reexecução do job DEPOIS do deploy correto: a fonte já entregou de verdade.
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => 'sucesso',
        'resultado_dados' => ['fonte_que_este_processo_nao_conhece' => ['status' => 'Negativa']],
    ]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['fonte_que_este_processo_nao_conhece'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['fonte_que_este_processo_nao_conhece' => 1.0],
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();
    expect($r->resultado_dados['fonte_que_este_processo_nao_conhece']['status'])->toBe('Negativa');
    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(0.0);
});

/**
 * Mesmo guard do fora-do-ar: num reteste quem é dona do dinheiro é a PENDÊNCIA. Bloco gravado aqui
 * faz o `ReprocessarPendenciasCommand` declarar entrega e consumir o valor retido sem estorno.
 */
it('reteste escopado não grava INDISPONIVEL: a pendência é dona do valor e da escada', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['fonte_que_este_processo_nao_conhece'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['fonte_que_este_processo_nao_conhece' => 1.0],
        somenteFontes: ['fonte_que_este_processo_nao_conhece'],
        // Desde 14/10/2026 quem decide é "a pendência é dona do valor?", não `somenteFontes`: todo
        // lote à la carte também o preenche.
        retesteDePendencia: true,
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();

    expect($r?->resultado_dados['fonte_que_este_processo_nao_conhece'] ?? null)->toBeNull();
    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(0.0);
});

it('atributosSemFonteDe só aponta o que nenhuma fonte fornece', function () {
    $registry = app(FonteRegistry::class);

    // Conhecida: fora. Desconhecida: dentro, na ordem em que veio.
    expect($registry->atributosSemFonteDe(['cndt']))->toBeEmpty();
    expect($registry->atributosSemFonteDe(['cndt', 'nao_existe_a', 'nao_existe_b']))
        ->toBe(['nao_existe_a', 'nao_existe_b']);

    // Repetida não duplica.
    expect($registry->atributosSemFonteDe(['nao_existe_a', 'nao_existe_a']))->toBe(['nao_existe_a']);
});

it('atributo INLINE nunca é acusado de fonte faltando', function () {
    // Atributo inline é renderizado do dado e não precisa de fonte — mesma dispensa que `cobre()`
    // já faz. O par de asserções isola a inline: a MESMA chave, sem fonte que a forneça, é acusada
    // quando sai da lista e absolvida quando entra.
    //
    // `parecer_fiscal` não serve de exemplo aqui: ele está na lista inline E é fornecido pela
    // `analise_fiscal`, então passaria pelos dois caminhos e não provaria qual deles agiu.
    $registry = app(FonteRegistry::class);

    config()->set('consultas.atributos_inline', []);
    expect($registry->atributosSemFonteDe(['so_renderizado_da_tela']))->toBe(['so_renderizado_da_tela']);

    config()->set('consultas.atributos_inline', ['so_renderizado_da_tela']);
    expect($registry->atributosSemFonteDe(['so_renderizado_da_tela']))->toBeEmpty();
});

it('fonte indisponível segue no caminho do fora-do-ar, não no de desconhecida', function () {
    // As duas trilhas dizem coisas diferentes ao cliente e acordam gente diferente: fato da ORIGEM
    // contra defeito NOSSO. Trocar uma pela outra é mentir sobre a causa.
    $registry = app(FonteRegistry::class);
    config()->set('consultas.fontes_pausadas', ['cndt']);

    expect($registry->atributosSemFonteDe(['cndt']))->toBeEmpty();
    expect($registry->fontesForaDoArDe(['cndt'], 'PJ'))->toHaveCount(1);
});
