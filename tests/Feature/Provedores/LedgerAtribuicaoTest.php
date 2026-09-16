<?php

use App\Models\ProvedorCusto;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Provedores\RegistroCustoProvedor;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

/**
 * Conta REAL — `provedor_custos.account_id` tem chave estrangeira para `accounts`, então um id
 * inventado faz o INSERT falhar. E a falha seria SILENCIOSA: `registrar()` é best-effort por
 * construção (roda depois de uma chamada já paga) e engole a exceção.
 */
function contaDeTesteLedger(): int
{
    return contaDoUsuarioLedger(usuarioNoPlano('enterprise'));
}

/** A conta da qual o usuário é dono. `User::factory()` não cria uma — este projeto exige criar. */
function contaDoUsuarioLedger(\App\Models\User $user): int
{
    $dono = $user->accountOwner();

    return ($dono->ownedAccount ?? \App\Models\Account::create([
        'owner_user_id' => $dono->id,
        'nome' => 'Conta '.$dono->id,
    ]))->id;
}

/**
 * Atribuição no ledger de custo de provedor.
 *
 * 🔴 Medido em 2026-09-14: `account_id` estava **0 de 1.078 linhas** em produção. A causa não era
 * falta de código — `RegistroCustoProvedor` já escrevia a coluna —, era `contaAtual()` ler o
 * `AccountContext`, que NÃO EXISTE no worker: consulta roda em `ProcessarConsultaJob`, sem request.
 * A conta tem de vir de quem chama.
 *
 * Sem isso a franquia de consultas do plano de topo não pode ser contada, porque não se sabe de
 * quem foi a chamada.
 */
function respostaFaturadaLedger(float $preco = 0.30): RespostaProvider
{
    return new RespostaProvider(
        status: 'sucesso',
        httpCode: 200,
        raw: [],
        billable: true,
        price: $preco,
    );
}

test('a conta vem de quem chama, nao do AccountContext', function () {
    $conta = contaDeTesteLedger();
    $registro = app(RegistroCustoProvedor::class);
    $registro->contexto('consulta', loteId: 77, accountId: $conta);

    $registro->registrar('infosimples', 'receita-federal/pgfn', 'cnd_federal', respostaFaturadaLedger());

    $linha = ProvedorCusto::firstOrFail();

    expect((int) $linha->account_id)->toBe($conta)
        ->and((int) $linha->consulta_lote_id)->toBe(77)
        ->and($linha->origem)->toBe('consulta');
});

test('o preco cobrado do cliente fica na linha, para separar incluso de vendido', function () {
    $registro = app(RegistroCustoProvedor::class);
    $registro->contexto('consulta', loteId: null, accountId: contaDeTesteLedger());
    $registro->precoCliente(0.0);

    $registro->registrar('infosimples', 'receita-federal/pgfn', 'cnd_federal', respostaFaturadaLedger());

    expect((float) ProvedorCusto::firstOrFail()->preco_cliente_reais)->toBe(0.0);
});

test('preco do cliente nao informado fica NULO, nunca zero', function () {
    // `null` é "este caminho não informou"; zero significaria INCLUSO e inflaria o consumo da
    // franquia de quem, na verdade, pagou.
    $registro = app(RegistroCustoProvedor::class);
    $registro->contexto('consulta', loteId: null, accountId: contaDeTesteLedger());

    $registro->registrar('infosimples', 'receita-federal/pgfn', 'cnd_federal', respostaFaturadaLedger());

    expect(ProvedorCusto::firstOrFail()->preco_cliente_reais)->toBeNull();
});

test('esquecer contexto limpa conta e preco, nao so a origem', function () {
    $registro = app(RegistroCustoProvedor::class);
    $registro->contexto('consulta', loteId: null, accountId: contaDeTesteLedger());
    $registro->precoCliente(0.0);
    $registro->esquecerContexto();

    $registro->registrar('infosimples', 'receita-federal/pgfn', 'cnd_federal', respostaFaturadaLedger());

    $linha = ProvedorCusto::firstOrFail();

    // 🔴 O registro é SINGLETON num worker de processo longo: contexto que vaza atribui gasto ao
    // pedido errado, que é pior do que não atribuir.
    expect($linha->account_id)->toBeNull()
        ->and($linha->preco_cliente_reais)->toBeNull()
        ->and($linha->origem)->toBeNull();
});

test('o job de consulta resolve a conta a partir do lote', function () {
    $user = usuarioNoPlano('enterprise');
    // 🔴 A conta tem de EXISTIR, senão `accountIdDoLote()` devolve null e o teste passa por
    // acidente — null === null — sem provar nada.
    $conta = contaDoUsuarioLedger($user);

    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'processando',
        'total_participantes' => 1,
    ]);

    // É o caminho real: o worker não tem `AccountContext`, então quem sabe a conta é o lote.
    $job = new \App\Jobs\ProcessarConsultaJob(
        loteId: $lote->id,
        alvoTipo: 'participante',
        alvoId: 1,
        userId: $user->id,
        tabId: 'tab-teste',
        consultasIncluidas: [],
        alvo: [],
        etapas: [],
    );

    expect($job->accountIdDoLote())->toBe($conta);
});
