<?php

use App\Models\Account;
use App\Support\Consultas\CadenciaConta;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Teto de cadência por conta — anti-abuso de ORIGEM, não limite comercial.
 *
 * 🔴 A franquia não cobre este risco. Fonte própria custa R$ 0 de provedor, então teto em dinheiro
 * não a alcança; o que um cliente em loop gasta é o nosso ACESSO ao tribunal — e portal de tribunal
 * não tem SLA: quando bloqueia, bloqueia para todos os clientes de uma vez.
 */
beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

function contaParaCadencia(): int
{
    $user = usuarioNoPlano('enterprise');

    return Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta '.$user->id])->id;
}

test('dentro do teto a conta passa', function () {
    config()->set('consultas.cadencia_max_por_minuto', 3);
    $conta = contaParaCadencia();

    expect(app(CadenciaConta::class)->permite($conta))->toBeTrue()
        ->and(app(CadenciaConta::class)->permite($conta))->toBeTrue()
        ->and(app(CadenciaConta::class)->permite($conta))->toBeTrue();
});

test('🔴 acima do teto a chamada é barrada — para ser ADIADA, nunca recusada', function () {
    config()->set('consultas.cadencia_max_por_minuto', 2);
    $conta = contaParaCadencia();

    app(CadenciaConta::class)->permite($conta);
    app(CadenciaConta::class)->permite($conta);

    expect(app(CadenciaConta::class)->permite($conta))->toBeFalse();
});

test('contas diferentes nao disputam a mesma cadencia', function () {
    // O teto é POR CONTA: o abuso de um cliente não pode virar fila para os outros.
    config()->set('consultas.cadencia_max_por_minuto', 1);

    expect(app(CadenciaConta::class)->permite(contaParaCadencia()))->toBeTrue()
        ->and(app(CadenciaConta::class)->permite(contaParaCadencia()))->toBeTrue();
});

test('teto zero ou negativo DESLIGA a guarda, nunca bloqueia tudo', function () {
    // Config mal preenchida não pode parar a plataforma inteira — o modo seguro aqui é passar.
    config()->set('consultas.cadencia_max_por_minuto', 0);
    $conta = contaParaCadencia();

    foreach (range(1, 5) as $i) {
        expect(app(CadenciaConta::class)->permite($conta))->toBeTrue();
    }
});
