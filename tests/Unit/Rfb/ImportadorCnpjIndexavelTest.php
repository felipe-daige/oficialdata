<?php

use App\Services\Rfb\ImportadorCnpjIndexavel;
use App\Services\Rfb\ImportadorEstabelecimentos;

// Nomes de helper próprios: helper Pest é GLOBAL, e `linhaEstabelecimento` já existe no teste do
// importador de contatos.
function linhaEmpresaIndexavel(array $substituicoes = []): string
{
    $campos = ['33000167', 'PETROLEO BRASILEIRO S A PETROBRAS', '2038', '10', '205431960490,52', '05', ''];

    foreach ($substituicoes as $indice => $valor) {
        $campos[$indice] = $valor;
    }

    return implode(';', array_map(static fn ($campo) => '"'.$campo.'"', $campos));
}

function linhaEstabelecimentoIndexavel(array $substituicoes = []): string
{
    $campos = array_fill(0, 30, '');
    $campos[0] = '33000167';
    $campos[1] = '0001';
    $campos[2] = '01';
    $campos[3] = '1';
    $campos[5] = '02';
    $campos[19] = 'RJ';
    $campos[20] = '6001';

    foreach ($substituicoes as $indice => $valor) {
        $campos[$indice] = $valor;
    }

    return implode(';', array_map(static fn ($campo) => '"'.$campo.'"', $campos));
}

function importadorIndexavel(): ImportadorCnpjIndexavel
{
    return new ImportadorCnpjIndexavel(new ImportadorEstabelecimentos);
}

it('projeta empresa de porte demais com capital em reais', function () {
    expect(importadorIndexavel()->transformarEmpresa(linhaEmpresaIndexavel()))
        ->toBe("33000167\t205431960490.52");
});

it('descarta micro, pequena, porte nao informado e natureza de pessoa fisica', function (array $campos) {
    expect(importadorIndexavel()->transformarEmpresa(linhaEmpresaIndexavel($campos)))->toBeNull();
})->with([
    'microempresa' => [[5 => '01']],
    'epp' => [[5 => '03']],
    'nao informado' => [[5 => '00']],
    'empresario individual' => [[2 => '2135']],
    'natureza de pessoa fisica' => [[2 => '4014']],
]);

it('rejeita empresa com layout diferente do oficial', function () {
    expect(fn () => importadorIndexavel()->transformarEmpresa('"33000167";"curto"'))
        ->toThrow(RuntimeException::class, 'layout mudou');
});

it('projeta somente matriz ativa com cnpj raiz e uf', function () {
    expect(importadorIndexavel()->transformarEstabelecimento(linhaEstabelecimentoIndexavel()))
        ->toBe("33000167000101\t33000167\tRJ");
});

it('descarta filial e estabelecimento que nao esta ativo', function (array $campos) {
    expect(importadorIndexavel()->transformarEstabelecimento(linhaEstabelecimentoIndexavel($campos)))->toBeNull();
})->with([
    'filial' => [[3 => '2', 1 => '0002']],
    'baixada' => [[5 => '08']],
    'suspensa' => [[5 => '03']],
    'inapta' => [[5 => '04']],
]);

it('aceita cnpj alfanumerico na matriz', function () {
    $linha = linhaEstabelecimentoIndexavel([0 => '12ABC345', 1 => '0001', 2 => '77']);

    expect(importadorIndexavel()->transformarEstabelecimento($linha))
        ->toBe("12ABC345000177\t12ABC345\tRJ");
});
