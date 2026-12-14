<?php

use App\Support\Relatorios\AgendaVigia;
use Carbon\CarbonImmutable;

/* Vigia até a escritura: calendário das rodadas e da véspera (spec local 2026-12-08-vigia-escritura-design.md). */

it('véspera é o último dia útil antes da escritura, às 7h de São Paulo', function () {
    expect(AgendaVigia::vespera(CarbonImmutable::parse('2027-01-11'))->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2027-01-08 07:00');
    // Pula o Natal (sexta, 25) e o fim de semana.
    expect(AgendaVigia::vespera(CarbonImmutable::parse('2026-12-28'))->setTimezone('America/Sao_Paulo')->format('Y-m-d'))->toBe('2026-12-24');
    expect(AgendaVigia::vespera(CarbonImmutable::parse('2027-01-11'))->getTimezone()->getName())->toBe('UTC');
});

it('matrícula da véspera só com 7 dias de folga do início', function () {
    $ini = CarbonImmutable::parse('2026-12-08 13:00');
    expect(AgendaVigia::matriculaNaVespera($ini, CarbonImmutable::parse('2026-12-14')))->toBeFalse()
        ->and(AgendaVigia::matriculaNaVespera($ini, CarbonImmutable::parse('2026-12-17')))->toBeTrue();
});

it('rodada semanal que cairia a menos de 3 dias da véspera é pulada', function () {
    $v = CarbonImmutable::parse('2026-12-21 10:00');
    expect(AgendaVigia::proximaRodada(CarbonImmutable::parse('2026-12-08 10:00'), $v)?->toDateString())->toBe('2026-12-15')
        ->and(AgendaVigia::proximaRodada(CarbonImmutable::parse('2026-12-12 10:00'), $v))->toBeNull();
});

it('rodadas previstas: base, semanais e a final', function () {
    // 08/12 a escritura em 07/01: véspera 06/01; semanais 15, 22, 29/12 (05/01 cai a 1 dia da véspera).
    expect(AgendaVigia::rodadasPrevistas(CarbonImmutable::parse('2026-12-08 13:00'), CarbonImmutable::parse('2027-01-07')))->toBe(5);
});

it('limites da data da escritura: de hoje + 3 a hoje + 60 dias, em São Paulo', function () {
    $l = AgendaVigia::limites(CarbonImmutable::parse('2026-12-09 01:00')); // 08/12 22h em SP
    expect($l['min']->toDateString())->toBe('2026-12-11')->and($l['max']->toDateString())->toBe('2027-02-06');
});
