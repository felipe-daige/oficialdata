<?php

use App\Models\CartorioServentia;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Linha completa: nenhuma coluna obrigatória fica de fora, para a falha ser só a do que se testa. */
function linhaServentia(array $sobrepor = []): array
{
    return array_merge([
        'servico' => 'matricula',
        'uf' => 'RJ',
        'municipio' => 'NITERÓI',
        'municipio_slug' => 'niteroi',
        'opcao_cidade' => 'NITERÓI - 2º REGISTRO DE IMÓVEIS DA 1º CIRCUNSCRIÇÃO',
        'cidade_base_slug' => 'niteroi',
        'ordinal' => 2,
        'nome' => '2º Registro de Imóveis de Niterói',
        'enderecavel' => true,
        'id_cidade_portal' => 3303302,
        'id_portal' => 11,
        'atende' => true,
        'cns' => '123456',
        'medido_em' => '2026-10-29',
    ], $sobrepor);
}

it('guarda duas serventias de mesmo ordinal quando a opção de cidade difere', function () {
    CartorioServentia::create(linhaServentia());
    CartorioServentia::create(linhaServentia([
        'opcao_cidade' => 'NITERÓI - 2º REGISTRO DE IMÓVEIS DA 2° CIRCUNSCRIÇÃO (ANTIGO 6°RGI DE NITERÓI)',
        'cns' => '654321',
    ]));

    expect(CartorioServentia::count())->toBe(2);
});

it('aceita serventia sem ordinal', function () {
    $linha = CartorioServentia::create(linhaServentia([
        'uf' => 'MG',
        'municipio' => 'CAETÉ',
        'municipio_slug' => 'caete',
        'opcao_cidade' => 'CAETÉ',
        'cidade_base_slug' => 'caete',
        'ordinal' => null,
        'enderecavel' => false,
        'nome' => 'Serviço de Registro de Imóveis de Caeté-MG',
        'id_cidade_portal' => null,
        'id_portal' => null,
        'cns' => null,
    ]))->fresh();

    expect($linha->ordinal)->toBeNull()->and($linha->enderecavel)->toBeFalse();
});

it('recusa a mesma serventia duas vezes no mesmo serviço', function () {
    CartorioServentia::create($linha = linhaServentia());

    expect(fn () => CartorioServentia::create($linha))->toThrow(QueryException::class, 'cartorio_serventias_unica');
});
