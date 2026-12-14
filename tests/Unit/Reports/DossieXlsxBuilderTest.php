<?php

use App\Services\Dossie\DossieXlsxBuilder;
use App\Support\Reports\XlsxReport;
use OpenSpout\Reader\XLSX\Reader;

uses(Tests\TestCase::class);

beforeEach(function () {
    if (! XlsxReport::disponivel()) {
        $this->markTestSkipped('OpenSpout não instalado (rebuild pendente).');
    }
});

function dossieDadosFixture(): array
{
    return [
        'gerado_em' => '02/07/2026 10:00',
        'consulta' => [
            'tem' => true,
            'blocos' => [[
                'titulo' => 'CND Federal',
                'badge' => ['label' => 'Regular', 'hex' => '#047857'],
                'itens' => [['label' => 'Validade', 'valor' => '01/01/2027']],
            ]],
        ],
        'score' => ['score_total' => 82, 'classificacao' => 'baixo', 'detalhamento' => []],
    ];
}

function lerWorkbookDossie(string $path): array
{
    $reader = new Reader;
    $reader->open($path);
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
        $sheets[$sheet->getName()] = $rows;
    }
    $reader->close();

    return $sheets;
}

it('gera o workbook do dossiê com identificação e certidões, sem abas fiscais', function () {
    $dono = (object) [
        'razao_social' => 'ACME LTDA', 'documento' => '00.000.000/0001-91',
        'situacao_cadastral' => 'ATIVA', 'uf' => 'SP',
    ];

    $path = storage_path('framework/testing/dsx_'.uniqid().'.xlsx');
    app(DossieXlsxBuilder::class)->gerarArquivo(dossieDadosFixture(), $dono, $path);
    $sheets = lerWorkbookDossie($path);
    @unlink($path);

    expect(array_keys($sheets))->toBe(['Resumo', 'Certidões']);

    $resumo = $sheets['Resumo'];
    expect($resumo[3])->toEqual(['Razão social', 'ACME LTDA']);
    expect($resumo[4])->toEqual(['CNPJ', '00.000.000/0001-91']);
    expect($resumo[7])->toEqual(['Score de risco', 82]);

    expect($sheets['Certidões'][2])->toEqual(['CND Federal', 'Regular', 'Validade: 01/01/2027']);
});

it('documento de 11 dígitos vira CPF e usa o Score de Risco comum', function () {
    $dono = (object) [
        'razao_social' => 'FULANO DE TAL', 'documento' => '123.456.789-09',
        'situacao_cadastral' => null, 'uf' => null,
    ];
    $dados = dossieDadosFixture();
    // CPF entra no Score de Risco por eixos (13/11/2026), igual ao CNPJ.
    $dados['score'] = ['score_total' => 50, 'classificacao' => 'medio'];
    $dados['consulta'] = ['tem' => false, 'blocos' => []];

    $path = storage_path('framework/testing/dsx_'.uniqid().'.xlsx');
    app(DossieXlsxBuilder::class)->gerarArquivo($dados, $dono, $path);
    $sheets = lerWorkbookDossie($path);
    @unlink($path);

    $resumo = $sheets['Resumo'];
    expect($resumo[4][0])->toBe('CPF');
    expect($resumo[7])->toEqual(['Score de risco', 50]);
    expect($resumo[8][0])->toBe('Classificação de risco')
        ->and($resumo[8][1])->not->toBe('não avaliado');
    expect($sheets['Certidões'][2][0])->toBe('Sem consulta de fontes para este documento.');
});
