<?php

use App\Actions\Clientes\GarantirEmpresaPropria;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Empresa própria de quem se cadastrou com CPF é a PRÓPRIA pessoa — o nome é o dela, não o do
 * escritório. Caso real (2026-10-02): a conta PF nasceu com "Devecchi Advocacia" como nome do
 * cadastro do CPF da dona; ela não se reconhecia na lista de alvos, e certidão de PF pedida
 * para si mesma sairia em nome do escritório. O nome do escritório vira `nome_fantasia`.
 */
function usuarioPfEscritorio(array $extra = []): User
{
    return User::factory()->create(array_merge([
        'name' => 'Lucia',
        'sobrenome' => 'Devecchi',
        'empresa' => 'Devecchi Advocacia',
        'cnpj' => null,
        'cpf' => '52998224725',
    ], $extra));
}

it('cria a empresa propria PF com o nome da pessoa e o escritorio como fantasia', function () {
    $user = usuarioPfEscritorio();

    $cliente = app(GarantirEmpresaPropria::class)->execute($user);

    expect($cliente->tipo_pessoa)->toBe('PF')
        ->and($cliente->nome)->toBe('Lucia Devecchi')
        ->and($cliente->razao_social)->toBe('Lucia Devecchi')
        ->and($cliente->nome_fantasia)->toBe('Devecchi Advocacia');
});

it('empresa propria PJ continua com o nome da empresa', function () {
    $user = usuarioPfEscritorio(['cnpj' => '11222333000181']);

    $cliente = app(GarantirEmpresaPropria::class)->execute($user);

    expect($cliente->tipo_pessoa)->toBe('PJ')
        ->and($cliente->nome)->toBe('Devecchi Advocacia')
        ->and($cliente->razao_social)->toBe('Devecchi Advocacia');
});

it('o cadastro antigo com CPF grava o nome da pessoa na empresa propria', function () {
    test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/cadastro', [
        'nome' => 'Joana',
        'sobrenome' => 'Prado',
        'email' => 'joana.pf@escritorio.com.br',
        'telefone' => '67991234567',
        'senha' => 'Xk9382mZqp01',
        'senha_confirmation' => 'Xk9382mZqp01',
        'perfil_conta' => 'advogado',
        'empresa' => 'Prado Advocacia',
        'documento' => '52998224725',
        'cpf' => '52998224725',
        'volume_consultas_mes' => 'ate-10',
        'objetivo_inicial' => 'regularidade-propria',
        'terms_aceitos' => '1',
    ])->assertOk();

    $cliente = Cliente::where('documento', '52998224725')->where('is_empresa_propria', true)->firstOrFail();

    expect($cliente->nome)->toBe('Joana Prado')
        ->and($cliente->razao_social)->toBe('Joana Prado')
        ->and($cliente->nome_fantasia)->toBe('Prado Advocacia');
});

it('o comando corrige a PF propria com nome de escritorio so com --aplicar', function () {
    $user = usuarioPfEscritorio();
    $cliente = Cliente::forceCreate([
        'user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725',
        'nome' => 'Devecchi Advocacia', 'razao_social' => 'Devecchi Advocacia', 'is_empresa_propria' => true,
    ]);
    // PF própria cujo CPF NÃO é o do usuário: não se sabe de quem é, não se mexe.
    $outro = usuarioPfEscritorio(['email' => 'outro@x.com', 'cpf' => '11144477735']);
    $alheio = Cliente::forceCreate([
        'user_id' => $outro->id, 'tipo_pessoa' => 'PF', 'documento' => '39053344705',
        'nome' => 'Escritorio X', 'razao_social' => 'Escritorio X', 'is_empresa_propria' => true,
    ]);

    $this->artisan('empresa-propria:corrigir-nome-pf')->assertSuccessful();
    expect($cliente->fresh()->nome)->toBe('Devecchi Advocacia');

    $this->artisan('empresa-propria:corrigir-nome-pf', ['--aplicar' => true])->assertSuccessful();
    $cliente->refresh();
    expect($cliente->nome)->toBe('Lucia Devecchi')
        ->and($cliente->razao_social)->toBe('Lucia Devecchi')
        ->and($cliente->nome_fantasia)->toBe('Devecchi Advocacia')
        ->and($alheio->fresh()->nome)->toBe('Escritorio X');
});

it('o comando nao troca nome que ja e da pessoa, fica o mais completo e sem fantasia', function () {
    $user = usuarioPfEscritorio(['name' => 'Diego', 'sobrenome' => 'Simas', 'empresa' => 'DIEGO DE MAGALHAES SIMAS']);
    $completo = Cliente::forceCreate([
        'user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725',
        'nome' => 'DIEGO DE MAGALHAES SIMAS', 'razao_social' => 'DIEGO DE MAGALHAES SIMAS', 'is_empresa_propria' => true,
    ]);
    $curto = usuarioPfEscritorio(['email' => 'cesar@x.com', 'name' => 'Cesar', 'sobrenome' => 'Pomari', 'cpf' => '11144477735']);
    $abreviado = Cliente::forceCreate([
        'user_id' => $curto->id, 'tipo_pessoa' => 'PF', 'documento' => '11144477735',
        'nome' => 'cesar', 'razao_social' => 'cesar', 'is_empresa_propria' => true,
    ]);

    $this->artisan('empresa-propria:corrigir-nome-pf', ['--aplicar' => true])->assertSuccessful();

    expect($completo->fresh()->nome)->toBe('DIEGO DE MAGALHAES SIMAS')
        ->and($completo->fresh()->nome_fantasia)->toBeNull()
        ->and($abreviado->fresh()->nome)->toBe('Cesar Pomari')
        ->and($abreviado->fresh()->nome_fantasia)->toBeNull();
});
