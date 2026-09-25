<?php

it('destaca o resultado original antes dos campos sem perder ressalvas e comprovantes', function (string $rotulo) {
    $html = view('reports.consulta-lote._resultado', [
        'numero' => 1,
        'bloco' => [
            'titulo' => 'Fonte demonstrativa',
            'badge' => ['label' => $rotulo, 'hex' => '#374151'],
            'mensagem' => 'Mensagem original da fonte.',
            'ressalvas_leitura' => [['texto' => 'Abrangência limitada à base consultada.']],
            'itens' => [
                ['label' => 'Protocolo', 'valor' => '000123'],
                ['label' => 'Valor', 'valor' => '0'],
                ['label' => 'Detalhe extenso', 'valor' => str_repeat('Informação preservada. ', 15)],
                ['label' => 'Data', 'valor' => '22/09/2026'],
            ],
            'listas' => [['titulo' => 'Ocorrências', 'linhas' => ['Primeira ocorrência', 'Última ocorrência']]],
            'nota' => 'Nota original.',
            'comprovante_url' => 'https://example.com/documento.pdf',
        ],
    ])->render();

    expect($html)->toContain($rotulo, '000123', '>0</div>', str_repeat('Informação preservada. ', 15), '22/09/2026')
        ->toContain('Abrangência limitada à base consultada.', 'Última ocorrência', 'Nota original.', 'https://example.com/documento.pdf');
    expect(strpos($html, $rotulo))->toBeLessThan(strpos($html, 'Protocolo'));
})->with(['Negativa', 'Positiva', 'Positiva com efeitos de negativa', 'Em emissão', 'Falhou', 'Não consultada']);

it('não inventa regularidade ou comprovante para fonte sem classificação', function () {
    $html = view('reports.consulta-lote._resultado', [
        'numero' => 1,
        'bloco' => ['titulo' => 'Fonte sem retorno'],
    ])->render();

    expect($html)->toContain('Resultado não informado')->not->toContain('Abrir certidão', 'Regular');
});

it('fonte de dado sem selo destaca o status da consulta, não "Resultado não informado"', function () {
    // Lote 755 (2026-09-24): a JUCESP achou 8 empresas em 4 alvos e o PDF abria cada uma com
    // "Resultado não informado" — fonte de dado não tem selo de certidão, só "Status da consulta".
    $html = view('reports.consulta-lote._resultado', [
        'numero' => 1,
        'bloco' => [
            'titulo' => 'JUCESP — Empresas do sócio (busca inversa)',
            'itens' => [
                ['label' => 'Status da consulta', 'valor' => 'Consulta concluída'],
                ['label' => 'Empresas encontradas', 'valor' => '1'],
            ],
        ],
    ])->render();

    expect($html)->not->toContain('Resultado não informado');
    expect(strpos($html, 'Consulta concluída'))->toBeLessThan(strpos($html, 'Empresas encontradas'));
});
