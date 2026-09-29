<?php

use App\Services\Consultas\Fontes\Advocacia\TjspCivelEprocDiretaFonte;
use Illuminate\Support\Carbon;

/**
 * Lote 801 (2026-09-29): a 3ª conferência sem PDF, às 09:46, remarcou a próxima para 15:46 — e as
 * seguintes para +12 h e +24 h. A escada longa foi desenhada para conferência PAGA; a do eproc é
 * gratuita (2 GETs públicos, sem login), então esperar só atrasa a entrega. A cadência é plana e
 * anda no expediente do tribunal: ninguém confere de madrugada nem no fim de semana.
 */
function minutosAteProximaEproc(string $agoraUtc, int $tentativa): Carbon
{
    Carbon::setTestNow(Carbon::parse($agoraUtc, 'UTC'));

    $min = (new TjspCivelEprocDiretaFonte)->intervaloVerificacaoMinutos($tentativa);

    return now()->addMinutes($min)->setTimezone('America/Sao_Paulo');
}

afterEach(fn () => Carbon::setTestNow());

it('🔴 dentro do expediente a próxima conferência sai em 1 h, não em 6 h (lote 801)', function () {
    // Terça 29/09, 09:46 em SP — a conferência real que agendou 15:46.
    expect(minutosAteProximaEproc('2026-09-29 12:46:04', 3)->format('Y-m-d H:i'))->toBe('2026-09-29 10:46')
        ->and(minutosAteProximaEproc('2026-09-29 12:46:04', 10)->format('Y-m-d H:i'))->toBe('2026-09-29 10:46');
});

it('fora do expediente a conferência espera a abertura, sem queimar tentativa de madrugada', function () {
    // Sexta 02/10, 18:40 SP: sobram 20 min hoje, o resto na segunda às 08:00.
    expect(minutosAteProximaEproc('2026-10-02 21:40:00', 5)->format('Y-m-d H:i'))->toBe('2026-10-05 08:40');
    // Terça 23:00 SP → quarta 09:00.
    expect(minutosAteProximaEproc('2026-09-30 02:00:00', 5)->format('Y-m-d H:i'))->toBe('2026-09-30 09:00');
});

it('🔴 as primeiras conferências correm no relógio — negativa automática sai à noite também', function () {
    // Sexta 02/10, 22:00 SP: a emissão automática não espera segunda de manhã.
    expect(minutosAteProximaEproc('2026-10-03 01:00:00', 1)->format('Y-m-d H:i'))->toBe('2026-10-02 22:10')
        ->and(minutosAteProximaEproc('2026-10-03 01:00:00', 2)->format('Y-m-d H:i'))->toBe('2026-10-02 22:30');
});

it('o teto cobre os 5 dias úteis que o TJSP declara, com folga', function () {
    $fonte = new TjspCivelEprocDiretaFonte;
    $horasPorDia = 11; // 08:00–19:00

    expect($fonte->maxVerificacoes() * 60 / 60 / $horasPorDia)->toBeGreaterThanOrEqual(6);
});
