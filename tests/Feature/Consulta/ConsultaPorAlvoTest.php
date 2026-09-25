<?php

use App\Models\User;
use App\Support\ConsultaPorAlvo;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

// Seed só é necessário para os testes de rota que usam contaComColaborador() (exige o plano
// `profissional`); inofensivo para os 4 testes de gate puro acima, que não tocam SubscriptionPlan.
beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
});

it('fecha para quem nao e admin com a flag desligada', function () {
    config(['consulta_alvo.publico' => false]);
    expect(ConsultaPorAlvo::liberadaPara(User::factory()->create(['is_admin' => false])))->toBeFalse();
});

it('abre para admin com a flag desligada', function () {
    config(['consulta_alvo.publico' => false]);
    expect(ConsultaPorAlvo::liberadaPara(User::factory()->create(['is_admin' => true])))->toBeTrue();
});

it('abre para todos com a flag ligada', function () {
    config(['consulta_alvo.publico' => true]);
    expect(ConsultaPorAlvo::liberadaPara(User::factory()->create(['is_admin' => false])))->toBeTrue();
});

it('fecha para visitante sem usuario', function () {
    config(['consulta_alvo.publico' => true]);
    expect(ConsultaPorAlvo::liberadaPara(null))->toBeFalse();
});

it('admin abre a etapa de alvos', function () {
    config(['consulta_alvo.publico' => false]);
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get('/app/consultas/alvos')
        ->assertOk()
        ->assertSee('Quem você vai consultar?', false)
        ->assertSee('data-limite-relacao="50"', false);
});

it('quem nao e admin volta para a consulta atual', function () {
    config(['consulta_alvo.publico' => false]);
    $user = User::factory()->create(['is_admin' => false]);

    $this->actingAs($user)->get('/app/consultas/alvos')->assertRedirect('/app/consultas');
});

it('colaborador de conta com dono admin nao herda o piloto', function () {
    config(['consulta_alvo.publico' => false]);
    // Helper global de tests/Pest.php: dono + colaborador operador na mesma conta.
    [$dono, $colaborador] = contaComColaborador();
    $dono->forceFill(['is_admin' => true])->save();

    $this->actingAs($colaborador)->get('/app/consultas/alvos')->assertRedirect('/app/consultas');
});
