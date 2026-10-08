<?php

use App\Models\BemEncontrado;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\HistoricoPorIdentificador;
use App\Support\Bem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * "Encontrado em consultas" (2026-10-08): o que as consultas DESCOBRIRAM, separado do que o
 * usuário digitou. docs/produtos/consulta-cnpj/historico-por-identificador.md
 */
function encontradoAlvo(User $user, string $doc = '11144477735', string $nome = 'JOAO ALVO'): Participante
{
    return Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => $doc, 'razao_social' => $nome]);
}

function encontradoBem(User $user, Participante $alvo, array $attrs): BemEncontrado
{
    return BemEncontrado::create(array_merge([
        'user_id' => $user->id, 'participante_id' => $alvo->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE, 'alvo_documento' => (string) $alvo->documento,
        'vinculo' => Bem::VINCULO_PROPRIETARIO, 'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'consultado_em' => now(),
    ], $attrs));
}

it('acha a matricula descoberta pela pesquisa previa, exata, com ver e consultar', function () {
    $user = User::factory()->create();
    $alvo = encontradoAlvo($user);
    encontradoBem($user, $alvo, ['tipo' => Bem::TIPO_IMOVEL_MATRICULADO, 'identificador' => '120477/105414', 'fonte' => 'pesquisa_previa_bens', 'uf' => 'SP',
        'detalhes' => ['matricula' => '105414', 'cartorio' => '1º OFICIAL DE REGISTRO DE IMÓVEIS DE ARAÇATUBA']]);
    encontradoBem($user, $alvo, ['tipo' => Bem::TIPO_IMOVEL_MATRICULADO, 'identificador' => '120477/1054149', 'fonte' => 'pesquisa_previa_bens', 'uf' => 'SP',
        'detalhes' => ['matricula' => '1054149']]);

    $itens = app(HistoricoPorIdentificador::class)->encontrados($user, '105414');

    expect($itens)->toHaveCount(1)
        ->and($itens[0]['tipo'])->toBe('matricula')
        ->and($itens[0]['rotulo'])->toContain('Matrícula 105414')
        ->and($itens[0]['alvo_nome'])->toBe('JOAO ALVO')
        ->and($itens[0]['ver_url'])->toBe('/app/bens/participante/'.$alvo->id);
    if ($itens[0]['consultar_url'] !== null) {
        expect($itens[0]['consultar_url'])->toContain('fonte=registradores_matricula')->toContain('imovel_matricula=105414');
    }
});

it('acha placa achada no historico veicular mas nao a confirmada pela placa', function () {
    $user = User::factory()->create();
    $alvo = encontradoAlvo($user);
    encontradoBem($user, $alvo, ['tipo' => Bem::TIPO_VEICULO, 'identificador' => 'RWD8J94', 'fonte' => 'historico_veicular', 'descricao' => 'VW/GOL · 2019']);
    encontradoBem($user, $alvo, ['tipo' => Bem::TIPO_VEICULO, 'identificador' => 'ABC1D23', 'fonte' => 'confirmacao_veicular']);

    expect(app(HistoricoPorIdentificador::class)->encontrados($user, 'rwd-8j94'))->toHaveCount(1)
        ->and(app(HistoricoPorIdentificador::class)->encontrados($user, 'ABC1D23'))->toBe([]);
});

it('acha empresa por CNPJ achada em participacao societaria', function () {
    $user = User::factory()->create();
    $alvo = encontradoAlvo($user);
    encontradoBem($user, $alvo, ['tipo' => Bem::TIPO_EMPRESA, 'identificador' => '11222333000181', 'fonte' => 'participacao_societaria', 'descricao' => 'ACME LTDA · Sócio-Administrador']);

    $itens = app(HistoricoPorIdentificador::class)->encontrados($user, '11.222.333/0001-81');

    expect($itens)->toHaveCount(1)
        ->and($itens[0]['rotulo'])->toBe('ACME LTDA · 11.222.333/0001-81')
        ->and($itens[0]['consultar_url'])->toBeNull();
});

it('acha telefone e email da ficha investigativa com consultar pela busca reversa', function () {
    $user = User::factory()->create();
    $alvo = encontradoAlvo($user);
    $lote = ConsultaLote::forceCreate(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'fontes_selecionadas' => ['investigativa_cpf']]);
    ConsultaResultado::forceCreate(['consulta_lote_id' => $lote->id, 'participante_id' => $alvo->id, 'status' => 'concluido',
        'resultado_dados' => ['investigativa_cpf' => ['status' => 'Positiva',
            'telefones' => [['tipo' => 'proprietario', 'numero' => '67999710175']],
            'emails' => ['Fulano@Exemplo.com']]]]);

    $tel = app(HistoricoPorIdentificador::class)->encontrados($user, '(67) 99971-0175');
    expect($tel)->toHaveCount(1)
        ->and($tel[0]['consultar_fonte'])->toBe('titular_telefone')
        ->and($tel[0]['alvo_ref'])->toBe('participante:'.$alvo->id)
        ->and($tel[0]['ver_url'])->toBe('/app/consulta/lote/'.$lote->id);

    $email = app(HistoricoPorIdentificador::class)->encontrados($user, 'fulano@exemplo.com');
    expect($email)->toHaveCount(1)->and($email[0]['consultar_fonte'])->toBe('titular_email');

    expect(app(HistoricoPorIdentificador::class)->encontrados($user, '(67) 99971-0176'))->toBe([]);
});

it('nao mostra achado de outra conta', function () {
    $outro = User::factory()->create();
    encontradoBem($outro, encontradoAlvo($outro), ['tipo' => Bem::TIPO_VEICULO, 'identificador' => 'RWD8J94', 'fonte' => 'historico_veicular']);
    $user = User::factory()->create();

    expect(app(HistoricoPorIdentificador::class)->encontrados($user, 'RWD8J94'))->toBe([]);
});

it('a rota devolve encontrados junto dos grupos', function () {
    config(['consulta_alvo.publico' => false]);
    $admin = User::factory()->create(['is_admin' => true]);
    encontradoBem($admin, encontradoAlvo($admin), ['tipo' => Bem::TIPO_VEICULO, 'identificador' => 'RWD8J94', 'fonte' => 'historico_veicular']);

    $this->actingAs($admin)->getJson('/app/consultas/alvos/ja-consultados?termo=RWD8J94')
        ->assertOk()->assertJsonCount(1, 'encontrados')->assertJsonPath('grupos', []);
});
