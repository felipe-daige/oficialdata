<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

// Sufixo no nome porque helper de teste é função GLOBAL: `alvoParticipante` já existe em
// `Advocacia/CertidoesRegistroTest` com outra assinatura, e duas declarações iguais matam a
// suíte inteira num fatal antes do primeiro teste rodar. Mesma convenção de
// `alvoParticipanteAnalise` em `Advocacia/AnaliseFiscalGatingTest`.
function alvoParticipanteSeletor(User $user, string $documento, string $razao, array $extra = []): Participante
{
    return Participante::create(array_merge([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $documento,
        'razao_social' => $razao,
    ], $extra));
}

/** @return \Illuminate\Support\Collection<int,string> */
function buscarAlvos(User $user, string $termo)
{
    $resp = actingAs($user)->getJson('/app/consulta/nova/participantes?permitir_cpf=1&busca='.urlencode($termo))
        ->assertOk();

    return collect($resp->json('data'))->pluck('razao_social');
}

it('acha com os termos fora de ordem e com palavra faltando', function () {
    $user = User::factory()->create();
    alvoParticipanteSeletor($user, '11111111111111', 'AGRICASE EQUIPAMENTOS AGRICOLAS LTDA');
    alvoParticipanteSeletor($user, '22222222222222', 'PADARIA CENTRAL ME');

    // "frase inteira" nunca casaria: os termos estão fora de ordem e há palavras no meio.
    expect(buscarAlvos($user, 'ltda agricase'))->toEqual(collect(['AGRICASE EQUIPAMENTOS AGRICOLAS LTDA']));
    expect(buscarAlvos($user, 'agricase equipamentos'))->toHaveCount(1);
});

it('acha pessoa física digitando nome e sobrenome fora de ordem', function () {
    $user = User::factory()->create();
    alvoParticipanteSeletor($user, '52998224725', 'JOAO CARLOS DA SILVA', ['tipo_documento' => 'PF']);

    expect(buscarAlvos($user, 'silva joao'))->toHaveCount(1);
});

it('acha por nome fantasia e por município', function () {
    $user = User::factory()->create();
    alvoParticipanteSeletor($user, '33333333333333', 'COMERCIAL XPTO LTDA', [
        'nome_fantasia' => 'MERCADINHO DO ZE',
        'municipio' => 'CAMPINAS',
    ]);
    alvoParticipanteSeletor($user, '44444444444444', 'OUTRA EMPRESA LTDA', ['municipio' => 'SANTOS']);

    expect(buscarAlvos($user, 'mercadinho'))->toEqual(collect(['COMERCIAL XPTO LTDA']));
    expect(buscarAlvos($user, 'xpto campinas'))->toHaveCount(1);
});

it('acha por pedaço do documento, com e sem máscara', function () {
    $user = User::factory()->create();
    alvoParticipanteSeletor($user, '05444853001370', 'AGRICASE EQUIPAMENTOS AGRICOLAS LTDA');

    foreach (['05444853', '05.444.853/0013-70', '0013-70', '853001370'] as $termo) {
        expect(buscarAlvos($user, $termo))->toHaveCount(1, "termo '{$termo}' deveria achar");
    }
});

it('cai na busca aproximada quando a exata não acha nada', function () {
    $user = User::factory()->create();
    alvoParticipanteSeletor($user, '29316596000204', 'INPASA AGROINDUSTRIAL S A');

    $resp = actingAs($user)->getJson('/app/consulta/nova/participantes?busca=inpaza')->assertOk();

    expect($resp->json('data'))->toHaveCount(1)
        ->and($resp->json('busca.aproximada'))->toBeTrue();
});

it('não marca como aproximada a busca que achou de verdade', function () {
    $user = User::factory()->create();
    alvoParticipanteSeletor($user, '29316596000204', 'INPASA AGROINDUSTRIAL S A');

    $resp = actingAs($user)->getJson('/app/consulta/nova/participantes?busca=inpasa')->assertOk();

    expect($resp->json('busca.aproximada'))->toBeFalse();
});

it('não aproxima documento: dígito errado não pode devolver o CNPJ do vizinho', function () {
    $user = User::factory()->create();
    alvoParticipanteSeletor($user, '29316596000204', 'INPASA AGROINDUSTRIAL S A');

    $resp = actingAs($user)->getJson('/app/consulta/nova/participantes?busca=29316596000299')->assertOk();

    expect($resp->json('data'))->toHaveCount(0)
        ->and($resp->json('busca.aproximada'))->toBeFalse();
});

it('põe o casamento exato antes de quem movimenta mais', function () {
    $user = User::factory()->create();
    // Sem movimentação nenhuma, o desempate cai na razão social: "ALFA…" viria antes de "BETA".
    alvoParticipanteSeletor($user, '55555555555555', 'ALFA BETA COMERCIO LTDA');
    alvoParticipanteSeletor($user, '66666666666666', 'BETA');

    expect(buscarAlvos($user, 'beta')->first())->toBe('BETA');
});

it('curinga digitado é literal, não wildcard', function () {
    $user = User::factory()->create();
    alvoParticipanteSeletor($user, '77777777777777', 'EMPRESA NORMAL LTDA');

    expect(buscarAlvos($user, '%'))->toHaveCount(0);
});

it('busca de clientes usa a mesma régua dos participantes', function () {
    $user = User::factory()->create();
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '88888888888888',
        'razao_social' => 'TRANSPORTADORA VELOZ LTDA',
        'nome' => 'TRANSPORTADORA VELOZ LTDA',
        'nome_fantasia' => 'VELOZ CARGAS',
        'municipio' => 'SOROCABA',
        'ativo' => true,
    ]);

    $nomes = fn (string $termo) => collect(
        actingAs($user)->getJson('/app/consulta/nova/clientes?busca='.urlencode($termo))->assertOk()->json('data')
    )->pluck('razao_social');

    expect($nomes('veloz transportadora'))->toHaveCount(1)
        ->and($nomes('cargas'))->toHaveCount(1)
        ->and($nomes('sorocaba'))->toHaveCount(1)
        ->and($nomes('transportdora'))->toHaveCount(1); // aproximada
});

it('distingue cliente exato de participantes apenas aproximados na lista combinada', function () {
    $user = User::factory()->create();
    alvoParticipanteSeletor($user, '99999999999999', 'HIDRARA IMPORTACAO E EXPORTACAO');
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '97551165000193',
        'razao_social' => 'HIDRATOP COMERCIO DE PECAS E SERVICOS HIDRAULICOS LTDA',
        'nome_fantasia' => 'HIDRATOP',
        'ativo' => true,
    ]);

    $participantes = actingAs($user)
        ->getJson('/app/consulta/nova/participantes?permitir_cpf=1&busca=hidratop')
        ->assertOk();
    $clientes = actingAs($user)
        ->getJson('/app/consulta/nova/clientes?busca=hidratop')
        ->assertOk();

    expect($participantes->json('busca.aproximada'))->toBeTrue()
        ->and($participantes->json('data'))->not->toBeEmpty()
        ->and($clientes->json('busca.aproximada'))->toBeFalse()
        ->and($clientes->json('data.0.nome_fantasia'))->toBe('HIDRATOP');
});
