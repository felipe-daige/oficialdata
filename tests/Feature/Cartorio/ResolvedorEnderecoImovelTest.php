<?php

use App\Models\CartorioServentia;
use App\Services\Consultas\Cartorio\ResolvedorEnderecoImovel;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Linha completa do catálogo; cada semeadura sobrepõe só o que o caso prova.
 *
 * Nome com prefixo próprio porque helper de Pest é função GLOBAL em toda a suíte: as semeaduras
 * de `CatalogoServentiasTest` (`semearServentias*`) e de `TabelaServentiasTest` (`linhaServentia`)
 * já ocupam os nomes óbvios.
 */
function linhaResolvedorServentia(array $sobrepor = []): array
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

/** Serventia conhecida da base e medida como fora do ar: `atende` e `enderecavel` falsos. */
function semearResolvedorIndisponivel(): void
{
    CartorioServentia::create(linhaResolvedorServentia([
        'uf' => 'SP',
        'municipio' => 'TAQUARITINGA',
        'municipio_slug' => 'taquaritinga',
        'opcao_cidade' => 'TAQUARITINGA',
        'cidade_base_slug' => 'taquaritinga',
        'ordinal' => 1,
        'nome' => '01º RI - TAQUARITINGA - SP',
        'enderecavel' => false,
        'atende' => false,
        'cns' => '000001',
        'id_cidade_portal' => 3553807,
    ]));
}

/** Dourados tem duas serventias endereçáveis; só a 1ª teve o CNS medido. */
function semearResolvedorDourados(): void
{
    foreach ([[1, '062661'], [2, null]] as [$ordinal, $cns]) {
        CartorioServentia::create(linhaResolvedorServentia([
            'uf' => 'MS',
            'municipio' => 'DOURADOS',
            'municipio_slug' => 'dourados',
            'opcao_cidade' => 'DOURADOS',
            'cidade_base_slug' => 'dourados',
            'ordinal' => $ordinal,
            'nome' => sprintf('%02dº RI - DOURADOS - MS', $ordinal),
            'cns' => $cns,
            'id_cidade_portal' => 5003702,
            'id_portal' => $ordinal,
        ]));
    }
}

/**
 * Cidade com uma única serventia endereçável — a condição da precedência 4.
 *
 * Fixture de FORMA, não medição: o snapshot real traz quatro RIs em Lages. O que o caso exige é
 * um município onde não há o que desambiguar.
 */
function semearResolvedorLages(): void
{
    CartorioServentia::create(linhaResolvedorServentia([
        'uf' => 'SC',
        'municipio' => 'LAGES',
        'municipio_slug' => 'lages',
        'opcao_cidade' => 'LAGES',
        'cidade_base_slug' => 'lages',
        'ordinal' => 1,
        'nome' => '01º RI - LAGES - SC',
        'id_cidade_portal' => 4209300,
    ]));
}

/** Oito opções de Niterói com as grafias reais da origem; dois "2º" só se separam pelo sufixo. */
function semearResolvedorNiteroi(): void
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
        CartorioServentia::create(linhaResolvedorServentia([
            'opcao_cidade' => $opcao,
            'ordinal' => $ordinal,
            'nome' => $ordinal.'º Registro de Imóveis de Niterói',
            'id_portal' => $i + 1,
        ]));
    }
}

/** Serventia medida que NÃO publica número de ordem: `ordinal` nulo, nada a endereçar. */
function semearResolvedorCaete(): void
{
    foreach (['matricula', 'certidao'] as $servico) {
        CartorioServentia::create(linhaResolvedorServentia([
            'servico' => $servico,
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
}

it('não toca no alvo que já traz ordinal, mesmo com a base contra', function () {
    semearResolvedorIndisponivel(); // atende=false, enderecavel=false
    $alvo = ['imovel_matricula' => '21916', 'imovel_cartorio' => '1', 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP'];
    expect(app(ResolvedorEnderecoImovel::class)->resolver($alvo, 'matricula'))->toBe($alvo);
});

it('resolve por CNS, por CNM e por cidade de serventia única', function (array $entrada) {
    semearResolvedorDourados();
    semearResolvedorLages();
    $saida = app(ResolvedorEnderecoImovel::class)->resolver($entrada, 'matricula');
    expect($saida['imovel_cartorio'])->toBe('1')->and($saida['imovel_uf'])->toBe('MS')
        ->and($saida['imovel_municipio'])->toBe('DOURADOS');
})->with([
    [['imovel_matricula' => '19097', 'imovel_cns' => '062661']],
    [['imovel_matricula' => '062661.2.0019097-45']],
]);

it('resolve a cidade de serventia única pela grafia medida', function () {
    semearResolvedorLages();
    semearResolvedorDourados();

    $saida = app(ResolvedorEnderecoImovel::class)->resolver(
        ['imovel_matricula' => '4512', 'imovel_municipio' => ' lages ', 'imovel_uf' => 'SC'],
        'matricula',
    );

    expect($saida['imovel_cartorio'])->toBe('1')
        ->and($saida['imovel_municipio'])->toBe('LAGES')
        ->and($saida['imovel_uf'])->toBe('SC')
        ->and($saida['imovel_matricula'])->toBe('4512')
        ->and($saida)->not->toHaveKey('_serventia_indefinida');
});

it('manda a matrícula curta quando o endereçamento veio de CNM', function () {
    semearResolvedorDourados();
    expect(app(ResolvedorEnderecoImovel::class)->resolver(['imovel_matricula' => '062661.2.0019097-45'], 'matricula')['imovel_matricula'])->toBe('19097');
});

it('devolve candidatos distintos pela grafia composta quando a cidade é ambígua', function () {
    semearResolvedorNiteroi();
    $saida = app(ResolvedorEnderecoImovel::class)->resolver(['imovel_matricula' => '1', 'imovel_municipio' => 'Niterói', 'imovel_uf' => 'RJ'], 'matricula');
    expect($saida)->not->toHaveKey('imovel_cartorio');
    $params = array_column($saida['_serventia_indefinida']['candidatos'], 'params_pedido');
    expect($params)->toHaveCount(8)->and(array_unique(array_column($params, 'imovel_municipio')))->toHaveCount(8);
});

it('recusa com motivo sem cobrar', function (array $entrada, string $trecho) {
    semearResolvedorDourados();
    semearResolvedorCaete();
    $saida = app(ResolvedorEnderecoImovel::class)->resolver($entrada, 'matricula');
    expect($saida['_serventia_indefinida']['motivo'])->toContain($trecho);
})->with([
    [['imovel_matricula' => '1', 'imovel_cns' => '999999'], 'CNS'],
    [['imovel_matricula' => '999999.2.0000001-00'], 'CNS'],
    [['imovel_matricula' => '1', 'imovel_municipio' => 'Caeté', 'imovel_uf' => 'MG'], 'não publica número'],
    [['imovel_matricula' => '1', 'imovel_municipio' => 'Fernando Prestes', 'imovel_uf' => 'SP'], 'Pesquisa Prévia'],
]);

it('não reescreve a matrícula do CNM que não achou serventia', function () {
    $saida = app(ResolvedorEnderecoImovel::class)->resolver(['imovel_matricula' => '999999.2.0000001-00'], 'matricula');

    expect($saida['imovel_matricula'])->toBe('999999.2.0000001-00')
        ->and($saida['_serventia_indefinida']['candidatos'])->toBe([])
        ->and($saida)->not->toHaveKey('imovel_cartorio');
});

it('separa o CNS desconhecido da serventia medida como fora do ar', function () {
    semearResolvedorIndisponivel();

    $saida = app(ResolvedorEnderecoImovel::class)->resolver(
        ['imovel_matricula' => '21916', 'imovel_cns' => '000001'],
        'matricula',
    );

    expect($saida['_serventia_indefinida']['motivo'])->toContain('não atende')
        ->and($saida['_serventia_indefinida']['candidatos'][0])->toBe([
            'cns' => '000001',
            'ordinal' => 1,
            'nome' => '01º RI - TAQUARITINGA - SP',
            'municipio' => 'TAQUARITINGA',
            'uf' => 'SP',
            'atende' => false,
            'enderecavel' => false,
            'params_pedido' => null,
        ])
        ->and($saida)->not->toHaveKey('imovel_cartorio');
});

it('não oferece para matrícula a serventia medida só para certidão', function () {
    CartorioServentia::create(linhaResolvedorServentia([
        'servico' => 'certidao',
        'uf' => 'SC',
        'municipio' => 'LAGUNA',
        'municipio_slug' => 'laguna',
        'opcao_cidade' => 'LAGUNA',
        'cidade_base_slug' => 'laguna',
        'nome' => '01º RI - LAGUNA - SC',
        'cns' => '031604',
        'id_cidade_portal' => 4209409,
    ]));
    $resolvedor = app(ResolvedorEnderecoImovel::class);
    $alvo = ['imovel_matricula' => '77', 'imovel_municipio' => 'Laguna', 'imovel_uf' => 'SC'];

    expect($resolvedor->resolver($alvo, 'matricula'))->toHaveKey('_serventia_indefinida')
        ->and($resolvedor->resolver($alvo, 'certidao')['imovel_cartorio'])->toBe('1')
        ->and($resolvedor->resolver(['imovel_matricula' => '77', 'imovel_cns' => '031604'], 'matricula'))
        ->toHaveKey('_serventia_indefinida')
        ->and($resolvedor->resolver(['imovel_matricula' => '77', 'imovel_cns' => '031604'], 'certidao')['imovel_municipio'])
        ->toBe('LAGUNA');
});

it('recusa sem candidatos o alvo que não traz endereçamento nenhum', function () {
    semearResolvedorDourados();

    $saida = app(ResolvedorEnderecoImovel::class)->resolver(
        ['imovel_matricula' => '19097', 'imovel_cns' => '', 'imovel_municipio' => '', 'imovel_uf' => '', 'imovel_cartorio' => ''],
        'matricula',
    );

    expect($saida['_serventia_indefinida']['candidatos'])->toBe([])
        ->and($saida['_serventia_indefinida']['motivo'])->toContain('imovel_cns')
        ->and($saida['imovel_cartorio'])->toBe('');
});
