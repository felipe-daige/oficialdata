<?php

use App\Models\AccountMember;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Support\PendenciasCadastro;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('sinaliza dados ausentes e inválidos sem exigir CNPJ ou OAB opcionais', function () {
    $usuario = new User(['name' => ' ', 'sobrenome' => '', 'telefone' => '55199980929', 'cpf' => '11111111111']);
    expect(array_keys(PendenciasCadastro::paraUsuario($usuario)))->toBe(['name', 'sobrenome', 'telefone', 'cpf']);
    $usuario->fill(['name' => 'Maria', 'sobrenome' => 'Silva', 'telefone' => '11912345678', 'cpf' => '12345678909']);
    expect(PendenciasCadastro::paraUsuario($usuario))->toBe([]);
});

it('mostra o aviso nos dois headers e permite completar os dados pelo perfil', function () {
    // Celular válido: sem ele a conta para antes, em `/app/verificar-contato` (`ExigeVerificacaoContato`),
    // e o perfil nem abre. O aviso do perfil cobre o que sobra.
    $usuario = User::factory()->create(['sobrenome' => '', 'telefone' => '11912345678', 'cpf' => null]);
    $html = $this->actingAs($usuario)->get('/app/perfil')->assertOk()->getContent();
    expect(substr_count($html, 'data-aviso-cadastro'))->toBe(2)
        ->and($html)->toContain('Completar dados', 'Sobrenome, CPF', 'completar=1');

    $this->patchJson('/app/perfil', ['name' => 'Maria', 'sobrenome' => 'Silva', 'telefone' => '11912345678', 'cpf' => '12345678909'], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJsonPath('pendencias_cadastro', []);
    expect(PendenciasCadastro::paraUsuario($usuario->fresh()))->toBe([]);
    $html = $this->get('/app/perfil')->assertOk()->getContent();
    expect(substr_count($html, 'data-aviso-cadastro  hidden'))->toBe(2);
});

it('preserva pendências após uma correção parcial e recusa telefone inválido', function () {
    $usuario = User::factory()->create(['cpf' => null, 'telefone' => '11912345678']);
    $this->actingAs($usuario)->patchJson('/app/perfil', ['name' => 'Maria', 'telefone' => '11987654321'], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJsonPath('pendencias_cadastro.cpf', 'CPF');
    $this->patchJson('/app/perfil', ['name' => 'Maria', 'telefone' => '55199980929'])
        ->assertUnprocessable()->assertJsonValidationErrors('telefone');
});

it('avisa e atualiza o colaborador sem alterar o dono da conta', function () {
    $owner = User::factory()->create(['cpf' => '12345678909']);
    $membership = app(AccountService::class)->ensureForOwner($owner);
    $reader = User::factory()->create(['cpf' => null]);
    AccountMember::create(['account_id' => $membership->account_id, 'user_id' => $reader->id, 'papel' => AccountMember::PAPEL_LEITURA, 'permissoes' => [], 'entrou_em' => now()]);

    $this->actingAs($reader)->get('/app/perfil')->assertOk()
        ->assertSee('id="form-perfil"', false)
        ->assertDontSee('Ver assinatura, consumo e saldo');
    $this->actingAs($reader)->get('/app/conta/resumo-plano')->assertOk()->assertSee('&quot;cpf&quot;', false);
    $this->patchJson('/app/perfil', ['name' => 'Colaborador', 'cpf' => '12345678909'], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJsonPath('pendencias_cadastro', []);
    $this->postJson('/app/cliente/novo', [])->assertForbidden();
    expect($reader->fresh()->name)->toBe('Colaborador')->and($owner->fresh()->name)->toBe('Usuário');
    $owner->update(['cpf' => null]);
    $this->get('/app/conta/resumo-plano')->assertOk()->assertSee('data-cadastro-pendencias="[]"', false);
});
