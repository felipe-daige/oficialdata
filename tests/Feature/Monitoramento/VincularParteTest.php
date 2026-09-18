<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\ProcessoVinculo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Conserto do LEGADO: processo que ficou sem pasta antes de `ParteDoProcesso` existir.
 *
 * Quem escolhe é o humano — um script que adotasse órfão pela empresa própria arquivaria processo
 * de terceiro na pasta do escritório. O que o produto faz é oferecer a resposta pronta (a pasta do
 * processo principal, quando o órfão é apenso) e ainda assim pedir o clique.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->pasta = donoTeste($this->user->id);
});

/** Órfão: nasce sem parte nenhuma, como os 3 de produção. */
function orfao(int $userId, string $numero = '00049428120248260019', array $extra = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $userId,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => '8.26',
        'grau' => 1,
    ], $extra));
}

test('as opcoes exigem posse do processo', function () {
    $alheio = orfao(User::factory()->create()->id);

    $this->actingAs($this->user)
        ->getJson("/app/processos/{$alheio->id}/vincular-parte")
        ->assertNotFound();
});

test('as opcoes sugerem a pasta do processo principal quando o orfao e apenso', function () {
    $participante = Participante::create([
        'user_id' => $this->user->id, 'cliente_id' => $this->pasta,
        'documento' => '23813778000115', 'tipo_documento' => 'CNPJ',
        'papel' => 'parte_processual', 'razao_social' => 'TRADE PLAZA RIBEIRAO PRETO SPE S/A',
    ]);
    $principal = orfao($this->user->id, '10083157920198260019', ['participante_id' => $participante->id]);
    $apenso = orfao($this->user->id);
    ProcessoVinculo::create([
        'processo_id' => $principal->id,
        'numero_cnj' => $apenso->numero_cnj,
        'tipo' => ProcessoVinculo::TIPO_APENSO,
    ]);

    $this->actingAs($this->user)
        ->getJson("/app/processos/{$apenso->id}/vincular-parte")
        ->assertOk()
        ->assertJsonPath('ja_tem_pasta', false)
        ->assertJsonPath('sugestao.tipo', 'participante')
        ->assertJsonPath('sugestao.id', $participante->id)
        ->assertJsonPath('sugestao.nome', 'TRADE PLAZA RIBEIRAO PRETO SPE S/A');
});

test('vincular a um cliente existente grava a pasta', function () {
    $processo = orfao($this->user->id);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/vincular-parte", ['cliente_id' => $this->pasta])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('parte.tipo', 'cliente');

    expect($processo->fresh()->cliente_id)->toBe($this->pasta);
});

test('vincular recusa cliente de outra conta', function () {
    $processo = orfao($this->user->id);
    $alheio = Cliente::create([
        'user_id' => User::factory()->create()->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162', 'nome' => 'Alheio',
    ]);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/vincular-parte", ['cliente_id' => $alheio->id])
        ->assertStatus(422)
        ->assertJsonPath('codigo', 'parte_de_outra_conta');

    expect($processo->fresh()->cliente_id)->toBeNull();
});

test('vincular processo que ja tem pasta devolve 409', function () {
    // A associação é "quem achou primeiro" (`PersistenciaProcessos::gravarUm`): trocá-la moveria o
    // processo de dono na tela de quem não pediu isso. Mudar de pasta é outra feature.
    $processo = orfao($this->user->id, '00049428120248260019', ['cliente_id' => $this->pasta]);
    $outro = Cliente::create([
        'user_id' => $this->user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162', 'nome' => 'Outro meu',
    ]);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/vincular-parte", ['cliente_id' => $outro->id])
        ->assertStatus(409)
        ->assertJsonPath('codigo', 'ja_tem_pasta');

    expect($processo->fresh()->cliente_id)->toBe($this->pasta);
});

test('vincular sem escolher nada devolve 422', function () {
    $processo = orfao($this->user->id);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/vincular-parte", [])
        ->assertStatus(422)
        ->assertJsonPath('codigo', 'sem_parte');

    expect($processo->fresh()->cliente_id)->toBeNull();
});

test('vincular criando o cliente na hora usa o documento dos polos', function () {
    $processo = orfao($this->user->id);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/vincular-parte", [
            'criar_nome' => 'Sonho Real Viagens e Turismo Ltda Me',
            'criar_documento' => '02558157000162',
        ])
        ->assertOk()
        ->assertJsonPath('ok', true);

    $criado = Cliente::where('user_id', $this->user->id)->where('documento', '02558157000162')->first();

    expect($criado)->not->toBeNull()
        ->and($criado->is_empresa_propria)->toBeFalse()
        ->and($processo->fresh()->cliente_id)->toBe($criado->id);
});

test('vincular recusa documento que nao e CPF nem CNPJ', function () {
    $processo = orfao($this->user->id);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/vincular-parte", [
            'criar_nome' => 'Nome qualquer',
            'criar_documento' => '123',
        ])
        ->assertStatus(422)
        ->assertJsonPath('codigo', 'documento_invalido');

    expect(Cliente::where('user_id', $this->user->id)->count())->toBe(1);
});

test('depois de vincular o processo passa a agrupar com os irmaos da parte', function () {
    // É o que o vínculo compra: a chave de varredura sai de `avulso{id}` e passa a ser a da parte,
    // então uma chamada paga cobre os dois.
    $irmao = orfao($this->user->id, '10083157920198260019', [
        'cliente_id' => $this->pasta, 'monitorado' => true,
        'proxima_varredura_em' => now()->addDays(2),
    ]);
    $processo = orfao($this->user->id, '00049428120248260019', [
        'monitorado' => true, 'proxima_varredura_em' => now()->addDays(9),
    ]);

    expect($processo->chaveDeVarredura())->toBe("{$this->user->id}|avulso{$processo->id}|8.26|g1");

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/vincular-parte", ['cliente_id' => $this->pasta])
        ->assertOk()
        ->assertJsonPath('agrupado_com', 1);

    $fresco = $processo->fresh();

    expect($fresco->chaveDeVarredura())->toBe($irmao->chaveDeVarredura())
        // Alinhado ao ritmo do grupo — senão o processo dispararia em outro horário e a origem
        // seria consultada duas vezes, que é o custo que o vínculo existe para eliminar.
        ->and($fresco->proxima_varredura_em->toDateTimeString())
        ->toBe($irmao->proxima_varredura_em->toDateTimeString());
});

test('vincular nunca antecipa a varredura de um processo sem irmaos', function () {
    $quando = now()->addDays(9)->startOfSecond();
    $processo = orfao($this->user->id, '00049428120248260019', [
        'monitorado' => true, 'proxima_varredura_em' => $quando,
    ]);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/vincular-parte", ['cliente_id' => $this->pasta])
        ->assertOk();

    // Arrumar cadastro não pode comprar uma verificação que ninguém pediu.
    expect($processo->fresh()->proxima_varredura_em->toDateTimeString())
        ->toBe($quando->toDateTimeString());
});

test('a linha do processo orfao oferece a acao de vincular', function () {
    orfao($this->user->id);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('data-vincular-parte', false);
});
