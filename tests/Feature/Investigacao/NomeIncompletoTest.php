<?php

use App\Models\Cliente;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\PrivCpfCadastro;
use App\Models\User;
use App\Services\Consultas\AtualizarFichaCadastralService;
use App\Services\Consultas\NomeOficialNaFicha;
use App\Services\PrivCpfDataService;
use App\Services\Telegram\SkynetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

/*
 * Bug de 2026-09-24: "Gabriel" digitado num formulário virou "identidade já conhecida". A
 * descoberta devolvia só o primeiro nome sem chamar o bot, e a consulta investigativa, que trouxe
 * o nome inteiro, não completava nada.
 */

beforeEach(function () {
    Cache::flush();
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.cpf', true);
    config()->set('telegram.skynet.precos.cpf', 1.00);
});

const CPF_INCOMPLETO = '52998224725';
const FINALIDADE_INCOMPLETO = 'Localização patrimonial para cumprimento de sentença';

function botDevolvendoNomeInteiro(int $vezes = 1): void
{
    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($vezes) {
        $mock->shouldReceive('consultar')->times($vezes)->andReturn([
            'comando' => 'cpf', 'argumento' => CPF_INCOMPLETO, 'respondeu' => true,
            'texto' => "• CPF: 52998224725\n• NOME: GABRIEL LUCAS BRUNHANI FAGUNDES\n• NASCIMENTO: 27/10/1995\n• MÃE: MARIA ALICE BRUNHANI FAGUNDES",
            'respostas' => [],
        ]);
    }));
}

function perfilComNome(string $nome, ?string $oficial = null): void
{
    PrivCpfCadastro::create(['cpf' => CPF_INCOMPLETO, 'nome' => $nome, 'nome_oficial' => $oficial]);
}

it('nome de uma palavra não é identidade conhecida: a descoberta chama o bot', function () {
    $user = User::factory()->create(['is_admin' => true, 'credits' => 10.00]);
    perfilComNome('Gabriel');
    botDevolvendoNomeInteiro();

    $this->actingAs($user)->postJson('/app/investigacao/identidade', [
        'documento' => CPF_INCOMPLETO,
        'finalidade' => FINALIDADE_INCOMPLETO,
        'idempotency_key' => str_repeat('h', 20),
    ])->assertOk()
        ->assertJsonPath('nome', 'GABRIEL LUCAS BRUNHANI FAGUNDES')
        ->assertJsonPath('do_cache', false);

    expect(app(PrivCpfDataService::class)->identidadeConhecida(CPF_INCOMPLETO)['nome'])
        ->toBe('GABRIEL LUCAS BRUNHANI FAGUNDES');
});

it('nome oficial da Receita continua sendo identidade conhecida, sem bot', function () {
    $user = User::factory()->create(['is_admin' => true, 'credits' => 10.00]);
    perfilComNome('Gabriel', 'GABRIEL LUCAS BRUNHANI FAGUNDES');
    botDevolvendoNomeInteiro(0);

    $this->actingAs($user)->postJson('/app/investigacao/identidade', [
        'documento' => CPF_INCOMPLETO,
        'finalidade' => FINALIDADE_INCOMPLETO,
        'idempotency_key' => str_repeat('i', 20),
    ])->assertOk()
        ->assertJsonPath('nome', 'GABRIEL LUCAS BRUNHANI FAGUNDES')
        ->assertJsonPath('do_cache', true);
});

it('a descoberta completa a ficha abreviada, e não mexe em ficha de outro nome', function () {
    $user = User::factory()->create(['is_admin' => true, 'credits' => 10.00]);
    $abreviada = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => CPF_INCOMPLETO, 'razao_social' => 'Gabriel', 'nome_fantasia' => 'Gabriel',
    ]);
    botDevolvendoNomeInteiro();

    $this->actingAs($user)->postJson('/app/investigacao/identidade', [
        'documento' => CPF_INCOMPLETO,
        'finalidade' => FINALIDADE_INCOMPLETO,
        'idempotency_key' => str_repeat('j', 20),
    ])->assertOk();

    expect($abreviada->fresh()->razao_social)->toBe('GABRIEL LUCAS BRUNHANI FAGUNDES')
        ->and($abreviada->fresh()->origem_ref)->toBeNull();
});

it('prefill da consulta nova não trata nome de uma palavra como conhecido', function () {
    $user = User::factory()->create(['credits' => 8.00]);
    perfilComNome('Gabriel');

    $this->actingAs($user)->postJson('/app/consulta/nova/alvo/prefill', [
        'documento' => CPF_INCOMPLETO,
        'tab_id' => 'prefill-incompleto',
    ])->assertOk()
        ->assertJsonPath('status', 'oferecer_consulta');
});

it('o quadro deixa descobrir o nome de nó que só tem o primeiro nome', function () {
    $user = User::factory()->create(['is_admin' => true, 'credits' => 10.00]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Gabriel',
        'alvo_tipo' => Investigacao::ALVO_DOCUMENTO,
        'alvo_documento' => CPF_INCOMPLETO,
        'finalidade_lgpd' => FINALIDADE_INCOMPLETO,
    ]);
    $cliente = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PF', 'nome' => 'Gabriel', 'documento' => CPF_INCOMPLETO]);
    botDevolvendoNomeInteiro();

    $this->actingAs($user)->postJson("/app/investigacao/{$investigacao->id}/descobrir-nome", [
        'no_id' => 'pf_'.CPF_INCOMPLETO,
        'idempotency_key' => str_repeat('k', 20),
    ])->assertOk()
        ->assertJsonPath('nome', 'GABRIEL LUCAS BRUNHANI FAGUNDES')
        ->assertJsonPath('nome_investigacao', 'GABRIEL LUCAS BRUNHANI FAGUNDES');

    expect($cliente->fresh()->nome)->toBe('GABRIEL LUCAS BRUNHANI FAGUNDES')
        ->and($investigacao->fresh()->nome)->toBe('GABRIEL LUCAS BRUNHANI FAGUNDES');
});

it('a consulta investigativa completa ficha e perfil abreviados', function () {
    $user = User::factory()->create();
    perfilComNome('Gabriel');
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => CPF_INCOMPLETO, 'razao_social' => 'Gabriel Fagundes',
    ]);

    app(AtualizarFichaCadastralService::class)->aplicar($p, [
        'investigativa_cpf' => ['nome' => 'GABRIEL LUCAS BRUNHANI FAGUNDES', 'status' => 'ENCONTRADO'],
    ]);

    expect($p->fresh()->razao_social)->toBe('GABRIEL LUCAS BRUNHANI FAGUNDES')
        ->and(app(PrivCpfDataService::class)->identidadeConhecida(CPF_INCOMPLETO)['nome'])
        ->toBe('GABRIEL LUCAS BRUNHANI FAGUNDES');
});

it('a consulta investigativa nunca troca um nome por outro', function () {
    $user = User::factory()->create();
    perfilComNome('Pedro Almeida');
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => CPF_INCOMPLETO, 'razao_social' => 'Pedro Almeida',
    ]);

    app(AtualizarFichaCadastralService::class)->aplicar($p, [
        'investigativa_cpf' => ['nome' => 'GABRIEL LUCAS BRUNHANI FAGUNDES'],
    ]);

    expect($p->fresh()->razao_social)->toBe('Pedro Almeida')
        ->and(app(PrivCpfDataService::class)->identidadeConhecida(CPF_INCOMPLETO)['nome'])
        ->toBe('Pedro Almeida');
});

it('nome completo pede ao menos nome e sobrenome', function (string $nome, bool $esperado) {
    expect(NomeOficialNaFicha::completo($nome))->toBe($esperado);
})->with([
    ['Gabriel', false],
    ['Gabriel da', false],
    ['Gabriel Lucas', true],
    ['GABRIEL LUCAS BRUNHANI FAGUNDES', true],
]);
