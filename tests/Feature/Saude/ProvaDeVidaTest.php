<?php

use App\Services\Consultas\Saude\ProvaDeVida;
use Illuminate\Support\Facades\Cache;

/**
 * Último canário verde por fonte — a prova de vida que a aba "Todas as fontes" lê
 * (docs/plataforma/camada-consultas/monitor-fontes-proprias.md).
 */
beforeEach(fn () => Cache::flush());

it('guarda o último canário verde por fonte, em UTC', function () {
    $this->travelTo('2026-10-20 10:00:00');

    ProvaDeVida::registrarCanario('cndt');

    expect(ProvaDeVida::canario('cndt'))->toBe('2026-10-20T10:00:00+00:00')
        ->and(ProvaDeVida::canario('ceis'))->toBeNull();
});

it('valor ilegível no cache não vira prova', function () {
    Cache::forever(ProvaDeVida::PREFIXO.'cndt', 'lixo');

    expect(ProvaDeVida::canario('cndt'))->toBeNull();
});
