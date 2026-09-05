<?php

use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use App\Services\Consultas\Cartorio\PrazoTabelaRiDigital;

/**
 * A coluna "Prazo de Resposta" da tabela pública do ONR, traduzida para minutos ÚTEIS.
 *
 * As duas unidades são medidas (Taquaritinga/SP 1º RI, 2026-08-13): `4 HORA(S) ÚTIL(EIS)` e
 * `5 DIA(S) ÚTIL(EIS)`. Um dia útil só vale em minutos de EXPEDIENTE — 5 dias contados em relógio
 * corrido cairiam num sábado, com o cartório fechado.
 */
$janela = [
    'timezone' => 'America/Sao_Paulo',
    'inicio' => '09:00',
    'fim' => '16:00',
    'dias' => [1, 2, 3, 4, 5],
];

it('converte as duas unidades que a tabela usa', function () use ($janela) {
    $dia = ExpedienteCartorio::de($janela)->minutosPorDiaUtil();

    expect($dia)->toBe(420);
    expect(PrazoTabelaRiDigital::minutosUteis('4 HORA(S) ÚTIL(EIS)', $dia))->toBe(240);
    expect(PrazoTabelaRiDigital::minutosUteis('5 DIA(S) ÚTIL(EIS)', $dia))->toBe(2100);
    expect(PrazoTabelaRiDigital::minutosUteis('24 HORAS', $dia))->toBe(1440);
});

it('devolve null no que não souber ler — quem chama cai no prazo de config', function () use ($janela) {
    $dia = ExpedienteCartorio::de($janela)->minutosPorDiaUtil();

    // 🔴 Chutar aqui é prometer data de entrega a partir de texto que ninguém mediu.
    expect(PrazoTabelaRiDigital::minutosUteis(null, $dia))->toBeNull();
    expect(PrazoTabelaRiDigital::minutosUteis('', $dia))->toBeNull();
    expect(PrazoTabelaRiDigital::minutosUteis('IMEDIATO', $dia))->toBeNull();
    expect(PrazoTabelaRiDigital::minutosUteis('R$ 76,98', $dia))->toBeNull();
    expect(PrazoTabelaRiDigital::minutosUteis('0 HORA(S) ÚTIL(EIS)', $dia))->toBeNull();
});

it('reconhece a célula de prazo pelo conteúdo, não pela posição', function () {
    expect(PrazoTabelaRiDigital::ehPrazo('4 HORA(S) ÚTIL(EIS)'))->toBeTrue();
    expect(PrazoTabelaRiDigital::ehPrazo('5 DIA(S) ÚTIL(EIS)'))->toBeTrue();
    // As três células que aparecem no lugar do prazo em linhas de 3 colunas.
    expect(PrazoTabelaRiDigital::ehPrazo('R$ 76,98'))->toBeFalse();
    expect(PrazoTabelaRiDigital::ehPrazo('INATIVO P/ ESSE CARTÓRIO'))->toBeFalse();
    expect(PrazoTabelaRiDigital::ehPrazo('CÁLCULO CARTÓRIO *'))->toBeFalse();
});

it('diz o prazo em palavras de cliente', function () use ($janela) {
    $e = ExpedienteCartorio::de($janela);

    expect($e->rotuloPrazo(240))->toBe('4 horas úteis');
    expect($e->rotuloPrazo(60))->toBe('1 hora útil');
    // 2100 minutos são 35 horas de expediente. Dizer "35 horas úteis" é exato e ilegível.
    expect($e->rotuloPrazo(2100))->toBe('5 dias úteis');
    expect($e->rotuloPrazo(420))->toBe('1 dia útil');
});
