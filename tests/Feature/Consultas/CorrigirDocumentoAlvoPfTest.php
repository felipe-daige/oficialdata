<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

const CPF_CORRECAO_ANTIGO = '52998224725';
const CPF_CORRECAO_NOVO = '11144477735';

function corrigirCpf(User $user, string $tipo, int $id, string $atual = CPF_CORRECAO_ANTIGO, string $novo = CPF_CORRECAO_NOVO)
{
    return actingAs($user)->postJson('/app/consulta/nova/alvo/corrigir-cpf', [
        'alvo_tipo' => $tipo,
        'alvo_id' => $id,
        'documento_atual' => $atual,
        'novo_documento' => $novo,
        'confirmado' => true,
    ]);
}

function origemModalCpf(): array
{
    return ['fonte' => 'consulta_alvo_avulso', 'criado_em' => now()->toIso8601String()];
}

it('corrige CPF de participante criado no modal antes da primeira consulta', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => donoTeste($user->id),
        'documento' => CPF_CORRECAO_ANTIGO,
        'tipo_documento' => 'PF',
        'razao_social' => 'Pessoa correta',
        'origem_tipo' => 'MANUAL',
        'origem_ref' => origemModalCpf(),
    ]);

    corrigirCpf($user, 'participante', $participante->id)
        ->assertOk()
        ->assertJson([
            'success' => true,
            'documento_anterior' => CPF_CORRECAO_ANTIGO,
            'documento' => CPF_CORRECAO_NOVO,
        ]);

    expect($participante->fresh()->documento)->toBe(CPF_CORRECAO_NOVO);
});

it('corrige CPF de cliente PF criado no modal antes da primeira consulta', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PF',
        'documento' => CPF_CORRECAO_ANTIGO,
        'nome' => 'Pessoa correta',
        'origem_tipo' => 'MANUAL',
        'origem_ref' => origemModalCpf(),
    ]);

    corrigirCpf($user, 'cliente', $cliente->id)->assertOk();

    expect($cliente->fresh()->documento)->toBe(CPF_CORRECAO_NOVO)
        ->and($cliente->fresh()->tipo_pessoa)->toBe('PF');
});

it('recusa correção quando o alvo já possui resultado de consulta', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => donoTeste($user->id),
        'documento' => CPF_CORRECAO_ANTIGO,
        'tipo_documento' => 'PF',
        'razao_social' => 'Pessoa consultada',
        'origem_ref' => origemModalCpf(),
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'fontes_selecionadas' => ['cadastro_pf'],
        'tab_id' => 'cpf-history',
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => 'sucesso',
        'resultado_dados' => [],
    ]);

    corrigirCpf($user, 'participante', $participante->id)
        ->assertStatus(422)
        ->assertJsonValidationErrors('novo_documento');

    expect($participante->fresh()->documento)->toBe(CPF_CORRECAO_ANTIGO);
});

it('recusa CPF inválido, duplicado, origem externa e alvo de outra conta', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => donoTeste($user->id),
        'documento' => CPF_CORRECAO_ANTIGO,
        'tipo_documento' => 'PF',
        'razao_social' => 'Pessoa',
        'origem_ref' => origemModalCpf(),
    ]);

    corrigirCpf($user, 'participante', $participante->id, novo: '52998224700')
        ->assertStatus(422)->assertJsonValidationErrors('novo_documento');

    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PF',
        'documento' => CPF_CORRECAO_NOVO,
        'nome' => 'Já existente',
    ]);
    corrigirCpf($user, 'participante', $participante->id)
        ->assertStatus(422)->assertJsonValidationErrors('novo_documento');

    $participante->update(['origem_ref' => ['fonte' => 'SPED_EFD_FISCAL']]);
    corrigirCpf($user, 'participante', $participante->id, novo: '93541134780')
        ->assertStatus(422)->assertJsonValidationErrors('novo_documento');

    corrigirCpf($outro, 'participante', $participante->id, novo: '93541134780')
        ->assertStatus(422)->assertJsonValidationErrors('alvo_id');

    expect($participante->fresh()->documento)->toBe(CPF_CORRECAO_ANTIGO);
});

it('interface oferece sincronização de nome e correção separada do CPF', function () {
    $js = file_get_contents(public_path('js/consulta-fontes.js'));
    $blade = file_get_contents(resource_path('views/autenticado/consulta/fontes.blade.php'));

    expect($js)->toContain('Também atualizar a ficha deste ')
        ->and($js)->toContain('CPF incorreto? Corrigir cadastro')
        ->and($js)->toContain('/app/consulta/nova/alvo/corrigir-cpf')
        ->and($blade)->toContain('id="modal-corrigir-cpf"')
        ->and($blade)->toContain('O histórico nunca será transferido.');
});
