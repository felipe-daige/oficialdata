<?php

use Illuminate\Console\Scheduling\Schedule;

/**
 * Agendas que o CLIENTE sente rodam no relógio de São Paulo (2026-10-01).
 *
 * `config('app.timezone')` é UTC — e fica, por causa dos timestamps persistidos —, então
 * `dailyAt('18:00')` sem `->timezone()` dispara às 15h de SP. O DJEN "em horário comercial" rodava
 * de 04:15 a 18:15 e perdia o fim da tarde; o digest "de fim de tarde" saía às 15h. Rotinas noturnas
 * de manutenção não entram aqui: para elas 23h ou 2h dá no mesmo.
 * Estudo: docs/produtos/monitoramento-processos/estudo-cobertura-e-fila.md §achado 4.
 */
test('agenda do cliente roda em America/Sao_Paulo', function (string $comando) {
    $eventos = collect(app(Schedule::class)->events())
        ->filter(fn ($e) => preg_match('/artisan\'? '.preg_quote($comando, '/').'( |$)/', $e->command ?? '') === 1);

    expect($eventos)->not->toBeEmpty();

    foreach ($eventos as $evento) {
        expect($evento->timezone)->toBe('America/Sao_Paulo', "{$comando} ainda no relógio UTC");
    }
})->with([
    'oab:varrer-djen',
    'monitoramento:digest',
    'monitoramento:resumo-semanal',
    'monitoramento:relatorio-vigilancia',
    'alertas:enviar-resumo-semanal',
]);
