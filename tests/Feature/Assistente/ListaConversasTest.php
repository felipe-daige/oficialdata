<?php

use App\Models\AssistenteConversa;
use App\Models\User;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

uses(DatabaseTransactions::class);

function listaAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

/** Conversa do ator com atividade carimbada: `updated_at` é o que ordena a gaveta. */
function listaConversa(User $ator, ?string $titulo, int $minutosAtras, array $extra = []): AssistenteConversa
{
    $c = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => $titulo] + $extra);
    AssistenteConversa::whereKey($c->id)->update(['updated_at' => now()->subMinutes($minutosAtras)]);

    return $c->fresh();
}

beforeEach(function () {
    config(['cache.default' => 'array']);
    Http::preventStrayRequests();
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
});

it('lista 20 por pagina, da mais ativa para a mais antiga, e so as com titulo', function () {
    $ator = listaAtor();
    foreach (range(1, 25) as $i) {
        listaConversa($ator, "Conversa {$i}", 25 - $i);
    }
    $semTitulo = listaConversa($ator, null, 0);

    $r = $this->actingAs($ator)->getJson('/app/assistente/conversas')->assertOk();

    expect($r->json('itens'))->toHaveCount(20)
        ->and(array_column($r->json('itens'), 'titulo'))->toBe(array_map(fn ($i) => "Conversa {$i}", range(25, 6)))
        ->and(array_column($r->json('itens'), 'id'))->not->toContain($semTitulo->id)
        ->and($r->json('proxima_pagina'))->not->toBeNull();

    $segunda = $this->actingAs($ator)->getJson('/app/assistente/conversas?cursor='.$r->json('proxima_pagina'))->assertOk();
    expect($segunda->json('itens'))->toHaveCount(5)
        ->and($segunda->json('proxima_pagina'))->toBeNull();
});

it('esconde a arquivada e marca a corrente', function () {
    $ator = listaAtor();
    $arquivada = listaConversa($ator, 'Arquivada', 5, ['arquivada_em' => now()]);
    $corrente = listaConversa($ator, 'Corrente', 1);
    $encerrada = listaConversa($ator, 'Encerrada', 2, ['encerrada_em' => now()]);

    $itens = collect($this->actingAs($ator)->getJson('/app/assistente/conversas')->assertOk()->json('itens'))
        ->keyBy('id');

    expect($itens)->not->toHaveKey($arquivada->id)
        ->and($itens[$corrente->id]['corrente'])->toBeTrue()
        ->and($itens[$encerrada->id]['corrente'])->toBeFalse();
});

it('nao vaza conversa de outro ator da mesma conta', function () {
    $ator = listaAtor();
    $outro = User::factory()->create();
    $alheia = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $outro->id, 'titulo' => 'Alheia']);
    listaConversa($ator, 'Minha', 1);

    $itens = $this->actingAs($ator)->getJson('/app/assistente/conversas')->assertOk()->json('itens');

    expect(array_column($itens, 'id'))->not->toContain($alheia->id)
        ->and($itens)->toHaveCount(1);
});

it('trata % e _ da busca como texto literal', function () {
    $ator = listaAtor();
    listaConversa($ator, 'Custo 50% do processo', 1);
    listaConversa($ator, 'Movimentacoes da semana', 2);
    listaConversa($ator, 'Prazo A_B', 3);

    $porcento = $this->actingAs($ator)->getJson('/app/assistente/conversas?busca=%25')->assertOk()->json('itens');
    expect(array_column($porcento, 'titulo'))->toBe(['Custo 50% do processo']);

    $sublinhado = $this->actingAs($ator)->getJson('/app/assistente/conversas?busca=A_B')->assertOk()->json('itens');
    expect(array_column($sublinhado, 'titulo'))->toBe(['Prazo A_B']);
});

it('nao repete nem engole item quando uma conversa e tocada durante a paginacao', function () {
    $ator = listaAtor();
    foreach (range(1, 25) as $i) {
        listaConversa($ator, "Conversa {$i}", 25 - $i);
    }

    $primeira = $this->actingAs($ator)->getJson('/app/assistente/conversas')->assertOk();
    $idsPrimeira = array_column($primeira->json('itens'), 'id');

    // A mais antiga recebe mensagem e sobe para o topo entre as duas páginas.
    AssistenteConversa::doAtor($ator->id)->where('titulo', 'Conversa 1')->update(['updated_at' => now()]);

    $segunda = $this->actingAs($ator)->getJson('/app/assistente/conversas?cursor='.$primeira->json('proxima_pagina'))->assertOk();
    $idsSegunda = array_column($segunda->json('itens'), 'id');

    expect(array_intersect($idsPrimeira, $idsSegunda))->toBe([]);
});

it('nega a lista a quem nao e o ator do piloto', function () {
    config(['assistente.aberto_para_todos' => false]); // semântica do piloto (antes da abertura de 21/11/2026)
    $outro = User::factory()->create();

    $this->actingAs($outro)->getJson('/app/assistente/conversas')->assertForbidden();
});
