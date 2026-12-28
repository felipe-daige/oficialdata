<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->titular = User::factory()->create(['is_admin' => true, 'telefone_verificado_em' => null, 'cpf' => '52998224725']);
    $this->actingAs($this->titular);
});

afterEach(fn () => Http::assertNothingSent());

it('usa apenas as confirmações do login e omite aparelhos fora do driver de banco', function () {
    $this->getJson('/app/investigacao/estudio/conta')->assertOk()
        ->assertJsonPath('aparelhos', null)->assertJsonPath('cpf', '52998224725')
        ->assertJsonPath('celular_confirmado', false)->assertJsonMissingPath('cpf_conferido')
        ->assertJsonPath('verificado', $this->titular->hasVerifiedEmail());
});

it('fecha os dados pessoais para fora do piloto', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->getJson('/app/investigacao/estudio/conta')->assertForbidden();
});

it('lista apenas sessões ativas e encerra apenas as outras do titular com senha', function () {
    config(['session.driver' => 'database', 'session.table' => 'sessions']);
    $outra = User::factory()->create();
    $atual = session()->getId();
    $this->withCredentials()->withCookie(config('session.cookie'), $atual);
    foreach ([$atual, 'outro', 'expirado', 'vizinho'] as $id) {
        DB::table('sessions')->insert([
            'id' => $id, 'payload' => 'privado', 'user_id' => $id === 'vizinho' ? $outra->id : $this->titular->id,
            'last_activity' => $id === 'expirado' ? 0 : time(),
        ]);
    }
    $this->getJson('/app/investigacao/estudio/conta')->assertOk()
        ->assertJsonCount(2, 'aparelhos')->assertJsonMissingPath('aparelhos.0.id')->assertDontSee('privado');
    $this->deleteJson('/app/investigacao/estudio/conta/aparelhos')->assertUnprocessable();
    $this->assertDatabaseHas('sessions', ['id' => 'outro']);
    $this->deleteJson('/app/investigacao/estudio/conta/aparelhos', ['current_password' => 'password'])->assertOk();
    $this->assertDatabaseMissing('sessions', ['id' => 'outro']);
    $this->assertDatabaseHas('sessions', ['id' => 'vizinho']);
    $this->assertDatabaseHas('sessions', ['id' => $atual]);
});

it('filtra o extrato do titular sem consultar o gateway', function () {
    $outro = User::factory()->create();
    foreach ([[$this->titular, 100, 'Depósito próprio'], [$this->titular, -20, 'Consulta própria'], [$outro, 90, 'Depósito alheio']] as [$user, $valor, $descricao]) {
        \App\Models\SaldoTransacao::create([
            'user_id' => $user->id, 'amount' => $valor, 'balance_after' => 100,
            'type' => $valor > 0 ? 'purchase' : 'consulta', 'description' => $descricao,
        ]);
    }
    $this->getJson('/app/investigacao/estudio/conta/saldo?mostrar=entradas')->assertOk()
        ->assertJsonCount(1, 'extrato')->assertJsonPath('extrato.0.descricao', 'Depósito próprio');
    $this->getJson('/app/investigacao/estudio/conta/saldo?mostrar=saidas')->assertOk()
        ->assertJsonCount(1, 'extrato')->assertJsonPath('extrato.0.descricao', 'Consulta própria');
});
