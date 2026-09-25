<?php

use App\Models\AccountMember;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake(['*' => Http::response('')]);
    $this->temporaryUser = User::factory()->create(['password' => 'InicialTeste123']);
    $this->temporaryUser->forceFill(['password_change_required' => true])->save();
    Route::middleware(['web', 'auth', \App\Http\Middleware\RequirePasswordChange::class])
        ->get('/teste-senha-protegido', fn () => response('liberado'));
});

it('direciona o login para a troca mesmo com destino intended', function () {
    $this->withSession(['url.intended' => '/app/dashboard'])
        ->post('/login', ['email' => $this->temporaryUser->email, 'password' => 'InicialTeste123'])
        ->assertRedirect(route('password.initial.show'));
    $this->assertAuthenticatedAs($this->temporaryUser);
});

it('direciona o login AJAX para a troca', function () {
    $this->withHeader('X-Requested-With', 'XMLHttpRequest')->postJson('/login', [
        'email' => $this->temporaryUser->email, 'password' => 'InicialTeste123',
    ])->assertOk()->assertJsonPath('redirect', route('password.initial.show'));
});

it('bloqueia paginas e escrita do app antes da troca', function () {
    $user = $this->temporaryUser;
    $this->actingAs($user)->get('/app/dashboard')->assertRedirect(route('password.initial.show'));
    $this->getJson('/app/dashboard')->assertForbidden()->assertJsonPath('redirect', route('password.initial.show'));
    $this->patchJson('/app/perfil', ['name' => 'Não gravar'])->assertForbidden();
    expect($user->fresh()->name)->toBe($user->name);
});

it('mostra o formulario antes do aceite dos termos e exige autenticacao', function () {
    $this->get('/trocar-senha-inicial')->assertRedirect('/login');
    $this->temporaryUser->forceFill(['terms_version' => null, 'privacy_version' => null])->save();
    $this->actingAs($this->temporaryUser)->get('/trocar-senha-inicial')->assertOk()
        ->assertSee('Defina sua senha')->assertSee('name="current_password"', false)
        ->assertDontSee('InicialTeste123');
});

it('recusa a mesma senha, senha atual errada e confirmacao divergente', function ($current, $password, $confirmation, $field) {
    $this->actingAs($this->temporaryUser)->postJson('/trocar-senha-inicial', [
        'current_password' => $current, 'password' => $password, 'password_confirmation' => $confirmation,
    ])->assertUnprocessable()->assertJsonValidationErrors($field);
    expect($this->temporaryUser->fresh()->password_change_required)->toBeTrue();
})->with([
    ['InicialTeste123', 'InicialTeste123', 'InicialTeste123', 'password'],
    ['Errada123', 'NovaEscolha456', 'NovaEscolha456', 'current_password'],
    ['InicialTeste123', 'NovaEscolha456', 'Diferente789', 'password'],
]);

it('troca a senha e libera o app, revogando tokens e registrando o ator', function () {
    $user = $this->temporaryUser;
    app(AccountService::class)->ensureForOwner($user);
    Password::createToken($user);
    $oldRemember = $user->remember_token;
    $this->actingAs($user)->postJson('/trocar-senha-inicial', [
        'current_password' => 'InicialTeste123', 'password' => 'NovaEscolha456', 'password_confirmation' => 'NovaEscolha456',
    ])->assertOk()->assertJsonPath('success', true);
    $fresh = $user->fresh();
    expect($fresh->password_change_required)->toBeFalse()
        ->and(Hash::check('NovaEscolha456', $fresh->password))->toBeTrue()
        ->and(Hash::check('InicialTeste123', $fresh->password))->toBeFalse()
        ->and($fresh->remember_token)->not->toBe($oldRemember);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    $this->assertDatabaseHas('account_activity_logs', ['actor_user_id' => $user->id, 'acao' => 'senha_inicial_alterada']);
    $this->actingAs($fresh)->get('/teste-senha-protegido')->assertOk();
});

it('revoga outras sessoes ao trocar senha', function () {
    $user = $this->temporaryUser;
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'outra-sessao-inicial', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $this->actingAs($user)->post('/trocar-senha-inicial', [
        'current_password' => 'InicialTeste123', 'password' => 'NovaEscolha456', 'password_confirmation' => 'NovaEscolha456',
    ])->assertRedirect();
    $this->assertDatabaseMissing('sessions', ['id' => 'outra-sessao-inicial']);
});

it('troca a senha do membro sem alterar o dono ou outros membros', function () {
    $owner = User::factory()->create(['password' => 'SenhaDono456']);
    $account = app(AccountService::class)->ensureForOwner($owner)->account;
    AccountMember::create(['account_id' => $account->id, 'user_id' => $this->temporaryUser->id, 'papel' => 'leitura', 'permissoes' => array_fill_keys(AccountMember::MODULOS, false)]);
    $this->actingAs($this->temporaryUser)->postJson('/trocar-senha-inicial', [
        'current_password' => 'InicialTeste123', 'password' => 'NovaEscolha456', 'password_confirmation' => 'NovaEscolha456',
    ])->assertOk();
    expect(Hash::check('SenhaDono456', $owner->fresh()->password))->toBeTrue()
        ->and($this->temporaryUser->fresh()->password_change_required)->toBeFalse();
});

it('nao permite a troca por impersonacao nem a remocao da flag por fill', function () {
    $this->temporaryUser->fill(['password_change_required' => false])->save();
    expect($this->temporaryUser->fresh()->password_change_required)->toBeTrue();
    $this->actingAs($this->temporaryUser)->withSession(['impersonator_id' => 1])
        ->postJson('/trocar-senha-inicial', [
            'current_password' => 'InicialTeste123', 'password' => 'NovaEscolha456', 'password_confirmation' => 'NovaEscolha456',
        ])->assertForbidden();
    expect($this->temporaryUser->fresh()->password_change_required)->toBeTrue();
});

it('preserva o acesso de quem nao tem troca pendente', function () {
    $user = User::factory()->create();
    expect($user->fresh()->password_change_required)->toBeFalse();
    $this->actingAs($user)->get('/teste-senha-protegido')->assertOk();
    $this->get('/trocar-senha-inicial')->assertRedirect();
});
