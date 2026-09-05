<?php

use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use Carbon\CarbonImmutable;

/**
 * O relógio de EXPEDIENTE. Cada minuto contado errado aqui vira chamada paga (R$ 0,20) com o
 * cartório fechado, ou previsão de entrega mentirosa na tela do cliente.
 *
 * Medido no lote 303 (2026-08-12): protocolo às 18h36 BRT e o relógio corrido agendava conferência
 * às 22h36, 23h36, 00h36, 01h36, 03h36, 05h36 e 07h36 — sete chamadas sem chance de resposta.
 */
$janela = [
    'timezone' => 'America/Sao_Paulo',
    'inicio' => '09:00',
    'fim' => '16:00',
    'dias' => [1, 2, 3, 4, 5],
    'feriados' => [],
];

$brt = fn (string $t) => CarbonImmutable::parse($t, 'America/Sao_Paulo');
$rotulo = fn (CarbonImmutable $c) => $c->setTimezone('America/Sao_Paulo')->format('D d/m H:i');

it('não conta minuto com o cartório fechado', function () use ($janela, $brt, $rotulo) {
    $e = ExpedienteCartorio::de($janela);

    // O caso do lote 303: 18h36 de quarta. 30 min ÚTEIS caem às 9h30 de quinta, não às 19h06.
    expect($rotulo($e->somarMinutosUteis($brt('2026-08-12 18:36'), 30)))->toBe('Thu 13/08 09:30');
    // E a promessa de 4 h úteis vira 13h de quinta — o que a tela mostra como previsão.
    expect($rotulo($e->somarMinutosUteis($brt('2026-08-12 18:36'), 240)))->toBe('Thu 13/08 13:00');
});

it('atravessa o fim de semana sem gastar conferência', function () use ($janela, $brt, $rotulo) {
    $e = ExpedienteCartorio::de($janela);

    // Sexta 18h → segunda. É o cenário que ditava as 20 conferências do backoff antigo.
    expect($rotulo($e->somarMinutosUteis($brt('2026-08-14 18:00'), 30)))->toBe('Mon 17/08 09:30');
    expect($rotulo($e->somarMinutosUteis($brt('2026-08-14 18:00'), 240)))->toBe('Mon 17/08 13:00');
});

it('emenda o resto do prazo no dia seguinte quando o expediente acaba no meio', function () use ($janela, $brt, $rotulo) {
    $e = ExpedienteCartorio::de($janela);

    // 15h + 4 h úteis: 1 h hoje (fecha 16h) e 3 h amanhã.
    expect($rotulo($e->somarMinutosUteis($brt('2026-08-17 15:00'), 240)))->toBe('Tue 18/08 12:00');
    // Dentro do expediente e com folga: soma direta.
    expect($rotulo($e->somarMinutosUteis($brt('2026-08-17 10:00'), 240)))->toBe('Mon 17/08 14:00');
});

it('pula feriado nacional, inclusive os que dependem da Páscoa', function () use ($janela, $brt, $rotulo) {
    $e = ExpedienteCartorio::de($janela);

    // 07/09/2026 (Independência) cai numa segunda: sexta 18h vai para terça.
    expect($rotulo($e->somarMinutosUteis($brt('2026-09-04 18:00'), 30)))->toBe('Tue 08/09 09:30');

    // Páscoa de 2026 = 05/04. Sexta-feira Santa = 03/04; carnaval = 16 e 17/02.
    expect($e->aberto($brt('2026-04-03 10:00')))->toBeFalse();
    expect($e->aberto($brt('2026-02-16 10:00')))->toBeFalse();
    expect($e->aberto($brt('2026-02-17 10:00')))->toBeFalse();
    // Controle: a quinta anterior à Sexta-feira Santa é dia normal.
    expect($e->aberto($brt('2026-04-02 10:00')))->toBeTrue();
});

it('devolve UTC — o Eloquent grava o Carbon como está, sem converter fuso', function () use ($janela, $brt) {
    // `fromDateTime()` formata o valor recebido sem trocar o fuso: devolver 13h de Brasília gravaria
    // "13:00" numa coluna lida como UTC, e o sweep dispararia 3 h adiantado.
    $prox = ExpedienteCartorio::de($janela)->somarMinutosUteis($brt('2026-08-12 18:36'), 240);

    expect($prox->timezoneName)->toBe('UTC')
        ->and($prox->format('Y-m-d H:i'))->toBe('2026-08-13 16:00');
});

it('sabe dizer se o cartório está aberto agora', function () use ($janela, $brt) {
    $e = ExpedienteCartorio::de($janela);

    expect($e->aberto($brt('2026-08-12 09:00')))->toBeTrue()
        ->and($e->aberto($brt('2026-08-12 15:59')))->toBeTrue()
        // 16h em ponto é fechado: o expediente termina, não começa.
        ->and($e->aberto($brt('2026-08-12 16:00')))->toBeFalse()
        ->and($e->aberto($brt('2026-08-12 08:59')))->toBeFalse()
        ->and($e->aberto($brt('2026-08-15 10:00')))->toBeFalse();
});

it('não trava o sweep com janela mal configurada', function () use ($brt) {
    // Dias vazios e fim antes do início: a versão ingênua entraria em laço dentro do worker.
    $e = ExpedienteCartorio::de(['dias' => [], 'inicio' => '16:00', 'fim' => '09:00']);

    $prox = $e->somarMinutosUteis($brt('2026-08-12 18:36'), 30);

    expect($prox)->toBeInstanceOf(CarbonImmutable::class);
});
