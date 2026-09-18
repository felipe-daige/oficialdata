<?php

use App\Services\Consultas\Dto\ResultadoFonte;

it('classifica retry e fatal como falha estornável', function () {
    expect((new ResultadoFonte('cnd_federal', [], 'retry'))->ehFalhaEstornavel())->toBeTrue();
    expect((new ResultadoFonte('cnd_federal', [], 'fatal'))->ehFalhaEstornavel())->toBeTrue();
});

it('não estorna sucesso nem não-falhas', function () {
    foreach (['sucesso', 'nao_encontrado', 'indeterminado', 'erro_participante', 'nao_aplicavel'] as $s) {
        expect((new ResultadoFonte('cnd_federal', [], $s))->ehFalhaEstornavel())->toBeFalse();
    }
});

it('fatal NÃO pendura — reteste sozinho não muda veredito que precisa de mão humana', function () {
    // Pendurar é autorizar o reteste automático, e o critério é "retestar tem chance real de virar
    // 200". `fatal` é, por definição, o que NÃO se cura sozinho: contrato da origem mudou,
    // documento recusado, trava de ato fechada. Pendurar isso segurava o dinheiro do cliente por
    // 63 h batendo numa porta que nunca abre — foi o que prendeu 5 pendências da CNDT em
    // 2026-09-14, cada volta da sonda derrubando a fonte de novo.
    expect((new ResultadoFonte('cndt', [], 'fatal', codigo: 0, billable: false))->ehPenduravel())
        ->toBeFalse();
});

it('retry continua pendurando — instabilidade da origem é exatamente o que a pendura existe para cobrir', function () {
    expect((new ResultadoFonte('cndt', [], 'retry', codigo: 615, billable: false))->ehPenduravel())
        ->toBeTrue();
});
