<?php

use App\Support\HoraBr;

/**
 * O relógio do produto contra o relógio do servidor.
 *
 * O Laravel roda em UTC de propósito (os timestamps persistidos dependem disso). O que quebrava era
 * a EXIBIÇÃO: comprovante emitido às 23h40 de São Paulo saía datado do dia seguinte.
 */
it('imprime o instante persistido no fuso de quem lê, não em UTC', function () {
    // 2026-08-26 01:30 UTC é 25/08/2026 22:30 em São Paulo — dia diferente, e é esse o defeito.
    expect(HoraBr::de('2026-08-26T01:30:00Z'))->toBe('25/08/2026 22:30');
    expect(HoraBr::de('2026-08-25T14:03:00+00:00'))->toBe('25/08/2026 11:03');
});

it('aceita objeto de data e formato próprio', function () {
    $em = new DateTimeImmutable('2026-08-26T01:30:00', new DateTimeZone('UTC'));

    expect(HoraBr::de($em))->toBe('25/08/2026 22:30')
        ->and(HoraBr::de($em, 'd/m/Y'))->toBe('25/08/2026');
});

it('devolve null para o que não é data — documento de prova não inventa hora', function () {
    expect(HoraBr::de(null))->toBeNull()
        ->and(HoraBr::de(''))->toBeNull()
        ->and(HoraBr::de('   '))->toBeNull()
        ->and(HoraBr::de('sem data'))->toBeNull();
});

it('o agora segue o fuso operacional, não o do servidor', function () {
    expect(HoraBr::agora())->toBe(
        Carbon\CarbonImmutable::now(HoraBr::FUSO)->format('d/m/Y H:i'),
    );
});
