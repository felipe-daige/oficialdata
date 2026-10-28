<?php

use App\Models\MonitoramentoAssinatura;
use App\Services\Advocacia\CatalogoFontesAvulsas;

it('o memo de chavesMonitoraveis separa por modo', function () {
    $c = app(CatalogoFontesAvulsas::class);

    $freq = $c->chavesMonitoraveis(null, false, MonitoramentoAssinatura::MODO_FREQUENCIA);
    $venc = $c->chavesMonitoraveis(null, false, MonitoramentoAssinatura::MODO_VENCIMENTO);

    // Nesta task os dois ainda sao iguais; o que se prova e que a SEGUNDA chamada
    // nao devolve o cache da primeira.
    expect($venc)->toEqual($freq)
        ->and($c->chavesMonitoraveis(null, false, MonitoramentoAssinatura::MODO_FREQUENCIA))->toEqual($freq);

    $memo = (new ReflectionProperty($c, 'chavesMonitoraveisMemo'))->getValue($c);
    expect(array_keys($memo))->toContain('TODOS|frequencia', 'TODOS|vencimento');
});

it('mantem os tres motivos de hoje com o modo default', function () {
    $c = app(CatalogoFontesAvulsas::class);
    expect($c->motivoNaoMonitoravel('fonte_que_nao_existe'))->toBe('indisponivel')
        ->and($c->motivoNaoMonitoravel('fonte_que_nao_existe', null, false, MonitoramentoAssinatura::MODO_VENCIMENTO))->toBe('indisponivel');
});
