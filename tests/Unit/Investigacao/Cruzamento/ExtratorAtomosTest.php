<?php

use App\Services\Investigacao\Cruzamento\AtomoFonte;
use App\Services\Investigacao\Cruzamento\ExtratorAtomos;

function tiposDe(array $atomos): array
{
    return array_values(array_unique(array_map(fn (AtomoFonte $a) => $a->tipo, $atomos)));
}

function valoresDoTipo(array $atomos, string $tipo): array
{
    return array_values(array_map(
        fn (AtomoFonte $a) => $a->valor,
        array_filter($atomos, fn (AtomoFonte $a) => $a->tipo === $tipo)
    ));
}

it('extrai endereço, telefone, nome e nascimento sem situação da investigativa_cpf', function () {
    $resultado = [
        'nome' => 'Marcos Almeida',
        'nascimento' => '1985-03-10',
        'status_receita' => 'REGULAR',
        'enderecos' => [
            ['logradouro' => 'Rua Exemplo', 'numero' => '120', 'cep' => '29000-000', 'municipio' => 'Vitória', 'uf' => 'ES'],
        ],
        'telefones' => [
            ['numero' => '27999990000', 'tipo' => 'proprietario'],
            ['numero' => '2733334444', 'tipo' => 'comercial'],
        ],
    ];

    $atomos = (new ExtratorAtomos)->extrair('investigativa_cpf', $resultado);

    expect(tiposDe($atomos))->toContain('endereco', 'telefone', 'nome', 'nascimento')->not->toContain('situacao');
    expect(valoresDoTipo($atomos, 'telefone'))->toHaveCount(2);
    expect(valoresDoTipo($atomos, 'nome'))->toBe(['Marcos Almeida']);
    foreach ($atomos as $a) {
        expect($a->fonte)->toBe('investigativa_cpf');
    }
});

it('extrai átomos dos registros da cadastro_quod', function () {
    $resultado = [
        'nome' => 'Marcos Almeida',
        'data_nascimento' => '1985-03-10',
        'situacao_origem' => 'REGULAR',
        'registros' => [
            ['tipo' => 'Endereço', 'contato' => 'Rua Exemplo, 120 · CEP 29000-000', 'visto_em' => '2025-01-01'],
            ['tipo' => 'Telefone', 'contato' => '(27) 99999-0000', 'visto_em' => '2025-01-01'],
        ],
    ];

    $atomos = (new ExtratorAtomos)->extrair('cadastro_quod', $resultado);

    expect(valoresDoTipo($atomos, 'endereco'))->toHaveCount(1);
    expect(valoresDoTipo($atomos, 'telefone'))->toHaveCount(1);
    expect(valoresDoTipo($atomos, 'nascimento'))->toBe(['1985-03-10']);
    expect(tiposDe($atomos))->not->toContain('situacao');
    expect(valoresDoTipo($atomos, 'nome'))->toBe(['Marcos Almeida']);
});

it('extrai telefone, nome e endereço da titular_telefone', function () {
    $resultado = [
        'telefone' => '27999990000',
        'titular_nome' => 'Marcos Almeida',
        'logradouro' => 'Rua Exemplo',
        'numero' => '120',
        'municipio' => 'Vitória',
        'uf' => 'ES',
        'cep' => '29000-000',
        'endereco' => 'Rua Exemplo, 120 - Vitória/ES',
    ];

    $atomos = (new ExtratorAtomos)->extrair('titular_telefone', $resultado);

    expect(valoresDoTipo($atomos, 'telefone'))->toBe(['27999990000']);
    expect(valoresDoTipo($atomos, 'nome'))->toBe(['Marcos Almeida']);
    expect(valoresDoTipo($atomos, 'endereco'))->toHaveCount(1);
});

it('devolve vazio para fonte desconhecida ou resultado vazio', function () {
    $ext = new ExtratorAtomos;
    expect($ext->extrair('fonte_inexistente', ['nome' => 'x']))->toBe([]);
    expect($ext->extrair('investigativa_cpf', []))->toBe([]);
});
