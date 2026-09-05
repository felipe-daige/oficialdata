<?php

use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Patrimonio\DonosDeVeiculo;
use App\Support\Bem;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O dono da placa cruzado com o cadastro do usuário.
 *
 * O que estes testes protegem:
 * 1. **o cruzamento acontece** — o `proprietario_documento` da `confirmacao_veicular` deixou de
 *    morrer em `detalhes` e passa a reconhecer cliente/participante/empresa própria;
 * 2. **o escopo é de CONTA** — documento igual em outro `user_id` não acende nada;
 * 3. **dono que É o alvo não é cruzamento** — o vínculo da linha já disse, e repetir é ruído.
 *
 * Spec: docs/superpowers/specs/2026-09-04-placa-cruzamento-e-associacao-design.md §2.1
 */
function placaVeiculoDoAlvo(User $user, Participante $alvo, array $detalhes, string $placa = 'ABC1D23'): BemEncontrado
{
    return BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $alvo->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => (string) $alvo->documento,
        'tipo' => Bem::TIPO_VEICULO,
        'identificador' => $placa,
        'vinculo' => Bem::VINCULO_EX_PROPRIETARIO,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'fonte' => 'confirmacao_veicular',
        'consultado_em' => now(),
        'detalhes' => $detalhes,
    ]);
}

function placaAlvoDeTeste(User $user, string $documento, string $nome = 'ALVO TESTE'): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $documento,
        'razao_social' => $nome,
    ]);
}

it('reconhece o proprietario da placa como participante do usuario', function () {
    $user = User::factory()->create();
    $alvo = placaAlvoDeTeste($user, '11144477735');
    $dono = placaAlvoDeTeste($user, '52998224725', 'MARIA DONA');

    $bem = placaVeiculoDoAlvo($user, $alvo, [
        'proprietario_documento' => '52998224725',
        'proprietario_nome' => 'MARIA D',
    ]);

    $donos = app(DonosDeVeiculo::class)->paraBens($user->id, [$bem]);

    expect($donos[$bem->id])->toHaveCount(1);
    expect($donos[$bem->id][0]['papel'])->toBe(DonosDeVeiculo::PAPEL_PROPRIETARIO);
    expect($donos[$bem->id][0]['eh_o_alvo'])->toBeFalse();
    expect($donos[$bem->id][0]['alvo']['id'])->toBe($dono->id);
    expect($donos[$bem->id][0]['alvo']['tipo'])->toBe(BemEncontrado::ALVO_PARTICIPANTE);
    // O nome do cadastro vence o da base: é como o usuário chama a pessoa.
    expect($donos[$bem->id][0]['nome'])->toBe('MARIA DONA');
});

it('reconhece a empresa propria do usuario como dona da placa', function () {
    $user = User::factory()->create();
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181',
        'razao_social' => 'MINHA EMPRESA LTDA',
        'is_empresa_propria' => true,
    ]);
    $alvo = placaAlvoDeTeste($user, '11144477735');

    $bem = placaVeiculoDoAlvo($user, $alvo, ['proprietario_documento' => '11222333000181']);

    $dono = app(DonosDeVeiculo::class)->paraBens($user->id, [$bem])[$bem->id][0];

    expect($dono['alvo']['tipo'])->toBe(BemEncontrado::ALVO_CLIENTE);
    expect($dono['alvo']['empresa_propria'])->toBeTrue();
});

it('nao cruza documento que pertence a outro usuario', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    $alvo = placaAlvoDeTeste($user, '11144477735');
    placaAlvoDeTeste($outro, '52998224725', 'MARIA DE OUTRA CONTA');

    $bem = placaVeiculoDoAlvo($user, $alvo, [
        'proprietario_documento' => '52998224725',
        'proprietario_nome' => 'MARIA D',
    ]);

    $dono = app(DonosDeVeiculo::class)->paraBens($user->id, [$bem])[$bem->id][0];

    expect($dono['alvo'])->toBeNull();
    // Sem cadastro, o nome que sobra é o que a base devolveu — nunca inventado.
    expect($dono['nome'])->toBe('MARIA D');
});

it('marca eh_o_alvo quando o dono de hoje e o proprio alvo do bem', function () {
    $user = User::factory()->create();
    $alvo = placaAlvoDeTeste($user, '11144477735');

    $bem = placaVeiculoDoAlvo($user, $alvo, ['proprietario_documento' => '11144477735']);

    expect(app(DonosDeVeiculo::class)->paraBens($user->id, [$bem])[$bem->id][0]['eh_o_alvo'])->toBeTrue();
});

it('devolve proprietario e possuidor como papeis separados', function () {
    $user = User::factory()->create();
    $alvo = placaAlvoDeTeste($user, '11144477735');

    $bem = placaVeiculoDoAlvo($user, $alvo, [
        'proprietario_documento' => '52998224725',
        'possuidor_documento' => '11144477735',
    ]);

    $papeis = array_column(app(DonosDeVeiculo::class)->paraBens($user->id, [$bem])[$bem->id], 'papel');

    expect($papeis)->toBe([DonosDeVeiculo::PAPEL_PROPRIETARIO, DonosDeVeiculo::PAPEL_POSSUIDOR]);
});

it('ignora bem que nao e veiculo', function () {
    $user = User::factory()->create();
    $alvo = placaAlvoDeTeste($user, '11144477735');

    $imovel = BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $alvo->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '11144477735',
        'tipo' => Bem::TIPO_IMOVEL_MATRICULADO,
        'identificador' => '062661/11216',
        'vinculo' => Bem::VINCULO_PROPRIETARIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'fonte' => 'pesquisa_previa_bens',
        'detalhes' => ['proprietario_documento' => '52998224725'],
    ]);

    expect(app(DonosDeVeiculo::class)->paraBens($user->id, [$imovel]))->toBe([]);
});

it('desenha o dono da placa como no de pessoa ligado ao carro', function () {
    $user = User::factory()->create();
    $alvo = placaAlvoDeTeste($user, '11144477735');
    placaAlvoDeTeste($user, '52998224725', 'MARIA DONA');

    placaVeiculoDoAlvo($user, $alvo, [
        'proprietario_documento' => '52998224725',
        'proprietario_nome' => 'MARIA D',
        'placa' => 'ABC1D23',
    ]);

    $rede = app(App\Services\Investigacao\GrafoService::class)->derivarLocal($user->id, '11144477735');

    $ids = array_column($rede['nos'], 'id');
    expect($ids)->toContain('pf_52998224725');

    // 🔴 A aresta sai do CARRO, não do alvo: o que o Detran afirma é "esta placa é desta
    // pessoa". Ligar alvo → dono direto inventaria uma relação pessoal que ninguém declarou.
    $aresta = collect($rede['arestas'])->firstWhere('para', 'pf_52998224725');
    expect($aresta)->not->toBeNull();
    expect($aresta['de'])->toStartWith('bem_');
    expect($aresta['vinculo'])->toBe(Bem::VINCULO_PROPRIETARIO);
    expect($aresta['confianca'])->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL);
});

it('nao desenha no de dono quando o dono e o proprio alvo', function () {
    $user = User::factory()->create();
    $alvo = placaAlvoDeTeste($user, '11144477735');

    placaVeiculoDoAlvo($user, $alvo, ['proprietario_documento' => '11144477735']);

    $rede = app(App\Services\Investigacao\GrafoService::class)->derivarLocal($user->id, '11144477735');

    expect(collect($rede['nos'])->where('documento', '11144477735')->count())->toBe(1);
});

it('mostra no dossie que o dono da placa e um cadastro do usuario', function () {
    config(['busca_bens.acervo_publico' => true]);

    $user = User::factory()->create();
    $alvo = placaAlvoDeTeste($user, '11144477735');
    placaAlvoDeTeste($user, '52998224725', 'MARIA DONA');

    placaVeiculoDoAlvo($user, $alvo, [
        'proprietario_documento' => '52998224725',
        'proprietario_nome' => 'MARIA D',
        'placa' => 'ABC1D23',
    ]);

    $this->actingAs($user)
        ->get(route('app.bens.alvo', ['tipo' => 'participante', 'id' => $alvo->id]))
        ->assertOk()
        ->assertSee('MARIA DONA')
        ->assertSee('seu participante');
});

it('nao repete o nome do proprio alvo quando ele e o dono da placa', function () {
    config(['busca_bens.acervo_publico' => true]);

    $user = User::factory()->create();
    $alvo = placaAlvoDeTeste($user, '11144477735');

    placaVeiculoDoAlvo($user, $alvo, [
        'proprietario_documento' => '11144477735',
        'placa' => 'ABC1D23',
    ]);

    $this->actingAs($user)
        ->get(route('app.bens.alvo', ['tipo' => 'participante', 'id' => $alvo->id]))
        ->assertOk()
        ->assertDontSee('Proprietário hoje');
});
