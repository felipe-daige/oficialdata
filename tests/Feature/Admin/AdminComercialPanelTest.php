<?php

use App\Models\User;
use App\Services\PricingCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('redireciona visitante não autenticado', function () {
    $this->get('/app/admin/comercial')->assertRedirect();
});

it('nega acesso a usuário não-admin (403)', function () {
    $user = User::factory()->create(['is_admin' => false]);

    actingAs($user)->get('/app/admin/comercial')->assertForbidden();
});

it('redireciona o admin de Comercial para Ofertas', function () {
    actingAs(User::factory()->create(['is_admin' => true]))->get('/app/admin/comercial')
        ->assertRedirect(route('app.admin.ofertas'));
});

it('mostra o editor de depósito mínimo na gaveta de parâmetros de Ofertas', function () {
    actingAs(User::factory()->create(['is_admin' => true]))->get(route('app.admin.ofertas'))
        ->assertOk()
        ->assertSee('Parâmetros')
        ->assertSee('Depósito Mínimo')
        ->assertSee('id="parametro-minimum_deposit"', false)
        ->assertSee(route('app.admin.comercial.update', 'minimum_deposit'), false);
});

it('admin grava override e o PricingCatalogService passa a lê-lo', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    actingAs($admin)
        ->post('/app/admin/comercial/minimum_deposit', ['valor' => '120'])
        ->assertRedirect();

    $this->assertDatabaseHas('comercial_parametros', ['chave' => 'minimum_deposit', 'valor' => '120']);
    expect((new PricingCatalogService)->getMinimumDeposit())->toBe(120.00);
});

it('preço per-plano legado não é mais editável pelo painel (404)', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    actingAs($admin)
        ->post('/app/admin/comercial/preco_compliance', ['valor' => '6.00'])
        ->assertNotFound();

    $this->assertDatabaseMissing('comercial_parametros', ['chave' => 'preco_compliance']);
});

it('admin reseta o override e volta ao padrão', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    (new \App\Services\Admin\ComercialParametroService)->definir('minimum_deposit', 90.00, $admin->id);

    actingAs($admin)
        ->post('/app/admin/comercial/minimum_deposit/reset')
        ->assertRedirect();

    $this->assertDatabaseMissing('comercial_parametros', ['chave' => 'minimum_deposit']);
    expect((new PricingCatalogService)->getMinimumDeposit())->toBe(100.00);
});

it('404 para chave fora do registro', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    actingAs($admin)
        ->post('/app/admin/comercial/chave_inexistente', ['valor' => '1'])
        ->assertNotFound();
});

it('valida que o valor é numérico', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    actingAs($admin)
        ->post('/app/admin/comercial/minimum_deposit', ['valor' => 'abc'])
        ->assertSessionHasErrors('valor');
});
