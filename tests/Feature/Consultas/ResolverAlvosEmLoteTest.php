<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\PrivCpfDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/** DV válidos reutilizados. */
const LOTE_CNPJ_CLIENTE = '11444777000161';
const LOTE_CNPJ_PART = '11222333000181';
const LOTE_CPF_SEM_MATCH = '52998224725';
const LOTE_CNPJ_DV_RUIM = '11444777000162'; // último dígito trocado = DV inválido
const LOTE_CNPJ_MASCARADO = '00000958000105'; // prefixo 00000 (contraparte sem certificado)

function resolverLote(User $user, string $documentos)
{
    return actingAs($user)->postJson('/app/consulta/nova/alvo/resolver-lote', ['documentos' => $documentos]);
}

it('casa a base, separa não encontrados e inválidos, e NÃO cria nada', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => LOTE_CNPJ_CLIENTE, 'tipo_pessoa' => 'PJ',
        'nome' => 'Cliente Gerido', 'ativo' => true,
    ]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => LOTE_CNPJ_PART, 'tipo_documento' => 'PJ',
        'razao_social' => 'Participante SA', 'origem_tipo' => 'MANUAL',
    ]);

    // Separadores misturados + máscaras internas preservadas + duplicata sem máscara do cliente.
    $blob = '11.444.777/0001-61'."\n".'11.222.333/0001-81, '.'529.982.247-25'."\n"
        .'11.444.777/0001-62'."\n".'12345'.' ; '.'00.000.958/0001-05'."\n".LOTE_CNPJ_CLIENTE;

    $res = resolverLote($user, $blob);

    $res->assertOk()->assertJson(['success' => true]);

    // 2 casados (cliente + participante), 1 válido sem match (CPF), 3 inválidos (DV, len, máscara).
    expect($res->json('resumo.encontrados'))->toBe(2)
        ->and($res->json('resumo.nao_encontrados'))->toBe(1)
        ->and($res->json('resumo.invalidos'))->toBe(3);

    $encontrados = collect($res->json('encontrados'));
    expect($encontrados->firstWhere('documento', LOTE_CNPJ_CLIENTE))
        ->toMatchArray(['tipo' => 'cliente', 'id' => $cliente->id, 'tipo_pessoa' => 'PJ'])
        ->and($encontrados->firstWhere('documento', LOTE_CNPJ_PART))
        ->toMatchArray(['tipo' => 'participante', 'id' => $participante->id]);

    // Dedup: cliente duplicado aparece 1 vez só.
    expect($encontrados->where('documento', LOTE_CNPJ_CLIENTE))->toHaveCount(1);

    // O CPF válido sem cadastro vai pra "não encontrados" (pra cadastro manual), não vira alvo.
    expect(collect($res->json('nao_encontrados'))->pluck('documento'))->toContain(LOTE_CPF_SEM_MATCH);

    // Máscara e DV ruim caem em inválidos (motivo pode variar, mas nunca em encontrados/não encontrados).
    $invalidosDocs = collect($res->json('invalidos'))->pluck('documento');
    expect($invalidosDocs)->toContain(LOTE_CNPJ_MASCARADO, LOTE_CNPJ_DV_RUIM);
    expect($encontrados->pluck('documento'))->not->toContain(LOTE_CNPJ_MASCARADO);

    // Invariante: o endpoint em massa NUNCA cria entidade.
    expect(Participante::where('user_id', $user->id)->count())->toBe(1)
        ->and(Cliente::where('user_id', $user->id)->count())->toBe(1);
});

it('devolve os perfis PF encontrados junto com o lote', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => LOTE_CPF_SEM_MATCH,
        'tipo_documento' => 'PF',
        'razao_social' => 'Nome cadastrado',
        'origem_tipo' => 'MANUAL',
    ]);
    $perfil = app(PrivCpfDataService::class);
    $perfil->lembrarIdentidade(LOTE_CPF_SEM_MATCH, [
        'birthdate' => '1990-05-20',
        'nome_mae' => 'Nome da mãe',
    ]);
    $perfil->registrarNomeOficial(LOTE_CPF_SEM_MATCH, 'NOME OFICIAL');

    $res = resolverLote($user, '529.982.247-25');

    $res->assertOk()->assertJsonPath('resumo.encontrados', 1);
    expect($res->json('encontrados.0'))->toMatchArray([
        'tipo' => 'participante',
        'id' => $participante->id,
        'documento' => LOTE_CPF_SEM_MATCH,
        'tipo_pessoa' => 'PF',
        'dados_pf' => [
            'nome' => 'NOME OFICIAL',
            'birthdate' => '1990-05-20',
            'nome_mae' => 'Nome da mãe',
        ],
        'nome_oficial_conhecido' => true,
    ]);
});

it('não vaza base de outro usuário', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    Cliente::create([
        'user_id' => $outro->id, 'documento' => LOTE_CNPJ_CLIENTE, 'tipo_pessoa' => 'PJ',
        'nome' => 'Do Outro', 'ativo' => true,
    ]);

    $res = resolverLote($dono, LOTE_CNPJ_CLIENTE);

    // Documento válido, mas de OUTRO usuário: não casa → não encontrado.
    $res->assertOk();
    expect($res->json('resumo.encontrados'))->toBe(0)
        ->and($res->json('resumo.nao_encontrados'))->toBe(1);
});
