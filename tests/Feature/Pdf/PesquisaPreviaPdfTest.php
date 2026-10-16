<?php

use App\Support\PdfReport;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;

function textoPesquisaPreviaPdf(array $dados): string
{
    Http::preventStrayRequests();
    $tmp = tempnam(sys_get_temp_dir(), 'previa-pdf-teste-');
    try {
        file_put_contents($tmp, PdfReport::render('reports.pesquisa-previa-onr', $dados)->output());
        $p = new Process(['pdftotext', '-layout', $tmp, '-']);
        $p->mustRun();

        return $p->getOutput();
    } finally {
        unlink($tmp);
    }
}

it('coloca matrícula e ressalva na primeira página sem perder documento, cobertura ou recibo', function () {
    $fixture = require base_path('tests/Fixtures/ridigital/pesquisa-previa-pdf.php');
    $texto = textoPesquisaPreviaPdf($fixture());
    $primeiraPagina = preg_replace('/\s+/', ' ', explode("\f", $texto)[0]);
    expect($primeiraPagina)->toContain('MAT-DEMO-0001', '529.982.247-25', 'não confirma propriedade atual')
        ->and(preg_replace('/\s+/', ' ', $texto))->toContain('PB-DEMONSTRACAO-001', '330', 'RECIBO-DEMO-001', '7,62', 'CPF/CNPJ', 'Não é certidão nem matrícula');
});

it('mantém todas as matrículas, inclusive a última, com cabeçalho repetido no cenário extenso', function () {
    $fixture = require base_path('tests/Fixtures/ridigital/pesquisa-previa-pdf.php');
    $texto = textoPesquisaPreviaPdf($fixture(45));
    foreach (range(1, 45) as $i) {
        expect($texto)->toContain('MAT-DEMO-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT));
    }
    expect(substr_count($texto, 'Matrícula'))->toBeGreaterThan(1)
        ->and($texto)->toContain('acervo incompleto', 'serventia indisponível na busca');
});

it('não transforma ausência ou leitura parcial em prova de que a pessoa não tem imóveis', function (bool $provisorio) {
    $fixture = require base_path('tests/Fixtures/ridigital/pesquisa-previa-pdf.php');
    $texto = textoPesquisaPreviaPdf($fixture(0, $provisorio));
    $primeiraPagina = explode("\f", $texto)[0];
    expect($primeiraPagina)->toContain('Nenhuma matrícula localizada', 'não comprova', '00.000.000/0001-91')
        ->and($texto)->not->toContain('MAT-DEMO-0001');
    if ($provisorio) {
        expect($primeiraPagina)->toContain('Resultado provisório ou incompleto');
    }
})->with([false, true]);
