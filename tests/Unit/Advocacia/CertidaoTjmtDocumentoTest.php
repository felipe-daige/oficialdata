<?php

use App\Services\Consultas\Tjmt\CertidaoTjmtDocumento;
use App\Support\PdfTexto;

/**
 * Texto real (pdftotext -layout) das certidões online do SEC/TJMT emitidas em 2026-10-15, anonimizado.
 * Contrato: docs/provedores/tjmt/certidoes-sec.md.
 */
if (! function_exists('tjmtSecTexto')) {
    function tjmtSecTexto(string $nome): string
    {
        return file_get_contents(base_path("tests/Fixtures/TjmtSec/{$nome}.txt"));
    }
}

it('lê cada modalidade: grau, tipo, veredito, número, CPF, nome, data e validade', function (string $fixture, int $grau, string $tipo, string $veredito, string $numero, string $cpf, array $validade) {
    $d = CertidaoTjmtDocumento::doTexto(tjmtSecTexto($fixture));

    expect($d->grau())->toBe($grau)
        ->and($d->tipo())->toBe($tipo)
        ->and($d->veredito())->toBe($veredito)
        ->and($d->numero())->toBe($numero)
        ->and($d->cpf())->toBe($cpf)
        ->and($d->nome())->not->toBe('')
        ->and($d->dataReferencia())->toBe('15/10/2026')
        ->and($d->validade())->toBe($validade);
})->with([
    ['proprio_1g_civel', 1, 'civel', 'NEGATIVA', '26743377', '52998224725', ['dias' => 30, 'uteis' => true]],
    ['proprio_1g_criminal', 1, 'criminal', 'NEGATIVA', '26743379', '52998224725', ['dias' => 30, 'uteis' => true]],
    ['proprio_2g_civel', 2, 'civel', 'NEGATIVA', '317753/2026', '52998224725', ['dias' => 60, 'uteis' => false]],
    ['proprio_2g_criminal', 2, 'criminal', 'NEGATIVA', '317750/2026', '52998224725', ['dias' => 60, 'uteis' => false]],
    ['proprio_eleit_1g', 1, 'eleitoral', 'NEGATIVA', '26743380', '52998224725', ['dias' => 30, 'uteis' => true]],
    ['proprio_eleit_2g', 2, 'eleitoral', 'NEGATIVA', '317751/2026', '52998224725', ['dias' => 30, 'uteis' => false]],
    ['positivo_eleit_1g', 1, 'eleitoral', 'POSITIVA', '26743387', '11144477735', ['dias' => 30, 'uteis' => true]],
    ['positivo_eleit_2g', 2, 'eleitoral', 'NEGATIVA', '317752/2026', '11144477735', ['dias' => 30, 'uteis' => false]],
]);

it('lê o nome nas três redações do SEC', function () {
    expect(CertidaoTjmtDocumento::doTexto(tjmtSecTexto('proprio_1g_civel'))->nome())->toBe('PESSOA TESTE DA SILVA')
        ->and(CertidaoTjmtDocumento::doTexto(tjmtSecTexto('proprio_2g_criminal'))->nome())->toBe('PESSOA TESTE DA SILVA')
        ->and(CertidaoTjmtDocumento::doTexto(tjmtSecTexto('positivo_eleit_1g'))->nome())->toBe('REU TESTE DE SOUZA');
});

it('certidão de 2º grau emitida com o nome EM BRANCO devolve nome vazio', function () {
    expect(CertidaoTjmtDocumento::doTexto(tjmtSecTexto('proprio_2g_civel_sem_nome'))->nome())->toBe('');
});

it('conta só as linhas de processo da positiva (não "Situação do Processo")', function () {
    expect(CertidaoTjmtDocumento::doTexto(tjmtSecTexto('positivo_eleit_1g'))->quantidadeProcessos())->toBe(1)
        ->and(CertidaoTjmtDocumento::doTexto(tjmtSecTexto('proprio_eleit_1g'))->quantidadeProcessos())->toBe(0);
});

it('texto que não é certidão do SEC não tem veredito nem tipo', function () {
    $d = CertidaoTjmtDocumento::doTexto('<html>Erro interno</html>');

    expect($d->veredito())->toBeNull()->and($d->tipo())->toBeNull()->and($d->grau())->toBeNull()->and($d->numero())->toBeNull();
});

it('certidão de 1º grau com cível E criminal juntos não tem tipo único', function () {
    $texto = str_replace('PROCESSOS CÍVEIS', 'PROCESSOS CRIMINAIS OU PROCESSOS CÍVEIS', tjmtSecTexto('proprio_1g_civel'));

    expect(CertidaoTjmtDocumento::doTexto($texto)->tipo())->toBeNull();
});

it('PdfTexto extrai o texto de um PDF de verdade', function () {
    $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>NADA CONSTA teste do extrator</p>')->output();

    expect((new PdfTexto)->extrair($pdf))->toContain('NADA CONSTA teste do extrator')
        ->and((new PdfTexto)->extrair('não é pdf'))->toBe('');
});
