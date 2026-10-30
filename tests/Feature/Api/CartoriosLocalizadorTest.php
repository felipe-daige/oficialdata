<?php

use App\Models\CartorioServentia;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * `GET /v1/cartorios` — o localizador gratuito de serventias. Lê só a tabela já carregada; o que
 * estes testes protegem é que o endpoint devolva o endereço EXATO do pedido (a grafia composta de
 * `opcao_cidade` é o que separa os dois "2º RI" de Niterói) e que jamais cobre.
 */

/** Conta com token de UMA fonte qualquer: o localizador não exige escopo, só autenticação. */
function contaCartorios(array $escopos = ['consultas:pesquisa-previa-bens']): string
{
    $owner = User::factory()->create(['empresa' => 'Conta Localizador']);
    assinarPlanoTeste($owner, 'profissional');
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    return app(TokenApiService::class)->emitir($conta, $owner, 'ERP', $escopos)['texto'];
}

function semearCartoriosNiteroi(): void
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
        CartorioServentia::create(linhaApiServentia([
            'opcao_cidade' => $opcao,
            'ordinal' => $ordinal,
            'nome' => $ordinal.'º Registro de Imóveis de Niterói',
            'id_portal' => $i + 1,
        ]));
    }
}

function semearCartoriosDourados(): void
{
    foreach ([[1, '062661'], [2, null]] as [$ordinal, $cns]) {
        CartorioServentia::create(linhaApiServentia([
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

function semearCartoriosCaete(): void
{
    CartorioServentia::create(linhaApiServentia([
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

function linhaApiServentia(array $sobrepor = []): array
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

it('exige token como qualquer rota /v1', function () {
    $this->getJson('/v1/cartorios?uf=RJ&municipio=Niterói')->assertStatus(401);
});

it('lista as oito de Niterói com params_pedido distintos e sem cobrar', function () {
    semearCartoriosNiteroi();
    $texto = contaCartorios();

    $r = $this->withToken($texto)->getJson('/v1/cartorios?uf=RJ&municipio=niteroi');

    $r->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonCount(8, 'data.0.cartorios')
        ->assertJsonPath('header.billable', false)
        ->assertJsonPath('data.0.medido_em', '2026-10-29');

    $pedidos = collect($r->json('data.0.cartorios'))->pluck('params_pedido.imovel_municipio');
    expect($pedidos->unique())->toHaveCount(8);
    expect($r->json('data.0.cartorios.0.params_pedido'))->toHaveKeys(['imovel_cartorio', 'imovel_municipio', 'imovel_uf']);
    expect(SaldoTransacao::count())->toBe(0);
});

it('acha por CNS e por CNM', function () {
    semearCartoriosDourados();
    $texto = contaCartorios();

    $this->withToken($texto)->getJson('/v1/cartorios?cns=062661')
        ->assertOk()->assertJsonCount(1, 'data.0.cartorios')
        ->assertJsonPath('data.0.cartorios.0.cns', '062661')
        ->assertJsonPath('data.0.cartorios.0.params_pedido.imovel_cartorio', '1');

    $this->withToken($texto)->getJson('/v1/cartorios?matricula=062661.2.0019097-45')
        ->assertOk()->assertJsonCount(1, 'data.0.cartorios')
        ->assertJsonPath('data.0.cartorios.0.cns', '062661');

    // CNS-shaped (6 dígitos) também não é CNM: nunca se consulta como CNS.
    $this->withToken($texto)->getJson('/v1/cartorios?matricula=062661')->assertStatus(422);

    // Número de matrícula puro não é chave de busca: recusa em vez de tratá-lo como CNS.
    $this->withToken($texto)->getJson('/v1/cartorios?matricula=19097')->assertStatus(422);
});

it('devolve lista vazia com medido_em nulo quando a UF não foi medida', function () {
    $texto = contaCartorios();

    $this->withToken($texto)->getJson('/v1/cartorios?uf=AC&municipio=Rio Branco')
        ->assertOk()
        ->assertJsonCount(0, 'data.0.cartorios')
        ->assertJsonPath('data.0.medido_em', null);
});

it('entrega serventia sem ordinal com motivo e sem params_pedido', function () {
    semearCartoriosCaete();
    $texto = contaCartorios();

    $r = $this->withToken($texto)->getJson('/v1/cartorios?uf=MG&municipio=Caeté&servico=certidao');

    $r->assertOk()
        ->assertJsonPath('data.0.cartorios.0.params_pedido', null)
        ->assertJsonPath('data.0.cartorios.0.enderecavel', false);
    expect($r->json('data.0.cartorios.0.motivo'))->toBeString()->not->toBe('');
});

it('recusa pedido sem critério, sem UF e com serviço inválido', function () {
    $texto = contaCartorios();

    $this->withToken($texto)->getJson('/v1/cartorios')->assertStatus(422);
    $this->withToken($texto)->getJson('/v1/cartorios?municipio=Niterói')->assertStatus(422);
    $this->withToken($texto)->getJson('/v1/cartorios?uf=RJ&municipio=Niterói&servico=xyz')->assertStatus(422);
});

it('não entrega params_pedido para serventia que não atende, com motivo próprio', function () {
    CartorioServentia::create(linhaApiServentia([
        'uf' => 'MS', 'municipio' => 'DOURADOS', 'municipio_slug' => 'dourados', 'opcao_cidade' => 'DOURADOS',
        'cidade_base_slug' => 'dourados', 'ordinal' => 3, 'atende' => false, 'enderecavel' => true,
        'nome' => '3º Ofício de Registro de Imóveis de Dourados',
    ]));
    $texto = contaCartorios();

    $r = $this->withToken($texto)->getJson('/v1/cartorios?uf=MS&municipio=Dourados');

    $r->assertOk()->assertJsonPath('data.0.cartorios.0.params_pedido', null)
        ->assertJsonPath('data.0.cartorios.0.atende', false);
    expect($r->json('data.0.cartorios.0.motivo'))->toContain('não atende');
});

it('CNS sem achado avisa que o CNS é desconhecido, sem ecoar uf', function () {
    $texto = contaCartorios();

    $r = $this->withToken($texto)->getJson('/v1/cartorios?cns=999999&uf=RJ');

    $r->assertOk()->assertJsonCount(0, 'data.0.cartorios')->assertJsonPath('data.0.medido_em', null);
    expect($r->json('data.0.aviso'))->toContain('CNS')->and($r->json('data.0'))->not->toHaveKey('uf');
});
