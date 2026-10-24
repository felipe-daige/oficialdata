<?php

use App\Models\Processo;
use App\Models\ProcessoColagem;
use App\Models\ProcessoGaveta;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Página e status do acompanhamento do lote colado.
// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md

uses(RefreshDatabase::class);

function colagemHttp(User $dono, string $situacao = ProcessoColagem::RELIGADO, ?ProcessoGaveta $gaveta = null): ProcessoColagem
{
    $gaveta ??= ProcessoGaveta::create(['user_id' => $dono->id, 'nome' => 'Carteira out/26']);
    $p = Processo::create(['user_id' => $dono->id, 'numero_cnj' => '10123456720238260100',
        'numero_formatado' => '1012345-67.2023.8.26.0100', 'monitorado' => true]);
    $gaveta->processos()->attach($p->id, ['created_at' => now()]);

    return ProcessoColagem::create(['user_id' => $dono->id, 'gaveta_id' => $gaveta->id, 'gaveta_nome' => $gaveta->nome,
        'cobrado' => 1.2, 'confirmada_em' => now()->subMinute(), 'itens' => [[
            'numero' => $p->numero_cnj, 'numero_formatado' => $p->numero_formatado, 'tribunal' => 'TJSP',
            'grupo' => 'buscar', 'motivo' => null, 'preco' => 1.2, 'situacao' => $situacao, 'processo_id' => $p->id, 'erro' => null,
        ]]]);
}

test('visitante é barrado', function () {
    $this->getJson('/app/processos/listas/1/status')->assertStatus(401);
    $this->get('/app/processos/listas/1')->assertRedirect();
});

test('dono abre a página e o status', function () {
    $dono = User::factory()->create();
    $c = colagemHttp($dono);

    $this->actingAs($dono)->get('/app/processos/listas/'.$c->id)
        ->assertOk()->assertSee('id="colagem-root"', false)->assertSee('Carteira out/26');
    $this->actingAs($dono)->getJson('/app/processos/listas/'.$c->id.'/status')
        ->assertOk()->assertJsonPath('id', $c->id)->assertJsonPath('estado', 'concluida')->assertJsonCount(1, 'itens');
});

test('membro da mesma conta abre; outra conta recebe 404 nas duas rotas', function () {
    $this->seed(SubscriptionPlanSeeder::class);
    [$dono, $colega] = contaComColaborador(['processos' => true]);
    $c = colagemHttp($dono);
    $outro = User::factory()->create();

    $this->actingAs($colega)->getJson('/app/processos/listas/'.$c->id.'/status')->assertOk();
    $this->actingAs($outro)->get('/app/processos/listas/'.$c->id)->assertNotFound();
    $this->actingAs($outro)->getJson('/app/processos/listas/'.$c->id.'/status')->assertNotFound();
});

test('requisição AJAX devolve só o fragmento, sem layout', function () {
    $dono = User::factory()->create();
    $c = colagemHttp($dono);

    $html = $this->actingAs($dono)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->get('/app/processos/listas/'.$c->id)->assertOk()->getContent();

    expect($html)->toContain('id="colagem-root"')->not->toContain('<html');
});

test('concluída renderiza o botão da gaveta; em andamento não', function () {
    $dono = User::factory()->create();
    $pronta = colagemHttp($dono);
    $url = route('app.processos.acervo', ['gaveta' => $pronta->gaveta_id, 'modo' => 'lista']);

    $this->actingAs($dono)->get('/app/processos/listas/'.$pronta->id)
        ->assertSee('data-colagem-cta>', false)->assertSee('href="'.e($url).'"', false)->assertSee('Abrir a gaveta no acervo');

    $outraGaveta = ProcessoGaveta::create(['user_id' => $dono->id, 'nome' => 'Outra']);
    Processo::query()->delete();
    $andando = colagemHttp($dono, ProcessoColagem::BUSCANDO, $outraGaveta);
    $this->actingAs($dono)->get('/app/processos/listas/'.$andando->id)->assertSee('data-colagem-cta hidden', false);
});

test('gaveta excluída: sem link da gaveta, com aviso', function () {
    $dono = User::factory()->create();
    $c = colagemHttp($dono);
    ProcessoGaveta::query()->delete();

    $this->actingAs($dono)->get('/app/processos/listas/'.$c->id)
        ->assertOk()->assertSee('A gaveta desta lista foi excluída.')->assertDontSee('Abrir a gaveta no acervo');
});

test('a página traz o drawer para colar outra lista', function () {
    $dono = User::factory()->create();
    $c = colagemHttp($dono);

    $this->actingAs($dono)->get('/app/processos/listas/'.$c->id)
        ->assertSee('id="modal-lote-cnj"', false)->assertSee('id="link-lote-cnj"', false);
});
