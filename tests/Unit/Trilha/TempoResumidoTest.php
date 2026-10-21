<?php

use App\Support\Trilha\TempoResumido;
use Carbon\CarbonImmutable;

/**
 * Redesenho da trilha (21/10/2026): o tempo de uma fonte é UM número, com uma legenda curta das
 * etapas embaixo e a sequência completa no `title`. Antes a linha do pedido empilhava
 * "Início / Pedido / Resultado: não medido / Repasse: não medido" para cada fonte.
 */
function trEtapa(string $rotulo, ?CarbonImmutable $de, ?CarbonImmutable $ate, bool $correndo = false, ?CarbonImmutable $agora = null): object
{
    $fim = $ate ?? ($correndo ? $agora : null);

    return (object) [
        'rotulo' => $rotulo, 'inicio' => $de, 'fim' => $ate, 'em_andamento' => $correndo,
        'ms' => $de !== null && $fim !== null ? (int) $de->diffInMilliseconds($fim) : null,
        'espera' => $correndo ? 'aguardando' : 'não medido',
    ];
}

function trAssincrono(CarbonImmutable $inicio, array $etapas): object
{
    return (object) ['inicio' => $inicio, 'etapas' => $etapas];
}

test('pedido medido e resultado sem medição: um número e a legenda curta', function () {
    $t0 = CarbonImmutable::parse('2026-10-20 02:26:54', 'UTC');
    $protocolo = $t0->addSeconds(38);
    $entregue = $t0->addSeconds(340);
    $tempo = TempoResumido::daFonte(null, trAssincrono($t0, [
        trEtapa('Pedido', $t0, $protocolo),
        trEtapa('Resultado', $protocolo, null),
        trEtapa('Repasse', null, $entregue),
    ]));

    // Do início até o último horário conhecido (a entrega), não só o pedido.
    expect($tempo->texto)->toBe('5 min 40 s')
        ->and($tempo->legenda)->toBe('pedido 38,0 s · resultado não medido')
        ->and($tempo->completa)->toBe('Início 19/10 23:26:54 → pedido 23:27:32 → resultado não medido → entregue 23:32:34');
});

test('as três etapas medidas viram pedido · resultado · entrega', function () {
    $t0 = CarbonImmutable::parse('2026-10-20 18:34:09', 'UTC');
    $protocolo = $t0->addSeconds(13);
    $recebido = $protocolo->addMinutes(53);
    $tempo = TempoResumido::daFonte(null, trAssincrono($t0, [
        trEtapa('Pedido', $t0, $protocolo),
        trEtapa('Resultado', $protocolo, $recebido),
        trEtapa('Repasse', $recebido, $recebido),
    ]));

    expect($tempo->legenda)->toBe('pedido 13,0 s · resultado 53 min · entrega < 1 s')
        ->and($tempo->texto)->toBe('53 min 13 s')
        ->and($tempo->ms)->toBe(3193000);
});

test('etapa correndo: em andamento, nunca traço', function () {
    $agora = CarbonImmutable::parse('2026-10-21 12:10:00', 'UTC');
    CarbonImmutable::setTestNow($agora);
    $t0 = $agora->subMinutes(3);
    $protocolo = $t0->addSeconds(20);
    $assincrono = trAssincrono($t0, [
        trEtapa('Pedido', $t0, $protocolo),
        trEtapa('Resultado', $protocolo, null, true, $agora),
        trEtapa('Repasse', null, null),
    ]);
    $tempo = TempoResumido::daFonte(null, $assincrono);

    // O número corre na tela: `correndo_ms` alimenta o contador ao vivo (`data-trilha-decorrido-ms`).
    expect($tempo->texto)->toBe('em andamento · 3 min')
        ->and($tempo->correndo_ms)->toBe(180000)
        ->and($tempo->legenda)->toBe('pedido 20,0 s · resultado em andamento')
        ->and(TempoResumido::doPedido(null, [$assincrono])->correndo_ms)->toBe(180000);
    CarbonImmutable::setTestNow();
});

test('fonte síncrona: só o número', function () {
    $tempo = TempoResumido::daFonte(18000, null);

    expect($tempo->texto)->toBe('18,0 s')
        ->and($tempo->legenda)->toBeNull()
        ->and($tempo->completa)->toBeNull()
        ->and($tempo->correndo_ms)->toBeNull()
        ->and(TempoResumido::daFonte(null, null)->texto)->toBe('—');
});

test('pedido: a fonte mais demorada ou a duração do lote', function () {
    $t0 = CarbonImmutable::parse('2026-10-20 18:34:09', 'UTC');
    $curta = trAssincrono($t0, [trEtapa('Pedido', $t0, $t0->addSeconds(10))]);
    $longa = trAssincrono($t0, [trEtapa('Pedido', $t0, $t0->addSeconds(13)), trEtapa('Resultado', $t0->addSeconds(13), $t0->addMinutes(20))]);

    $pedido = TempoResumido::doPedido(5000, [$curta, $longa]);
    expect($pedido->texto)->toBe('20 min')
        ->and($pedido->legenda)->toBe('inclui a espera da origem')
        ->and(TempoResumido::doPedido(92000, [])->texto)->toBe('1 min 32 s')
        ->and(TempoResumido::doPedido(92000, [])->legenda)->toBeNull()
        ->and(TempoResumido::doPedido(null, [])->texto)->toBe('—');
});
