<?php

use App\Models\Novidade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('barra quem não é admin', function () {
    $user = User::factory()->create(['is_admin' => false]);

    actingAs($user)->get('/app/admin/novidades')->assertForbidden();
});

it('lista rascunho e publicada para o operador', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    Novidade::create(['titulo' => 'Já no ar', 'resumo' => 'r', 'tipo' => 'novidade', 'publicado_em' => now()]);
    Novidade::create(['titulo' => 'Em rascunho', 'resumo' => 'r', 'tipo' => 'melhoria', 'publicado_em' => null]);

    actingAs($admin)->get('/app/admin/novidades')
        ->assertRedirect(route('app.admin.sistema', ['gaveta' => 'novidades']));
    $this->get(route('app.admin.sistema', ['gaveta' => 'novidades']))->assertOk()
        ->assertSee('Já no ar')
        ->assertSee('Em rascunho')
        ->assertSee('Rascunho');
});

it('nasce rascunho quando o operador não pede publicação', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    actingAs($admin)->post('/app/admin/novidades', [
        'titulo' => 'Busca de bens',
        'resumo' => 'Agrega por bem, não por fonte.',
        'tipo' => 'novidade',
    ])->assertRedirect('/app/admin/novidades');

    $novidade = Novidade::firstOrFail();

    expect($novidade->publicado_em)->toBeNull()
        ->and($novidade->criado_por)->toBe($admin->id);
});

it('publicar e despublicar liga e desliga o item sem apagar o texto', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $novidade = Novidade::create(['titulo' => 'x', 'resumo' => 'y', 'tipo' => 'novidade', 'publicado_em' => null]);

    actingAs($admin)->post("/app/admin/novidades/{$novidade->id}/publicar")->assertRedirect();
    expect($novidade->fresh()->publicada)->toBeTrue();

    actingAs($admin)->post("/app/admin/novidades/{$novidade->id}/publicar")->assertRedirect();
    expect($novidade->fresh()->publicada)->toBeFalse()
        ->and($novidade->fresh()->titulo)->toBe('x');
});

it('recusa tipo fora do vocabulário', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    actingAs($admin)->post('/app/admin/novidades', [
        'titulo' => 't', 'resumo' => 'r', 'tipo' => 'urgente',
    ])->assertSessionHasErrors('tipo');
});

it('exclui a novidade', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $novidade = Novidade::create(['titulo' => 'x', 'resumo' => 'y', 'tipo' => 'novidade']);

    actingAs($admin)->delete("/app/admin/novidades/{$novidade->id}")->assertRedirect();

    expect(Novidade::count())->toBe(0);
});
