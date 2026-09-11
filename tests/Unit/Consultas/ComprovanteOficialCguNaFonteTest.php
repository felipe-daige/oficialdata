<?php

use App\Services\Consultas\Fontes\Advocacia\CeafFonte;
use App\Services\Consultas\Fontes\Advocacia\CeisFonte;
use App\Services\Consultas\Fontes\Advocacia\CepimFonte;
use App\Services\Consultas\Fontes\Advocacia\CnepFonte;
use App\Services\Consultas\Fontes\Advocacia\LenienciaFonte;

/**
 * O comprovante OFICIAL das 5 fontes da família CGU — a página do Portal da Transparência impressa
 * pelo contêiner de RPA (`ComprovanteOficialCgu`) — precisa chegar do envelope do provider, sob a
 * chave `arquivo_rpa`, até o bloco normalizado. É o que faz o `ProcessarConsultaJob` (linha ~1247,
 * `method_exists($fonte, 'arquivoDoRpa')`) adotá-la no lugar do PDF SINTÉTICO, que não tem validade.
 *
 * Até 2026-09-05 só o `CeafFonte` fazia essa ponte, com um `normalizar()`/`arquivoDoRpa()` de cópia
 * manual. O trait `AdotaComprovanteOficialCgu` a estende para CEIS/CNEP/CEPIM/leniência — as "outras
 * quatro que herdam de graça" de `docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md` §7.1.
 */

// [classe da Fonte, chave()]
dataset('fontes_cgu', [
    'ceis' => [CeisFonte::class, 'ceis'],
    'cnep' => [CnepFonte::class, 'cnep'],
    'cepim' => [CepimFonte::class, 'cepim'],
    'leniencia' => [LenienciaFonte::class, 'leniencia'],
    'ceaf' => [CeafFonte::class, 'ceaf'],
]);

it('leva o arquivo do RPA do envelope até o bloco normalizado', function (string $classe, string $chave) {
    $fonte = new $classe;

    $bloco = $fonte->normalizar([
        'data' => [],
        'data_count' => 0,
        'arquivo_rpa' => 'rpa/portal-transparencia/'.$chave.'-1.pdf',
    ], 'nao_encontrado')[$chave];

    expect($bloco['arquivo_rpa'])->toBe('rpa/portal-transparencia/'.$chave.'-1.pdf')
        ->and($fonte->arquivoDoRpa($bloco))->toBe('rpa/portal-transparencia/'.$chave.'-1.pdf');
})->with('fontes_cgu');

it('sem arquivo do RPA no envelope, não inventa a chave no bloco', function (string $classe, string $chave) {
    $fonte = new $classe;

    $bloco = $fonte->normalizar(['data' => [], 'data_count' => 0], 'nao_encontrado')[$chave];

    expect($fonte->arquivoDoRpa($bloco))->toBeNull();
})->with('fontes_cgu');

it('ignora arquivo_rpa em branco — não vira comprovante', function (string $classe, string $chave) {
    $fonte = new $classe;

    $bloco = $fonte->normalizar([
        'data' => [],
        'data_count' => 0,
        'arquivo_rpa' => '   ',
    ], 'nao_encontrado')[$chave];

    expect($fonte->arquivoDoRpa($bloco))->toBeNull();
})->with('fontes_cgu');

it('CeisFonte carrega o arquivo do RPA também no desfecho POSITIVO', function () {
    $bloco = (new CeisFonte)->normalizar([
        'data' => [['cadastro_receita' => 'AGIL LTDA - 26.427.482/0001-54', 'sancao' => ['tipo' => 'Impedimento']]],
        'data_count' => 1,
        'arquivo_rpa' => 'rpa/portal-transparencia/ceis-7.pdf',
    ], 'sucesso')['ceis'];

    expect($bloco['status'])->toBe('Positiva')
        ->and((new CeisFonte)->arquivoDoRpa($bloco))->toBe('rpa/portal-transparencia/ceis-7.pdf');
});

it('CeafFonte nativo continua levando o arquivo do RPA no POSITIVO depois do trait', function () {
    config(['consultas.ceaf_provider' => 'portal_transparencia']);

    $bloco = (new CeafFonte)->normalizar([
        'data' => [['pessoa' => ['nome' => 'MARIA'], 'punicao' => ['nomePunido' => 'MARIA']]],
        'data_count' => 1,
        'arquivo_rpa' => 'rpa/portal-transparencia/ceaf-1.pdf',
    ], 'sucesso')['ceaf'];

    expect((new CeafFonte)->arquivoDoRpa($bloco))->toBe('rpa/portal-transparencia/ceaf-1.pdf');
});
