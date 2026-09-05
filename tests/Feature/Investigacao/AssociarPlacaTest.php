<?php

use App\Models\BemEncontrado;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Patrimonio\AssociarPlaca;
use App\Services\Patrimonio\PatrimonioService;
use App\Support\Bem;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Associação MANUAL de placa a um alvo — inclusive quando ele não é o proprietário.
 *
 * O que estes testes protegem:
 * 1. **declaração entra como declaração** — `DECLARADO`, com autor, data e motivo;
 * 2. **declaração não sobrevive a um veredito** — consulta paga promove a linha e a nota fica;
 * 3. **clique não apaga dado comprado** — desassociar só apaga a linha que nasceu à mão;
 * 4. escopo de conta e vocabulário fechado.
 *
 * Spec: docs/superpowers/specs/2026-09-04-placa-cruzamento-e-associacao-design.md §2.2
 */
function assocUsuario(): User
{
    return User::factory()->create(['is_admin' => true]);
}

function assocAlvo(User $user, string $documento = '11144477735'): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $documento,
        'razao_social' => 'ALVO DA EXECUCAO',
    ]);
}

it('associa placa a um alvo que nao e o proprietario, como declaracao', function () {
    $user = assocUsuario();
    $alvo = assocAlvo($user);

    $this->actingAs($user)->postJson(route('app.bens.associar-placa'), [
        'alvo_tipo' => 'participante',
        'alvo_id' => $alvo->id,
        'placa' => 'abc1d23',
        'vinculo' => Bem::VINCULO_DETENTOR,
        'nota' => 'Visto na garagem do endereço da ficha',
    ])->assertOk();

    $bem = BemEncontrado::doUsuario($user->id)->where('identificador', 'ABC1D23')->firstOrFail();

    expect($bem->tipo)->toBe(Bem::TIPO_VEICULO);
    expect($bem->vinculo)->toBe(Bem::VINCULO_DETENTOR);
    expect($bem->confianca)->toBe(Bem::CONFIANCA_DECLARADO);
    expect($bem->fonte)->toBe(BemEncontrado::FONTE_ASSOCIACAO_USUARIO);
    expect($bem->associacaoUsuario()['nota'])->toBe('Visto na garagem do endereço da ficha');
    expect($bem->associacaoUsuario()['por_nome'])->toBe($user->name);
});

it('recusa associacao sem motivo escrito', function () {
    $user = assocUsuario();
    $alvo = assocAlvo($user);

    $this->actingAs($user)->postJson(route('app.bens.associar-placa'), [
        'alvo_tipo' => 'participante',
        'alvo_id' => $alvo->id,
        'placa' => 'ABC1D23',
        'vinculo' => Bem::VINCULO_DETENTOR,
    ])->assertStatus(422);

    expect(BemEncontrado::doUsuario($user->id)->count())->toBe(0);
});

it('recusa vinculo fora do vocabulario de veiculo', function () {
    $user = assocUsuario();
    $alvo = assocAlvo($user);

    $this->actingAs($user)->postJson(route('app.bens.associar-placa'), [
        'alvo_tipo' => 'participante',
        'alvo_id' => $alvo->id,
        'placa' => 'ABC1D23',
        'vinculo' => Bem::VINCULO_SOCIO,
        'nota' => 'tentativa de vínculo societário num carro',
    ])->assertStatus(422);
});

it('recusa placa que nao existe no padrao brasileiro', function () {
    $user = assocUsuario();
    $alvo = assocAlvo($user);

    $this->actingAs($user)->postJson(route('app.bens.associar-placa'), [
        'alvo_tipo' => 'participante',
        'alvo_id' => $alvo->id,
        'placa' => 'XX',
        'vinculo' => Bem::VINCULO_DETENTOR,
        'nota' => 'placa inventada',
    ])->assertStatus(422);
});

it('nao associa placa a alvo de outra conta', function () {
    $user = assocUsuario();
    $outro = assocUsuario();
    $alvoAlheio = assocAlvo($outro, '52998224725');

    $this->actingAs($user)->postJson(route('app.bens.associar-placa'), [
        'alvo_tipo' => 'participante',
        'alvo_id' => $alvoAlheio->id,
        'placa' => 'ABC1D23',
        'vinculo' => Bem::VINCULO_DETENTOR,
        'nota' => 'alvo de outra conta',
    ])->assertStatus(404);

    expect(BemEncontrado::count())->toBe(0);
});

it('consulta paga promove a linha declarada e preserva a trilha', function () {
    $user = assocUsuario();
    $alvo = assocAlvo($user);

    app(AssociarPlaca::class)->associar(
        $user, $alvo, BemEncontrado::ALVO_PARTICIPANTE, 'ABC1D23', Bem::VINCULO_DETENTOR, 'Carro que ele dirige',
    );

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'user_id' => $user->id,
        'participante_id' => $alvo->id,
        'status' => 'concluido',
        'consultado_em' => now(),
        'resultado_dados' => [
            'confirmacao_veicular' => [
                'status' => 'OK',
                'placa' => 'ABC1D23',
                'proprietario_documento' => '11144477735',
                'proprietario_nome' => 'ALVO DA EXECUCAO',
                'marca_modelo' => 'VW/GOL',
                'ano_modelo' => '2019',
            ],
        ],
    ]);

    app(PatrimonioService::class)->persistir($resultado);

    $bem = BemEncontrado::doUsuario($user->id)->where('identificador', 'ABC1D23')->firstOrFail();

    // O Detran vence a opinião: vínculo, confiança e fonte promovem.
    expect($bem->vinculo)->toBe(Bem::VINCULO_PROPRIETARIO);
    expect($bem->confianca)->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL);
    expect($bem->fonte)->toBe('confirmacao_veicular');
    // 🔴 E a nota fica: é ela que explica por que a placa entrou no dossiê antes da consulta.
    expect($bem->associacaoUsuario()['nota'])->toBe('Carro que ele dirige');
});

it('desassociar apaga a linha que nasceu a mao', function () {
    $user = assocUsuario();
    $alvo = assocAlvo($user);

    $bem = app(AssociarPlaca::class)->associar(
        $user, $alvo, BemEncontrado::ALVO_PARTICIPANTE, 'ABC1D23', Bem::VINCULO_DETENTOR, 'Carro que ele dirige',
    );

    $this->actingAs($user)
        ->deleteJson(route('app.bens.desassociar-placa', ['bemId' => $bem->id]))
        ->assertOk()
        ->assertJsonPath('apagou_linha', true);

    expect(BemEncontrado::find($bem->id))->toBeNull();
});

it('desassociar NAO apaga linha que a consulta paga ja promoveu — so retira a declaracao', function () {
    $user = assocUsuario();
    $alvo = assocAlvo($user);

    $bem = app(AssociarPlaca::class)->associar(
        $user, $alvo, BemEncontrado::ALVO_PARTICIPANTE, 'ABC1D23', Bem::VINCULO_DETENTOR, 'Carro que ele dirige',
    );

    $bem->update(['fonte' => 'confirmacao_veicular', 'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL]);

    $this->actingAs($user)
        ->deleteJson(route('app.bens.desassociar-placa', ['bemId' => $bem->id]))
        ->assertOk()
        ->assertJsonPath('apagou_linha', false);

    $bem->refresh();
    expect($bem->exists)->toBeTrue();
    expect($bem->associacaoUsuario())->toBeNull();
});

it('reaproveita o que a mesma placa ja rendeu em outra ficha da conta', function () {
    $user = assocUsuario();
    $alvoA = assocAlvo($user);
    $alvoB = assocAlvo($user, '52998224725');

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $alvoA->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '11144477735',
        'tipo' => Bem::TIPO_VEICULO,
        'identificador' => 'ABC1D23',
        'vinculo' => Bem::VINCULO_PROPRIETARIO,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'fonte' => 'confirmacao_veicular',
        'descricao' => 'VW/GOL · 2019',
        'uf' => 'SP',
        'consultado_em' => now(),
        'detalhes' => ['placa' => 'ABC1D23', 'chassi' => '9BWZZZ377VT004251'],
    ]);

    $novo = app(AssociarPlaca::class)->associar(
        $user, $alvoB, BemEncontrado::ALVO_PARTICIPANTE, 'ABC1D23', Bem::VINCULO_DETENTOR, 'Mesmo carro, outro alvo',
    );

    // Dado já pago não pode sumir da ficha nova: o card nasceria "Veículo · ABC1D23" e nada mais.
    expect($novo->descricao)->toBe('VW/GOL · 2019');
    expect($novo->uf)->toBe('SP');
    expect($novo->detalhes['chassi'])->toBe('9BWZZZ377VT004251');
    expect($novo->confianca)->toBe(Bem::CONFIANCA_DECLARADO);
});

it('mostra a nota e o selo autodeclarado na linha do veiculo', function () {
    config(['busca_bens.acervo_publico' => true]);

    $user = assocUsuario();
    $alvo = assocAlvo($user);

    app(AssociarPlaca::class)->associar(
        $user, $alvo, BemEncontrado::ALVO_PARTICIPANTE, 'ABC1D23', Bem::VINCULO_DETENTOR, 'Visto na garagem do endereco',
    );

    $this->actingAs($user)
        ->get(route('app.bens.alvo', ['tipo' => 'participante', 'id' => $alvo->id]))
        ->assertOk()
        ->assertSee('ABC1D23')
        // 🔴 Sem o selo, a linha declarada lê igual à que a origem trouxe.
        ->assertSee(Bem::rotuloConfianca(Bem::CONFIANCA_DECLARADO))
        ->assertSee('Associado por você', false)
        ->assertSee('Visto na garagem do endereco');
});

it('oferece o formulario de associacao mesmo com o acervo vazio', function () {
    config(['busca_bens.acervo_publico' => true]);

    $user = assocUsuario();
    $alvo = assocAlvo($user);

    $this->actingAs($user)
        ->get(route('app.bens.alvo', ['tipo' => 'participante', 'id' => $alvo->id]))
        ->assertOk()
        ->assertSee('Associar placa');
});
