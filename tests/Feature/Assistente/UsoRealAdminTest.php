<?php

use App\Models\AssistenteConversa;
use App\Models\AssistentePedido;
use App\Models\ConsentLog;
use App\Models\User;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

// 18/11/2026: analytics de cliente real (equipe fora por padrão), autor do pedido, grupo "Clara · uso"
// no console, ficha do usuário com profissão e versão dos termos aceitos.

function usoRealPedido(User $ator, string $texto): AssistentePedido
{
    $conversa = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => 't']);

    return AssistentePedido::create(['conversa_id' => $conversa->id, 'user_id' => $ator->id, 'ator_id' => $ator->id,
        'texto_mascarado' => $texto, 'intencao' => 'consulta', 'created_at' => now()]);
}

it('pedidos mostram quem pediu e deixam a equipe fora por padrao', function () {
    $admin = User::factory()->create(['is_admin' => true, 'name' => 'Admin Testador']);
    $cliente = User::factory()->create(['is_admin' => false, 'name' => 'Cliente Real Omega']);
    usoRealPedido($admin, 'pedido de teste da equipe');
    usoRealPedido($cliente, 'quero a certidao do cliente');

    $this->actingAs($admin)->get('/app/admin/assistente/pedidos')->assertOk()
        ->assertSee('Cliente Real Omega')->assertSee('quero a certidao do cliente')->assertSee('ver conversa')
        ->assertDontSee('pedido de teste da equipe');

    $this->actingAs($admin)->get('/app/admin/assistente/pedidos?equipe=1')->assertOk()
        ->assertSee('pedido de teste da equipe')->assertSee('Equipe incluída');
});

it('conversas deixam a equipe fora por padrao', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $cliente = User::factory()->create(['is_admin' => false]);
    foreach ([[$admin, 'Conversa da equipe Kappa'], [$cliente, 'Conversa do cliente Sigma']] as [$u, $t]) {
        $c = AssistenteConversa::create(['user_id' => $u->id, 'ator_id' => $u->id, 'titulo' => $t]);
        $c->mensagens()->create(['papel' => 'usuario', 'texto' => 'oi']);
    }

    $this->actingAs($admin)->get('/app/admin/assistente/conversas')->assertOk()
        ->assertSee('Conversa do cliente Sigma')->assertDontSee('Conversa da equipe Kappa');
    $this->actingAs($admin)->get('/app/admin/assistente/conversas?equipe=1')->assertOk()
        ->assertSee('Conversa da equipe Kappa');
});

it('console tem grupo proprio da Clara e nao leva atalho para o chat', function () {
    $grupos = AdminNav::grupos();
    expect($grupos['assistente']['filhos'])->toHaveKeys(['assistente-conversas', 'assistente-pedidos'])
        ->and($grupos['sistema']['filhos'])->not->toHaveKey('assistente-pedidos');

    $admin = User::factory()->create(['is_admin' => true]);
    $html = $this->actingAs($admin)->get('/app/admin/assistente/conversas')->assertOk()->getContent();
    $sidebar = substr($html, strpos($html, 'id="sidebar"'));
    expect($sidebar)->toContain('Clara · uso')->not->toContain('href="/app/assistente"');
});

it('ficha do usuario mostra profissao, cadastro e a versao dos termos que a pessoa aceitou', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $pessoa = User::factory()->create(['persona' => 'advogado', 'cpf' => '12345678909', 'terms_version' => '1.1', 'privacy_version' => '1.1']);
    ConsentLog::create(['user_id' => $pessoa->id, 'tipo' => ConsentLog::TIPO_TERMOS, 'acao' => ConsentLog::ACAO_ACEITE,
        'versao' => '1.1', 'ip' => '200.1.2.3', 'created_at' => now()->subDays(3)]);
    config(['legal.terms_version' => '1.2']);

    $label = config('cadastro.personas.advogado.label');
    $this->actingAs($admin)->get("/app/admin/usuarios/{$pessoa->id}")->assertOk()
        ->assertSee('data-ficha-profissao', false)->assertSee($label)
        ->assertSee('123.456.789-09')
        ->assertSee('Termos v1.1')->assertSee('vigente é v1.2: aceita de novo no próximo acesso')
        ->assertSee('IP 200.1.2.3');
});
