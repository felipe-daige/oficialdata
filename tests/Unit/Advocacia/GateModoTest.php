<?php

use App\Models\MonitoramentoAssinatura;
use App\Services\Advocacia\CatalogoFontesAvulsas;

require_once __DIR__.'/Apoio/catalogoComDisponiveis.php';

it('o memo de chavesMonitoraveis separa por modo', function () {
    $c = app(CatalogoFontesAvulsas::class);

    $freq = $c->chavesMonitoraveis(null, false, MonitoramentoAssinatura::MODO_FREQUENCIA);
    $venc = $c->chavesMonitoraveis(null, false, MonitoramentoAssinatura::MODO_VENCIMENTO);

    // `tem_vigilancia` vale so na frequencia, entao o vencimento e um SUPERCONJUNTO; o que se prova e que a
    // SEGUNDA chamada nao devolve o cache da primeira.
    expect(array_diff($freq, $venc))->toBe([])
        ->and($c->chavesMonitoraveis(null, false, MonitoramentoAssinatura::MODO_FREQUENCIA))->toEqual($freq);

    $memo = (new ReflectionProperty($c, 'chavesMonitoraveisMemo'))->getValue($c);
    expect(array_keys($memo))->toContain('TODOS|frequencia', 'TODOS|vencimento');
});

it('mantem os tres motivos de hoje com o modo default', function () {
    $c = app(CatalogoFontesAvulsas::class);
    expect($c->motivoNaoMonitoravel('fonte_que_nao_existe'))->toBe('indisponivel')
        ->and($c->motivoNaoMonitoravel('fonte_que_nao_existe', null, false, MonitoramentoAssinatura::MODO_VENCIMENTO))->toBe('indisponivel');
});

// Guarda contra a regressao da Renovacao: os motivos que NAO dependem do modo tem que sair
// identicos nos dois produtos. Sonda: cndt (null), mandado_prisao (sensivel) e
// antecedentes_pf com finalidade declarada (requer_dados). registradores_matricula
// NAO serve de sonda de requer_dados: e FontePrecoDinamico, logo `repasse` vem antes..
it('sensivel, requer_dados e null sao identicos nos dois modos', function (string $chave, bool $finalidade, ?string $esperado) {
    $c = catalogoComDisponiveis(['cndt', 'mandado_prisao', 'antecedentes_pf']);

    expect($c->motivoNaoMonitoravel($chave, null, $finalidade, MonitoramentoAssinatura::MODO_FREQUENCIA))->toBe($esperado)
        ->and($c->motivoNaoMonitoravel($chave, null, $finalidade, MonitoramentoAssinatura::MODO_VENCIMENTO))->toBe($esperado);
})->with([
    'null' => ['cndt', false, null],
    'sensivel' => ['mandado_prisao', false, 'sensivel'],
    'requer_dados' => ['antecedentes_pf', true, 'requer_dados'],
]);

it('fontesNaoMonitoraveis responde igual nos dois modos para esses motivos', function () {
    $c = catalogoComDisponiveis(['cndt', 'mandado_prisao', 'antecedentes_pf']);
    $chaves = ['cndt', 'mandado_prisao', 'antecedentes_pf'];

    // Sem finalidade as duas sensiveis aparecem como `sensivel`; com ela, so a que exige dado.
    foreach ([false => ['mandado_prisao' => 'sensivel', 'antecedentes_pf' => 'sensivel'], true => ['antecedentes_pf' => 'requer_dados']] as $finalidade => $esperado) {
        expect($c->fontesNaoMonitoraveis($chaves, null, (bool) $finalidade, MonitoramentoAssinatura::MODO_FREQUENCIA))->toBe($esperado)
            ->and($c->fontesNaoMonitoraveis($chaves, null, (bool) $finalidade, MonitoramentoAssinatura::MODO_VENCIMENTO))->toBe($esperado);
    }
});

it('modo desconhecido lanca em vez de ser aceito em silencio', function () {
    $c = catalogoComDisponiveis(['mandado_prisao']);

    expect(fn () => $c->motivoNaoMonitoravel('mandado_prisao', null, false, 'vencimeto'))
        ->toThrow(InvalidArgumentException::class, 'vencimeto')
        ->and(fn () => $c->chavesMonitoraveis(null, false, 'vencimeto'))
        ->toThrow(InvalidArgumentException::class);

    $memo = (new ReflectionProperty(CatalogoFontesAvulsas::class, 'chavesMonitoraveisMemo'))->getValue($c);
    expect($memo)->toBe([]);
});
