<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Tempo de cada etapa (Felipe, 11/11/2026: "muito importante mensurar o tempo sempre, pra saber
 * quanto demora cada etapa e o total"). Até aqui `_fontes_meta` só guardava o FIM de cada fonte, e
 * a duração por tribunal era deduzida da gravação anterior — com a espera na fila e o intervalo
 * entre jobs somados ao tribunal seguinte.
 */
it('grava início e duração da fonte marcada', function () {
    [$loteId, $participanteId] = montarLoteParticipante();
    $persistencia = app(PersistenciaCnpj::class);
    $t0 = Carbon::parse('2026-11-11 15:00:00.250');

    Carbon::setTestNow($t0);
    $persistencia->iniciarFonte($loteId, 'participante', $participanteId, 'certidao_stj');
    Carbon::setTestNow($t0->copy()->addMilliseconds(42_300));
    $persistencia->gravar($loteId, 'participante', $participanteId, new ResultadoFonte('certidao_stj', ['certidao_stj' => ['status' => 'Negativa']], 'sucesso', 0.0));
    Carbon::setTestNow();

    $meta = ConsultaResultado::where('consulta_lote_id', $loteId)->value('resultado_dados')['_fontes_meta']['certidao_stj'];
    expect($meta['duracao_ms'])->toBe(42_300)
        ->and(Carbon::parse($meta['inicio'])->getTimestampMs())->toBe($t0->getTimestampMs())
        // `em` é em segundos (lido por string em outros lugares); o fim medido tem milissegundos,
        // senão fatia de menos de 1 s saía com duração negativa no relatório (TJDFT, #1130).
        ->and(Carbon::parse($meta['fim'])->getTimestampMs())->toBe($t0->getTimestampMs() + 42_300);
});

it('fonte não marcada, ou marcada em outro alvo, não ganha duração', function () {
    [$loteId, $participanteId] = montarLoteParticipante();
    $persistencia = app(PersistenciaCnpj::class);

    $persistencia->iniciarFonte($loteId, 'participante', $participanteId + 999, 'certidao_stj');
    $persistencia->gravar($loteId, 'participante', $participanteId, new ResultadoFonte('certidao_stj', ['certidao_stj' => ['status' => 'Negativa']], 'sucesso', 0.0));

    $meta = ConsultaResultado::where('consulta_lote_id', $loteId)->value('resultado_dados')['_fontes_meta']['certidao_stj'];
    expect($meta)->not->toHaveKey('duracao_ms')->and($meta)->not->toHaveKey('inicio');
});

it('retry soma a duração das tentativas e guarda o início da primeira', function () {
    [$loteId, $participanteId] = montarLoteParticipante();
    $persistencia = app(PersistenciaCnpj::class);
    $t0 = Carbon::parse('2026-11-11 15:00:00');
    $gravar = fn (string $status) => $persistencia->gravar($loteId, 'participante', $participanteId,
        new ResultadoFonte('certidao_stj', ['certidao_stj' => ['status' => 'INDISPONIVEL']], $status, 0.0));

    Carbon::setTestNow($t0);
    $persistencia->iniciarFonte($loteId, 'participante', $participanteId, 'certidao_stj');
    Carbon::setTestNow($t0->copy()->addSeconds(10));
    $gravar('retry');
    Carbon::setTestNow($t0->copy()->addSeconds(70));
    $persistencia->iniciarFonte($loteId, 'participante', $participanteId, 'certidao_stj');
    Carbon::setTestNow($t0->copy()->addSeconds(75));
    $gravar('sucesso');
    Carbon::setTestNow();

    $meta = ConsultaResultado::where('consulta_lote_id', $loteId)->value('resultado_dados')['_fontes_meta']['certidao_stj'];
    expect($meta['duracao_ms'])->toBe(15_000)
        ->and(Carbon::parse($meta['inicio'])->equalTo($t0))->toBeTrue();
});

it('o job marca o início de toda fonte que chama', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    Http::fake();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['certidao_stj'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107'],
        etapas: ['Preparando consulta', 'Certidões'],
        somenteFontes: ['certidao_stj'],
        precosVenda: ['certidao_stj' => 0.0],
        fatia: 0,
    );

    // A chave gravada é a da instância que rodou (o caminho direto troca `certidao_stj` por
    // `certidao_stj_direta`), e ela passa pelo laço de retry: as duas chamadas marcam o relógio.
    $meta = ConsultaResultado::where('consulta_lote_id', $loteId)->value('resultado_dados')['_fontes_meta'] ?? [];
    expect($meta)->toHaveCount(1);
    $meta = reset($meta);
    expect($meta)->toHaveKeys(['inicio', 'duracao_ms', 'em'])
        ->and($meta['duracao_ms'])->toBeInt()->toBeGreaterThanOrEqual(0);
});

it('guarda quem executou a busca ao lado da hora, e a gravação sem marca não o inventa nem o apaga', function () {
    [$loteId, $participanteId] = montarLoteParticipante();
    $persistencia = app(PersistenciaCnpj::class);
    $gravar = fn (string $chave) => $persistencia->gravar($loteId, 'participante', $participanteId, new ResultadoFonte($chave, [$chave => ['status' => 'Negativa']], 'sucesso', 0.0));

    $persistencia->iniciarFonte($loteId, 'participante', $participanteId, 'ofac_sancoes', 'listas_publicas');
    $gravar('ofac_sancoes');
    $gravar('ofac_sancoes');
    $gravar('certidao_stj');

    $meta = ConsultaResultado::where('consulta_lote_id', $loteId)->value('resultado_dados')['_fontes_meta'];
    expect($meta['ofac_sancoes']['provedor'])->toBe('listas_publicas')->and($meta['certidao_stj'])->not->toHaveKey('provedor');
});
