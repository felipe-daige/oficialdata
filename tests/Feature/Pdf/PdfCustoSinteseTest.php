<?php

it('abre custo de processo com o mesmo total em centavos da apuração', function () {
    $html = view('autenticado.custo-processo.pdf.memoria', [
        'memoria' => ['total_cents' => 5346000, 'duracao_meses' => 12, 'linhas' => []],
        'form' => [],
        'geradoEm' => now(),
    ])->render();

    expect(substr_count($html, 'R$ 53.460,00'))->toBe(2)
        ->and(strpos($html, 'R$ 53.460,00'))->toBeLessThan(strpos($html, 'Linhas de custo'));
});
