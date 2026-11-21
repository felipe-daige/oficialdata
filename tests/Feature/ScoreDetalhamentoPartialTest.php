<?php

use App\Services\RiskScoreService;

function htmlDetalhamento(array $dados, ?string $visao = null): string
{
    $svc = app(RiskScoreService::class);
    $a = $svc->avaliar($dados);

    return view('autenticado.partials._score-detalhamento', [
        'detalhamento' => $svc->detalharEixos($a['eixos'], $visao),
        'scoreTotal' => $a['score_total'],
        'classificacao' => $a['classificacao'],
        'cobertura' => $a['cobertura'],
        'aFavor' => $a['a_favor'],
        'comHeadline' => true,
    ])->render();
}

it('lote 997: mostra o eixo crédito crítico com o motivo e sem peso', function () {
    $html = htmlDetalhamento(require base_path('tests/Fixtures/Risco/lote997.php'));

    expect($html)->toContain('Crédito')
        ->and($html)->toContain('Risco Crítico')
        ->and($html)->toContain('113 protesto(s)')
        ->and($html)->toContain('Valores a receber no Banco Central')
        ->and($html)->not->toContain('Peso efetivo');
});

it('sem eixos (linha anterior ao recálculo) mostra todos os eixos não consultados', function () {
    $svc = app(RiskScoreService::class);
    $html = view('autenticado.partials._score-detalhamento', [
        'detalhamento' => $svc->detalharEixos(null),
        'scoreTotal' => null,
        'classificacao' => 'nao_avaliado',
        'comHeadline' => true,
    ])->render();

    expect($html)->toContain('Score não calculado');
});

it('cobertura parcial explica o que falta consultar', function () {
    $html = htmlDetalhamento([
        'situacao_cadastral' => 'ATIVA',
        'cnd_federal' => ['status' => 'Negativa'],
        'cndt' => ['status' => 'Negativa'],
    ]);

    expect($html)->toContain('Sem apontamentos no que foi consultado')
        ->and($html)->toContain('Para concluir, consulte mais um eixo')
        ->and($html)->toContain('Não consultado');
});

it('a visão do advogado mostra o eixo judicial primeiro', function () {
    $html = htmlDetalhamento(require base_path('tests/Fixtures/Risco/lote997.php'), 'advogado');

    expect(strpos($html, 'data-eixo="judicial"'))->toBeLessThan(strpos($html, 'data-eixo="fiscal"'));
});
