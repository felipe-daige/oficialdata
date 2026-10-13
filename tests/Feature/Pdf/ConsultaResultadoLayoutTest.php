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
        ->toContain('Abrangência limitada à base consultada.', 'Última ocorrência', 'Nota original.');
    expect($html)->not->toContain('https://example.com/documento.pdf', 'Abrir certidão / comprovante');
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

it('preserva zeros e pontuação de CPF e CNPJ sem alterar números de protocolo', function () {
    $html = view('reports.consulta-lote._resultado', [
        'numero' => 1,
        'bloco' => [
            'titulo' => 'Identificação',
            'itens' => [
                ['label' => 'CPF', 'valor' => '01234567890'],
                ['label' => 'CNPJ', 'valor' => '00123456000199'],
                ['label' => 'Protocolo', 'valor' => '01234567890'],
                ['label' => 'Documento da origem', 'valor' => '00123456000199'],
            ],
        ],
    ])->render();

    expect($html)->toContain('012.345.678-90', '00.123.456/0001-99', '>01234567890</div>', '>00123456000199</div>');
    expect(substr_count($html, 'class="pdf-documento"'))->toBe(2);
});

it('preserva documentos mascarados e escapa conteúdo de origem no PDF', function () {
    $html = view('components.documento-pdf', ['valor' => '***.123.456-**'])->render();
    expect($html)->toContain('***.123.456-**');

    $html = view('components.documento-pdf', ['valor' => 'AB123456000199'])->render();
    expect($html)->toContain('AB.123.456/0001-99');

    $html = view('components.documento-pdf', ['valor' => '<script>alert(1)</script>'])->render();
    expect($html)->not->toContain('<script>')->toContain('&lt;script&gt;');
});
