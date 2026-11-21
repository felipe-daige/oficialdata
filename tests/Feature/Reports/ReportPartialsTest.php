<?php

it('renderiza badge com cor inline', function () {
    $html = view('reports.partials._badge', ['label' => 'REGULAR', 'hex' => '#047857'])->render();
    expect($html)->toContain('background-color:#047857')
        ->and($html)->toContain('REGULAR');
});

it('renderiza faixa de KPIs', function () {
    $html = view('reports.partials._kpi-strip', ['itens' => [
        ['label' => 'Total', 'valor' => 12],
        ['label' => 'Score Médio', 'valor' => '78,5'],
    ]])->render();
    expect($html)->toContain('Total')->and($html)->toContain('12')
        ->and($html)->toContain('Score Médio')->and($html)->toContain('78,5');
});

it('renderiza detalhamento do score (PDF) por eixo, com motivo e eixo não consultado', function () {
    $svc = app(\App\Services\RiskScoreService::class);
    $a = $svc->avaliar(require base_path('tests/Fixtures/Risco/lote997.php'));
    $html = view('reports.partials._score-detalhamento', ['detalhamento' => $svc->detalharEixos($a['eixos']), 'aFavor' => $a['a_favor']])->render();

    expect($html)->toContain('Crédito')
        ->and($html)->toContain('113 protesto(s)')
        ->and($html)->toContain('background-color:#b91c1c')
        ->and($html)->toContain('Não consultado')
        ->and($html)->toContain('Achado a favor');
});

it('detalhamento PDF vazio (tudo não avaliado) mostra aviso', function () {
    $det = [
        'cadastral' => ['label' => 'Situação Cadastral', 'peso_pct' => 15, 'score' => null, 'avaliado' => false, 'hex' => '#9ca3af'],
    ];
    $html = view('reports.partials._score-detalhamento', ['detalhamento' => $det])->render();
    expect($html)->toContain('Score não avaliado');
});
