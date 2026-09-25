<?php

use App\Models\Cliente;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\User;
use App\Services\PrivCpfDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function quadroParaFicha(User $user, string $documento): Investigacao
{
    return Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Quadro',
        'alvo_tipo' => Investigacao::ALVO_DOCUMENTO,
        'alvo_documento' => $documento,
        'finalidade_lgpd' => 'Localização patrimonial para cumprimento de sentença',
    ]);
}

it('edita só os campos enviados e preserva o resto da ficha', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $quadro = quadroParaFicha($user, '11222333000181');
    $cliente = Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'ACME LTDA', 'nome' => 'ACME LTDA', 'municipio' => 'CAMPINAS',
        'qsa' => [['nome' => 'Fulano']], 'capital_social' => 1000, 'regime_tributario' => 'Simples Nacional',
    ]);

    $this->actingAs($user)->postJson("/app/investigacao/{$quadro->id}/ficha", [
        'documento' => '11.222.333/0001-81',
        'telefone' => '(19) 3333-4444',
        'email' => 'contato@acme.com.br',
    ])->assertOk()->assertJsonPath('success', true);

    $cliente->refresh();
    expect($cliente->telefone)->toBe('(19) 3333-4444')
        ->and($cliente->email)->toBe('contato@acme.com.br')
        ->and($cliente->razao_social)->toBe('ACME LTDA')
        ->and($cliente->municipio)->toBe('CAMPINAS')
        ->and($cliente->qsa)->toHaveCount(1)
        ->and((float) $cliente->capital_social)->toBe(1000.0)
        ->and($cliente->regime_tributario)->toBe('Simples Nacional');
});

it('troca o nome da ficha e tira o aviso de nome substituído', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $quadro = quadroParaFicha($user, '11222333000181');
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11222333000181',
        'razao_social' => 'ACME LTDA',
        'origem_ref' => ['fonte' => 'manual', 'nome_substituido' => ['informado' => 'X', 'oficial' => 'ACME LTDA']],
    ]);

    $this->actingAs($user)->postJson("/app/investigacao/{$quadro->id}/ficha", [
        'documento' => '11222333000181',
        'nome' => 'ACME COMERCIO LTDA',
    ])->assertOk()->assertJsonPath('nome', 'ACME COMERCIO LTDA');

    expect($p->fresh()->razao_social)->toBe('ACME COMERCIO LTDA')
        ->and($p->fresh()->origem_ref)->toBe(['fonte' => 'manual']);
});

it('PF: nome vai para a ficha; nascimento e mãe vão para o perfil do CPF', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $quadro = quadroParaFicha($user, '52998224725');
    $c = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Gabriel']);

    $this->actingAs($user)->postJson("/app/investigacao/{$quadro->id}/ficha", [
        'documento' => '52998224725',
        'nome' => 'Gabriel Lucas Brunhani Fagundes',
        'birthdate' => '1995-10-27',
        'nome_mae' => 'Maria Alice Brunhani Fagundes',
        'uf_nascimento' => 'SP',
    ])->assertOk();

    $perfil = app(PrivCpfDataService::class)->identidadeConhecida('52998224725');
    expect($c->fresh()->nome)->toBe('Gabriel Lucas Brunhani Fagundes')
        ->and($perfil['nome'])->toBe('Gabriel Lucas Brunhani Fagundes')
        ->and($perfil['birthdate'])->toBe('1995-10-27')
        ->and($perfil['nome_mae'])->toBe('Maria Alice Brunhani Fagundes')
        ->and($perfil['uf_nascimento'])->toBe('SP');
});

it('documento sem ficha na conta pede para guardar antes', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $quadro = quadroParaFicha($user, '11222333000181');

    $this->actingAs($user)->postJson("/app/investigacao/{$quadro->id}/ficha", [
        'documento' => '11222333000181',
        'telefone' => '1133334444',
    ])->assertStatus(422);
});

it('nunca edita ficha de outra conta, nem por quadro alheio', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $outro = User::factory()->create(['is_admin' => true]);
    $quadroAlheio = quadroParaFicha($outro, '11222333000181');
    $alheia = Participante::create([
        'cliente_id' => donoTeste($outro->id), 'user_id' => $outro->id,
        'documento' => '11222333000181', 'razao_social' => 'ACME LTDA',
    ]);

    $this->actingAs($user)->postJson("/app/investigacao/{$quadroAlheio->id}/ficha", [
        'documento' => '11222333000181',
        'nome' => 'INVADIDO',
    ])->assertNotFound();

    $meuQuadro = quadroParaFicha($user, '11222333000181');
    $this->actingAs($user)->postJson("/app/investigacao/{$meuQuadro->id}/ficha", [
        'documento' => '11222333000181',
        'nome' => 'INVADIDO',
    ])->assertStatus(422);

    expect($alheia->fresh()->razao_social)->toBe('ACME LTDA');
});

it('recusa UF inexistente e e-mail inválido', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $quadro = quadroParaFicha($user, '11222333000181');
    Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'razao_social' => 'ACME LTDA']);

    $this->actingAs($user)->postJson("/app/investigacao/{$quadro->id}/ficha", [
        'documento' => '11222333000181',
        'uf' => 'XX',
        'email' => 'nao-e-email',
    ])->assertStatus(422)->assertJsonValidationErrors(['uf', 'email']);
});

it('o painel Informações entrega a ficha editável quando o documento está no cadastro', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $quadro = quadroParaFicha($user, '11222333000181');
    Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'ACME LTDA', 'telefone' => '1133334444', 'uf' => 'SP',
    ]);

    $this->actingAs($user)->getJson("/app/investigacao/{$quadro->id}/informacoes?documento=11222333000181")
        ->assertOk()
        ->assertJsonPath('ficha_editavel.nome', 'ACME LTDA')
        ->assertJsonPath('ficha_editavel.telefone', '1133334444')
        ->assertJsonPath('ficha_editavel.uf', 'SP')
        ->assertJsonPath('ficha_editavel.pf', false)
        ->assertJsonPath('ficha_editavel.tem_email', true);

    $this->actingAs($user)->getJson("/app/investigacao/{$quadro->id}/informacoes?documento=52998224725")
        ->assertOk()
        ->assertJsonPath('ficha_editavel', null);
});

it('as reticências do card levam à ficha, e a ficha vem antes das relações no quadro', function () {
    $js = file_get_contents(public_path('js/investigacao.js'));

    expect($js)->toContain('data-inv-menu="ficha">Editar ficha do cadastro')
        ->and(strpos($js, 'data-inv-ficha-slot hidden'))->toBeLessThan(strpos($js, "grupoDetalhe('Relações no quadro'"));
});
