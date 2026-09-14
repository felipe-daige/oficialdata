<?php

use App\Support\Consultas\PesoConsulta;

/**
 * Peso da fonte na franquia (D18).
 *
 * A base R$ 0,30 é o teto da chamada SIMPLES medido no catálogo, então toda fonte comum pesa 1 e
 * o pior caso da franquia fecha em `unidades × R$ 0,30` qualquer que seja o mix. É isso que
 * dispensa um segundo limite em reais.
 */
test('fonte simples pesa 1', function () {
    // `crf_fgts` custa R$ 0,26.
    expect(PesoConsulta::de('crf_fgts'))->toBe(1);
});

test('fonte no teto da faixa simples ainda pesa 1', function () {
    // `cnd_federal` custa R$ 0,30 — o próprio teto da faixa.
    expect(PesoConsulta::de('cnd_federal'))->toBe(1);
});

test('certidao de distribuicao de duas etapas pesa 2', function () {
    // `certidao_tjsp` custa R$ 0,52 de ciclo → ceil(0.52 / 0.30) = 2.
    expect(PesoConsulta::de('certidao_tjsp'))->toBe(2);
});

test('a certidao mais cara pesa 3', function () {
    // `certidao_tjsc` custa R$ 0,66 → ceil(0.66 / 0.30) = 3.
    expect(PesoConsulta::de('certidao_tjsc'))->toBe(3);
});

test('fonte propria de custo zero pesa 1, nunca 0', function () {
    // e-SAJ não tem provedor cobrando: `CustoFonte` devolve 0,00. Peso 0 faria a fonte não
    // decrementar nada e a franquia deixaria de significar "consultas".
    expect(PesoConsulta::de('tjsp_esaj_primeiro_grau'))->toBe(1);
});

test('custo desconhecido pesa 1, nunca 0', function () {
    expect(PesoConsulta::de('fonte_que_nao_existe_no_catalogo'))->toBe(1);
});
