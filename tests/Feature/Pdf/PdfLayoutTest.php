<?php

it('header embute a logo base64', function () {
    $html = view('reports.partials._header')->render();
    expect($html)->toContain('data:image/png;base64,');
});

it('footer identifica emissor e a marca, e numera N / total no fim do documento', function () {
    $html = view('reports.partials._footer')->render();
    expect($html)
        ->toContain('end_document')       // numeração depois da paginação (total certo)
        ->toContain('Emitido por')        // identificador de quem emitiu
        ->toContain('OficialData');
});

it('o PDF numera as páginas com o total e embute a Inter', function () {
    $pdf = \App\Support\PdfReport::render('reports.layout', [])->output();
    expect($pdf)->toContain('Inter-Regular');

    $arquivo = tempnam(sys_get_temp_dir(), 'pdf');
    file_put_contents($arquivo, $pdf);
    $texto = shell_exec('pdftotext '.escapeshellarg($arquivo).' - 2>/dev/null');
    unlink($arquivo);
    if ($texto === null) {
        $this->markTestSkipped('pdftotext indisponível no container');
    }
    expect($texto)->toMatch('#\b1\s*/\s*1\b#'); // o pdftotext às vezes cola os espaços
});

it('documento com hash ganha o fecho de autenticidade uma vez', function () {
    $html = view('reports.partials._fecho', ['conferenciaUrl' => 'https://oficialdata.com.br/v/doc-ABC'])->render();
    expect($html)->toContain('Confira este documento')
        ->toContain('oficialdata.com.br/v/doc-ABC')
        ->toContain('data:image/png;base64,');
    expect(view('reports.partials._footer')->render())->not->toContain('Confira este documento');
});

it('layout inclui a marca dagua diagonal unica', function () {
    $html = view('reports.partials._marca-dagua')->render();
    expect($html)
        ->toContain('OFICIALDATA')
        ->toContain('rotate');            // diagonal via transform, nao ladrilhada
});

it('layout renderiza em PDF via PdfReport', function () {
    $pdf = \App\Support\PdfReport::render('reports.layout', [], 'portrait');
    expect(substr($pdf->output(), 0, 4))->toBe('%PDF');
});
