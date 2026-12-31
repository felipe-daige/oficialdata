<?php

use App\Support\Pdf\Comprovante;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;

function textoPesquisaPreviaPdf(array $dados): string
{
    Http::preventStrayRequests();
    $tmp = tempnam(sys_get_temp_dir(), 'previa-pdf-teste-');
    try {
        file_put_contents($tmp, app(Comprovante::class)->gerar(1, 'pesquisa_previa_bens', $dados));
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
        ->and(preg_replace('/\s+/', ' ', $texto))->toContain('PB-DEMONSTRACAO-001', '330', 'RECIBO-DEMO-001', '7,62', 'CPF/CNPJ', 'Não é certidão nem matrícula')
        ->not->toContain('OficialData — demonstração', 'Solicitante', 'Requerente');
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

it('conta as 1.810 matrículas do caso de estouro de memória e imprime até o teto, com o recorte declarado', function () {
    // Lote 1174 (2026-11-24): 1.810 matrículas da SABESP levaram o dompdf a estourar 256 MB. O OOM é
    // fatal, o worker morria e a entrega tardia nunca chegava ao card.
    Http::preventStrayRequests();
    \Illuminate\Support\Facades\Storage::fake('local');
    $limiteAntes = ini_get('memory_limit');
    ini_set('memory_limit', '256M');

    try {
        $arquivo = app(\App\Services\Consultas\ComprovanteArquivador::class)->arquivarPesquisaPrevia(1, 'Pesquisa Prévia', [
            'ocorrencia' => true,
            'total_registros' => 1810,
            'pesquisado_documento' => '43776517000180',
            'protocolo' => 'PB-TESTE-1174',
            'imoveis' => array_map(fn (int $i) => [
                'matricula' => 'MAT-'.$i,
                'cartorio' => '18º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE SÃO PAULO - SP',
                'cns' => '111328',
                'uf' => 'SP',
            ], range(1, 1810)),
        ]);
    } finally {
        ini_set('memory_limit', $limiteAntes);
    }

    expect($arquivo)->not->toBeNull();

    $p = new Process(['pdftotext', '-layout', \Illuminate\Support\Facades\Storage::disk('local')->path($arquivo['path']), '-']);
    $p->mustRun();
    $texto = preg_replace('/\s+/', ' ', $p->getOutput());

    preg_match_all('/\bMAT-(\d+)\b/', $texto, $matriculas);
    // O teto do comprovante (500) mantém a geração dentro do job; a lista inteira fica no card.
    expect(array_map('intval', $matriculas[1]))->toBe(range(1, 500))
        ->and($texto)->toContain('1.810 Imóveis', 'Recortado', 'Exibindo 500 de 1.810.', 'Fim do Recorte, 500 de 1.810.')
        ->not->toContain('MAT-501');
});
