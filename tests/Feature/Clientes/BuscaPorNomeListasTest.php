<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Busca das listas /app/clientes e /app/participantes. Antes, buscar texto em clientes fazia
 * `documento LIKE '%%'` (o normalizador devolve vazio para nome) e a lista voltava inteira;
 * em participantes, acento, ordem das palavras, nome fantasia e CNPJ com máscara falhavam.
 *
 * Documentos distintos por modelo: participante que duplica cliente é consolidado no cliente.
 */
function buscaListaCenario(string $modelo): array
{
    $user = User::factory()->create();
    $linhas = [
        'joao' => ['documento' => '11222333000181', 'razao_social' => 'JOÃO DA SILVA COMÉRCIO LTDA'],
        'padaria' => ['documento' => '22333444000105', 'razao_social' => 'ALFA ALIMENTOS LTDA', 'nome_fantasia' => 'Padaria Estrela'],
        'outro' => ['documento' => '33444555000110', 'razao_social' => 'BETA TRANSPORTES SA'],
    ];

    $criados = array_map(fn (array $dados) => $modelo === 'cliente'
        ? Cliente::create($dados + ['user_id' => $user->id, 'ativo' => true])
        : Participante::create($dados + ['user_id' => $user->id, 'cliente_id' => donoTeste($user->id)]), $linhas);

    return [$user, $criados];
}

dataset('buscas', [
    'nome sem acento' => ['joao', 'joao'],
    'palavras fora de ordem' => ['silva joao', 'joao'],
    'nome fantasia' => ['estrela', 'padaria'],
    'CNPJ com máscara' => ['22.333.444/0001-05', 'padaria'],
    'erro de digitação' => ['transpotres', 'outro'],
]);

it('filtra a lista de clientes pelo nome', function (string $busca, string $esperado) {
    [$user, $clientes] = buscaListaCenario('cliente');

    $ids = actingAs($user)
        ->getJson('/app/clientes/todos-ids?busca='.urlencode($busca))
        ->assertOk()
        ->json('ids');

    expect($ids)->toBe([$clientes[$esperado]->id]);
})->with('buscas');

it('filtra a lista de participantes pelo nome', function (string $busca, string $esperado) {
    [$user, $participantes] = buscaListaCenario('participante');

    $ids = actingAs($user)
        ->getJson('/app/participantes/todos-ids?busca='.urlencode($busca))
        ->assertOk()
        ->json('ids');

    expect($ids)->toBe([$participantes[$esperado]->id]);
})->with('buscas');

it('a tela de clientes mostra só quem casa com o nome', function (string $ordem) {
    [$user] = buscaListaCenario('cliente');

    actingAs($user)
        ->withHeader('X-Requested-With', 'XMLHttpRequest')
        ->get('/app/clientes?busca=joao&ordem='.$ordem)
        ->assertOk()
        ->assertSee('JOÃO DA SILVA')
        ->assertDontSee('BETA TRANSPORTES')
        ->assertDontSee('ALFA ALIMENTOS');
})->with(['recentes', 'nome', 'movimentacao']);

it('a tela de participantes mostra só quem casa com o nome', function (string $ordem) {
    [$user] = buscaListaCenario('participante');

    actingAs($user)
        ->withHeader('X-Requested-With', 'XMLHttpRequest')
        ->get('/app/participantes?busca=estrela&ordem='.$ordem)
        ->assertOk()
        ->assertSee('ALFA ALIMENTOS')
        ->assertDontSee('BETA TRANSPORTES')
        ->assertDontSee('JOÃO DA SILVA');
})->with(['recentes', 'nome', 'movimentacao']);
