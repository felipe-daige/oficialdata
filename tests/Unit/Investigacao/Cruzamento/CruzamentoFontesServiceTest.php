<?php

use App\Services\Investigacao\Cruzamento\CruzamentoFontesService;

function svcCruz(): CruzamentoFontesService
{
    return new CruzamentoFontesService(new App\Services\Investigacao\Cruzamento\ExtratorAtomos);
}

function itensMulti(array $saida, string $tipo): array
{
    return array_values(array_filter($saida['multi'], fn ($i) => $i['tipo'] === $tipo));
}

function campoIdentidade(array $saida, string $campo): array
{
    foreach ($saida['identidade'] as $c) {
        if ($c['campo'] === $campo) {
            return $c;
        }
    }

    return [];
}

it('corrobora o mesmo endereço em duas fontes sem deduplicar as fontes', function () {
    $resultados = [
        ['chave' => 'investigativa_cpf', 'resultado' => [
            'enderecos' => [['logradouro' => 'Rua Exemplo', 'numero' => '120', 'cep' => '29000-000', 'municipio' => 'Vitória', 'uf' => 'ES']],
        ]],
        ['chave' => 'cadastro_quod', 'resultado' => [
            'registros' => [['tipo' => 'Endereço', 'contato' => 'Rua Exemplo, 120 · CEP 29000-000']],
        ]],
    ];

    $enderecos = itensMulti(svcCruz()->cruzar($resultados), 'endereco');

    expect($enderecos)->toHaveCount(1);
    expect($enderecos[0]['ocorrencias'])->toBe(2);
    expect($enderecos[0]['fontes'])->toContain('investigativa_cpf', 'cadastro_quod');
});

it('agrupa telefone por dígitos mesmo com formatação diferente', function () {
    $resultados = [
        ['chave' => 'investigativa_cpf', 'resultado' => ['telefones' => [['numero' => '27999990000', 'tipo' => 'proprietario']]]],
        ['chave' => 'cadastro_quod', 'resultado' => ['registros' => [['tipo' => 'Telefone', 'contato' => '(27) 99999-0000']]]],
    ];

    $tels = itensMulti(svcCruz()->cruzar($resultados), 'telefone');

    expect($tels)->toHaveCount(1);
    expect($tels[0]['ocorrencias'])->toBe(2);
});

it('marca identidade sem divergência quando o nome é igual', function () {
    $resultados = [
        ['chave' => 'investigativa_cpf', 'resultado' => ['nome' => 'Marcos Almeida']],
        ['chave' => 'cadastro_quod', 'resultado' => ['nome' => 'MARCOS ALMEIDA']],
    ];

    $nome = campoIdentidade(svcCruz()->cruzar($resultados), 'nome');

    expect($nome['divergencia'])->toBeFalse();
    expect($nome['valores'])->toHaveCount(1);
    expect($nome['valores'][0]['fontes'])->toContain('investigativa_cpf', 'cadastro_quod');
});

it('marca divergência quando as fontes discordam do nome', function () {
    $resultados = [
        ['chave' => 'investigativa_cpf', 'resultado' => ['nome' => 'Marcos Almeida']],
        ['chave' => 'cadastro_quod', 'resultado' => ['nome' => 'Marcos A. Souza']],
    ];

    $nome = campoIdentidade(svcCruz()->cruzar($resultados), 'nome');

    expect($nome['divergencia'])->toBeTrue();
    expect($nome['valores'])->toHaveCount(2);
});

it('endereço sem CEP não colide com endereço distinto', function () {
    $resultados = [
        ['chave' => 'titular_telefone', 'resultado' => ['endereco' => 'Rua A, 10 - Vitória/ES']],
        ['chave' => 'cadastro_quod', 'resultado' => ['registros' => [['tipo' => 'Endereço', 'contato' => 'Rua B, 20 - Serra/ES']]]],
    ];

    $enderecos = itensMulti(svcCruz()->cruzar($resultados), 'endereco');

    expect($enderecos)->toHaveCount(2);
    foreach ($enderecos as $e) {
        expect($e['ocorrencias'])->toBe(1);
    }
});

it('ordena multi por ocorrências desc', function () {
    $resultados = [
        ['chave' => 'investigativa_cpf', 'resultado' => [
            'telefones' => [['numero' => '27999990000'], ['numero' => '2733334444']],
        ]],
        ['chave' => 'titular_telefone', 'resultado' => ['telefone' => '27999990000']],
    ];

    $tels = itensMulti(svcCruz()->cruzar($resultados), 'telefone');

    expect($tels[0]['ocorrencias'])->toBe(2); // 27999990000 em 2 fontes vem primeiro
});
