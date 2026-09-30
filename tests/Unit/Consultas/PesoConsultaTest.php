<?php

use App\Support\Consultas\PesoConsulta;

/**
 * Peso da fonte na franquia de consultas (base R$ 0,10 desde a escada 2026-10).
 *
 * O pior caso da franquia é `unidades × R$ 0,10` em QUALQUER mistura de fontes — é o que garante
 * a margem dos planos sem um segundo limite em reais. Custos fixados por config para o teste não
 * depender da tabela viva.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('fonte de custo zero pesa 1, nunca 0', function () {
    config()->set('advocacia.custo_provedor.fonte_peso_zero', 0.0);

    expect(PesoConsulta::de('fonte_peso_zero'))->toBe(1);
});

test('fonte de até R$ 0,10 pesa 1', function () {
    config()->set('advocacia.custo_provedor.fonte_peso_dez', 0.10);

    expect(PesoConsulta::de('fonte_peso_dez'))->toBe(1);
});

test('fonte de R$ 0,21 pesa 3', function () {
    config()->set('advocacia.custo_provedor.fonte_peso_21', 0.21);

    expect(PesoConsulta::de('fonte_peso_21'))->toBe(3);
});

test('fonte de R$ 0,30 pesa 3', function () {
    config()->set('advocacia.custo_provedor.fonte_peso_30', 0.30);

    expect(PesoConsulta::de('fonte_peso_30'))->toBe(3);
});

test('custo desconhecido pesa 1, nunca 0', function () {
    expect(PesoConsulta::de('fonte_que_nao_existe_no_catalogo'))->toBe(1);
});

test('a base é R$ 0,10', function () {
    expect(PesoConsulta::BASE_REAIS)->toBe(0.10);
});
