<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Support\PapelParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * A saída do CPF que a `busca_cpf_por_nome` DESCOBRE: guardar a pessoa no cadastro.
 *
 * O que estes testes vigiam não é o CRUD — é o par de guards que torna a porta defensável: o
 * documento tem de ter saído DAQUELA consulta, e a finalidade de LGPD é a que o LOTE declarou.
 * Sem o primeiro, a rota vira cadastrador genérico que empresta a declaração de um lote qualquer;
 * sem o segundo, o cadastro de um terceiro nasce sem base legal nenhuma.
 */
const CPF_DESCOBERTO = '52998224725';
const CPF_OUTRO = '11144477735';

function loteComBuscaPorNome(User $user, array $candidatos, ?string $finalidade = 'Diligência de parte em execução fiscal'): ConsultaResultado
{
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '00000000000191',
        'razao_social' => 'Empresa investigada',
        'is_empresa_propria' => true,
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1.00,
        'sensivel_finalidade' => $finalidade,
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'resultado_dados' => [
            'busca_cpf_por_nome' => [
                'status' => 'Positiva',
                'total_registros' => count($candidatos),
                'candidatos' => $candidatos,
            ],
        ],
    ]);
}

function guardar(User $user, ConsultaResultado $resultado, array $corpo)
{
    return actingAs($user)->postJson("/app/consulta/resultado/{$resultado->id}/guardar-documento", $corpo);
}

it('guarda como participante do cliente do alvo o CPF que a consulta devolveu', function () {
    $user = User::factory()->create();
    $resultado = loteComBuscaPorNome($user, [
        ['cpf' => CPF_DESCOBERTO, 'nome' => 'MARIA DE SOUZA', 'nascimento' => '1980-03-04'],
    ]);

    guardar($user, $resultado, [
        'documento' => CPF_DESCOBERTO,
        'nome' => 'MARIA DE SOUZA',
        'associacao' => 'cliente',
        'cliente_id' => $resultado->cliente_id,
    ])->assertOk()->assertJson(['success' => true, 'status' => 'criado', 'tipo' => 'participante']);

    $criado = Participante::where('user_id', $user->id)->where('documento', CPF_DESCOBERTO)->first();

    expect($criado)->not->toBeNull()
        ->and($criado->cliente_id)->toBe($resultado->cliente_id)
        // Diligência, não contraparte de nota nem parte de processo.
        ->and($criado->papel)->toBe(PapelParticipante::INVESTIGADO)
        // 🔴 A trilha de LGPD é a do LOTE. É ela que sustenta o tratamento do dado de um terceiro
        // que não pediu nada — e é a única declaração com carimbo do momento em que o dado saiu.
        ->and($criado->origem_ref['lgpd']['finalidade'] ?? null)->toBe('Diligência de parte em execução fiscal')
        ->and($criado->origem_ref['lgpd']['base_legal'] ?? null)->not->toBeEmpty();
});

it('recusa documento que a consulta não devolveu', function () {
    $user = User::factory()->create();
    $resultado = loteComBuscaPorNome($user, [
        ['cpf' => CPF_DESCOBERTO, 'nome' => 'MARIA DE SOUZA'],
    ]);

    guardar($user, $resultado, [
        'documento' => CPF_OUTRO,
        'nome' => 'ALGUÉM QUE A BUSCA NÃO CITOU',
        'associacao' => 'cliente',
        'cliente_id' => $resultado->cliente_id,
    ])->assertStatus(422)->assertJsonPath('error', 'Este documento não foi devolvido por esta consulta.');

    expect(Participante::where('documento', CPF_OUTRO)->exists())->toBeFalse();
});

it('recusa quando o lote não declarou finalidade (PF exige base legal)', function () {
    $user = User::factory()->create();
    $resultado = loteComBuscaPorNome($user, [
        ['cpf' => CPF_DESCOBERTO, 'nome' => 'MARIA DE SOUZA'],
    ], finalidade: null);

    guardar($user, $resultado, [
        'documento' => CPF_DESCOBERTO,
        'nome' => 'MARIA DE SOUZA',
        'associacao' => 'cliente',
        'cliente_id' => $resultado->cliente_id,
    ])->assertStatus(422)->assertJsonPath('requer_finalidade_pf', true);

    expect(Participante::where('documento', CPF_DESCOBERTO)->exists())->toBeFalse();
});

it('não duplica: documento que já é participante volta como existente', function () {
    $user = User::factory()->create();
    $resultado = loteComBuscaPorNome($user, [
        ['cpf' => CPF_DESCOBERTO, 'nome' => 'MARIA DE SOUZA'],
    ]);

    $jaExiste = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $resultado->cliente_id,
        'documento' => CPF_DESCOBERTO,
        'tipo_documento' => 'PF',
        'razao_social' => 'MARIA DE SOUZA LIMA',
    ]);

    guardar($user, $resultado, [
        'documento' => CPF_DESCOBERTO,
        'nome' => 'MARIA DE SOUZA',
        'associacao' => 'novo_cliente',
    ])->assertOk()->assertJson(['status' => 'existente', 'tipo' => 'participante', 'id' => $jaExiste->id]);

    expect(Participante::where('user_id', $user->id)->where('documento', CPF_DESCOBERTO)->count())->toBe(1)
        ->and(Cliente::where('user_id', $user->id)->where('documento', CPF_DESCOBERTO)->exists())->toBeFalse();
});

it('recusa resultado de outra conta', function () {
    $dono = User::factory()->create();
    $intruso = User::factory()->create();
    $resultado = loteComBuscaPorNome($dono, [
        ['cpf' => CPF_DESCOBERTO, 'nome' => 'MARIA DE SOUZA'],
    ]);

    guardar($intruso, $resultado, [
        'documento' => CPF_DESCOBERTO,
        'nome' => 'MARIA DE SOUZA',
        'associacao' => 'novo_cliente',
    ])->assertNotFound();

    expect(Participante::where('user_id', $intruso->id)->exists())->toBeFalse();
});
