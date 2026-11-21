<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// CPF válido de teste (gerado com DV correto).
const CPF_TESTE_A = '52998224725';
const CPF_TESTE_B = '11144477735';

test('sem cpf o usuario preenche pelo perfil', function () {
    $user = User::factory()->create(['cpf' => null]);

    $this->actingAs($user)->patchJson('/app/perfil', ['name' => 'X', 'cpf' => '529.982.247-25'])->assertOk();

    expect($user->fresh()->cpf)->toBe(CPF_TESTE_A);
});

test('com cpf salvo o perfil recusa trocar', function () {
    $user = User::factory()->create(['cpf' => CPF_TESTE_A]);

    $this->actingAs($user)->patchJson('/app/perfil', ['name' => 'X', 'cpf' => '111.444.777-35'])
        ->assertStatus(422)->assertJsonValidationErrors('cpf');

    expect($user->fresh()->cpf)->toBe(CPF_TESTE_A);
});

test('com cpf salvo o perfil recusa apagar', function () {
    $user = User::factory()->create(['cpf' => CPF_TESTE_A]);

    $this->actingAs($user)->patchJson('/app/perfil', ['name' => 'X', 'cpf' => ''])->assertStatus(422);

    expect($user->fresh()->cpf)->toBe(CPF_TESTE_A);
});

test('reenviar o mesmo cpf com mascara passa', function () {
    $user = User::factory()->create(['cpf' => CPF_TESTE_A]);

    $this->actingAs($user)->patchJson('/app/perfil', ['name' => 'Novo', 'cpf' => '529.982.247-25'])->assertOk();

    expect($user->fresh()->name)->toBe('Novo');
});

test('perfil mostra o cpf travado', function () {
    $this->actingAs(User::factory()->create(['cpf' => CPF_TESTE_A]))->get('/app/perfil')
        ->assertSee('529.982.247-25')
        ->assertSee('data-cpf-travado', false)
        ->assertSee('Para alterar o CPF, fale com o suporte.');
});

test('admin troca o cpf pela ficha com trilha', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $alvo = User::factory()->create(['cpf' => CPF_TESTE_A, 'telefone' => '67999998888']);

    $this->actingAs($admin)->put("/app/admin/usuarios/{$alvo->id}", [
        'name' => $alvo->name, 'sobrenome' => $alvo->sobrenome, 'email' => $alvo->email,
        'telefone' => '67999998888', 'cpf' => '111.444.777-35', 'motivo' => 'CPF digitado errado',
    ])->assertSessionHasNoErrors();

    expect($alvo->fresh()->cpf)->toBe(CPF_TESTE_B);
    expect(json_encode(\App\Models\AdminActionLog::where('target_user_id', $alvo->id)->latest('id')->first()->detalhe))->toContain(CPF_TESTE_B);
});
