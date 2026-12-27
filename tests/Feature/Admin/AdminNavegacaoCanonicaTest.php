<?php

use App\Models\User;
use App\Support\Admin\MenuAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('exporta os mesmos destinos usados no menu de administração', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    expect(MenuAdmin::destinos())->toBe(array_column(MenuAdmin::itens('consultas'), 'rotulo', 'href'));
});

it('a trilha de consultas abre com Consultas ativa no menu de administração', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->get('/app/admin/consultas/trilha')
        ->assertRedirect(route('app.admin.consultas', ['gaveta' => 'trilha']));
    $this->get(route('app.admin.consultas', ['gaveta' => 'trilha']))->assertOk()
        ->assertSee('href="'.route('app.admin.consultas').'"  aria-current="page"', false);
});

it('aposenta as rotas e o destino da ferramenta temporária TJGO', function () {
    expect(Route::has('app.admin.tjgo'))->toBeFalse()
        ->and(Route::has('app.admin.tjgo.consultar'))->toBeFalse()
        ->and(array_keys(MenuAdmin::destinos()))->not->toContain(url('/app/admin/tjgo-teste'));
});
