<?php

use App\Models\ConsultaLote;
use App\Models\Investigacao;
use App\Models\User;
use App\Services\Investigacao\DispararBuscaNacionalWeb;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Illuminate\Support\Facades\Http::preventStrayRequests();
    config(['busca_bens.publica' => true, 'rfb.disponivel_forcado' => true]);
});

it('recusa 403 e NÃO dispara para usuário comum', function () {
    User::factory()->create(); // ocupa o id 1 (gate libera o user 1)
    $comum = User::factory()->create(['is_admin' => false]);
    expect($comum->id)->not->toBe(1);
    $inv = Investigacao::create(['user_id' => $comum->id, 'nome' => 'Alvo', 'alvo_documento' => '11144477735']);

    $fake = Mockery::mock(DispararBuscaNacionalWeb::class);
    $fake->shouldNotReceive('disparar');
    app()->instance(DispararBuscaNacionalWeb::class, $fake);

    $this->actingAs($comum)->postJson("/app/investigacao/{$inv->id}/busca-nacional")
        ->assertStatus(403);
});

it('admin dispara uma vez e o lote nasce preso ao quadro', function () {
    User::factory()->create(); // ocupa o id 1
    $admin = User::factory()->create(['is_admin' => true]);
    $inv = Investigacao::create(['user_id' => $admin->id, 'nome' => 'Alvo', 'alvo_documento' => '11144477735']);
    $lote = ConsultaLote::create(['user_id' => $admin->id, 'status' => 'processando', 'total_participantes' => 1]);

    $fake = Mockery::mock(DispararBuscaNacionalWeb::class);
    $fake->shouldReceive('disparar')->once()
        ->with(Mockery::type(User::class), Mockery::on(fn ($r) => $r->attributes->get('consulta_total_confirmado') === 0),
            '11144477735', 'PF', null, Mockery::any(), 'investigacao')
        ->andReturn($lote);
    app()->instance(DispararBuscaNacionalWeb::class, $fake);

    $this->actingAs($admin)->postJson("/app/investigacao/{$inv->id}/busca-nacional", ['total_confirmado' => 0])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('lote_id', $lote->id);
});
