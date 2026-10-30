<?php

use App\Models\CartorioServentia;
use App\Services\Consultas\Cartorio\CatalogoServentias;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Linha completa para o catálogo; cada helper só sobrepõe o que o caso testa. */
function linhaCatalogoServentia(array $sobrepor = []): array
{
    return array_merge([
        'servico' => 'matricula',
        'uf' => 'RJ',
        'municipio' => 'NITERÓI',
        'municipio_slug' => 'niteroi',
        'opcao_cidade' => 'NITERÓI',
        'cidade_base_slug' => 'niteroi',
        'ordinal' => 1,
        'nome' => 'Registro de Imóveis',
        'enderecavel' => true,
        'id_cidade_portal' => 3303302,
        'id_portal' => 1,
        'atende' => true,
        'cns' => null,
        'medido_em' => '2026-10-29',
    ], $sobrepor);
}

/** Oito opções de Niterói com as grafias reais da origem; dois "2º" só se distinguem pelo sufixo. */
function semearServentiasNiteroi(string $servico = 'matricula', string $medidoEm = '2026-10-29'): void
{
    $opcoes = [
        ['NITERÓI - 14º REGISTRO DE IMÓVEIS DA 5º CIRCUNSCRIÇÃO', 14],
        ['NITERÓI - 15º REGISTRO DE IMÓVEIS DA 6º CIRCUNSCRIÇÃO', 15],
        ['NITERÓI - 16º REGISTRO DE IMÓVEIS DA 7º CIRCUNSCRIÇÃO', 16],
        ['NITERÓI - 2º REGISTRO DE IMÓVEIS DA 1º CIRCUNSCRIÇÃO', 2],
        ['NITERÓI - 2º REGISTRO DE IMÓVEIS DA 2° CIRCUNSCRIÇÃO (ANTIGO 6°RGI DE NITERÓI)', 2],
        ['NITERÓI - 4º REGISTRO DE IMÓVEIS (ANTIGO 18°RGI DE NITERÓI)', 4],
        ['NITERÓI - 7º REGISTRO DE IMÓVEIS', 7],
        ['NITERÓI - 9º REGISTRO DE IMÓVEIS DA 3º CIRCUNSCRIÇÃO', 9],
    ];

    foreach ($opcoes as $i => [$opcao, $ordinal]) {
        CartorioServentia::create(linhaCatalogoServentia([
            'servico' => $servico,
            'opcao_cidade' => $opcao,
            'ordinal' => $ordinal,
            'nome' => $ordinal.'º Registro de Imóveis de Niterói',
            'id_portal' => $i + 1,
            'medido_em' => $medidoEm,
        ]));
    }
}

function semearServentiasDourados(): void
{
    foreach ([[1, '062661'], [2, null]] as [$ordinal, $cns]) {
        CartorioServentia::create(linhaCatalogoServentia([
            'uf' => 'MS',
            'municipio' => 'DOURADOS',
            'municipio_slug' => 'dourados',
            'opcao_cidade' => 'DOURADOS',
            'cidade_base_slug' => 'dourados',
            'ordinal' => $ordinal,
            'nome' => $ordinal.'º Ofício de Registro de Imóveis de Dourados',
            'cns' => $cns,
            'id_cidade_portal' => 5003702,
        ]));
    }
}

function semearServentiasSoCertidao(): void
{
    CartorioServentia::create(linhaCatalogoServentia([
        'servico' => 'certidao',
        'uf' => 'MG',
        'municipio' => 'CAETÉ',
        'municipio_slug' => 'caete',
        'opcao_cidade' => 'CAETÉ',
        'cidade_base_slug' => 'caete',
        'ordinal' => null,
        'nome' => 'Serviço de Registro de Imóveis de Caeté-MG',
        'enderecavel' => false,
        'id_cidade_portal' => 3109006,
    ]));
}

it('casa a cidade digitada com acento, caixa e espaço divergentes', function (string $digitado) {
    semearServentiasNiteroi();

    expect(app(CatalogoServentias::class)->porCidade('RJ', $digitado))->toHaveCount(8);
})->with(['niteroi ', 'NITERÓI', ' Niterói']);

it('ordena por ordinal com nulos ao fim e nome como desempate', function () {
    semearServentiasNiteroi();
    CartorioServentia::create(linhaCatalogoServentia([
        'opcao_cidade' => 'NITERÓI - SEM NÚMERO', 'ordinal' => null, 'nome' => 'Sem número', 'enderecavel' => false,
    ]));

    $res = app(CatalogoServentias::class)->porCidade('RJ', 'Niterói');

    expect($res->pluck('ordinal')->all())->toBe([2, 2, 4, 7, 9, 14, 15, 16, null]);
});

it('devolve só o serviço pedido quando a cobertura divergir', function () {
    semearServentiasSoCertidao();
    $catalogo = app(CatalogoServentias::class);

    expect($catalogo->porCidade('MG', 'Caeté', 'matricula'))->toHaveCount(0)
        ->and($catalogo->porCidade('MG', 'Caeté', 'certidao'))->toHaveCount(1)
        ->and($catalogo->porCidade('MG', 'Caeté'))->toHaveCount(1);
});

it('traz os dois serviços quando nenhum é pedido', function () {
    semearServentiasNiteroi('matricula');
    semearServentiasNiteroi('certidao');

    expect(app(CatalogoServentias::class)->porCidade('RJ', 'Niterói'))->toHaveCount(16)
        ->and(app(CatalogoServentias::class)->porCidade('RJ', 'Niterói', 'certidao'))->toHaveCount(8);
});

it('acha por CNS e por termo do nome', function () {
    semearServentiasDourados();
    $catalogo = app(CatalogoServentias::class);

    expect($catalogo->porCns('062661'))->toHaveCount(1)
        ->and($catalogo->porCns('062661')->first()->ordinal)->toBe(1)
        ->and($catalogo->porCns('999999'))->toHaveCount(0)
        ->and($catalogo->porTermo('MS', 'dourados'))->toHaveCount(2)
        ->and($catalogo->porTermo('MS', ' DOURADOS '))->toHaveCount(2)
        ->and($catalogo->porTermo('MS', 'ofício'))->toHaveCount(2)
        ->and($catalogo->porTermo('MS', 'oficio'))->toHaveCount(2)
        ->and($catalogo->porTermo('MS', 'campo grande'))->toHaveCount(0)
        ->and($catalogo->porTermo('RJ', 'dourados'))->toHaveCount(0);
});

it('diz que a UF não foi medida em vez de dizer que não tem serventia', function () {
    expect(app(CatalogoServentias::class)->medidoEm('AC'))->toBeNull()
        ->and(app(CatalogoServentias::class)->porCidade('AC', 'Rio Branco'))->toHaveCount(0);
});

it('informa a medição mais antiga da UF', function () {
    semearServentiasNiteroi('matricula', '2026-10-29');
    CartorioServentia::create(linhaCatalogoServentia([
        'opcao_cidade' => 'SÃO GONÇALO', 'municipio' => 'SÃO GONÇALO', 'municipio_slug' => 'sao-goncalo',
        'cidade_base_slug' => 'sao-goncalo', 'medido_em' => '2026-08-14',
    ]));
    semearServentiasNiteroi('certidao', '2026-01-02');

    $catalogo = app(CatalogoServentias::class);

    expect($catalogo->medidoEm('RJ', 'matricula'))->toBe('2026-08-14')
        ->and($catalogo->medidoEm('RJ', 'certidao'))->toBe('2026-01-02')
        ->and($catalogo->medidoEm('RJ'))->toBe('2026-01-02');
});

it('medidoEmDe devolve a data mais antiga das linhas e nulo quando vazio', function () {
    $catalogo = app(CatalogoServentias::class);
    $a = new CartorioServentia(['medido_em' => '2026-10-29']);
    $b = new CartorioServentia(['medido_em' => '2026-08-14']);

    expect($catalogo->medidoEmDe([$a, $b]))->toBe('2026-08-14')
        ->and($catalogo->medidoEmDe([]))->toBeNull();
});

it('normaliza o slug igual à carga e ao registro de pedidos', function () {
    expect(CatalogoServentias::slug('  São   José '))->toBe('sao-jose')
        ->and(CatalogoServentias::slug('NITERÓI'))->toBe('niteroi');
});
