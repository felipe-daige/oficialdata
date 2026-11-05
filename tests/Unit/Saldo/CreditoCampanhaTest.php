<?php

use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\SaldoService;

uses(Tests\TestCase::class, Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->servico = app(SaldoService::class);
});

it('concede R$ 20 com validade de 30 dias e lanca no extrato', function () {
    $user = User::factory()->create(['credits' => 0]);

    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha 04/11');

    $fresh = $user->fresh();
    expect((float) $fresh->credito_campanha_restante)->toBe(20.0)
        ->and((float) $fresh->credits)->toBe(20.0)
        ->and($fresh->credito_campanha_expira_em->isSameDay(now()->addDays(30)))->toBeTrue();

    $tx = SaldoTransacao::where('user_id', $user->id)->latest('id')->first();
    expect($tx->type)->toBe('credito_campanha')->and((float) $tx->amount)->toBe(20.0);
});

it('nao mexe na validade nem no balde do trial legado', function () {
    $bonus = now()->addDays(3)->startOfSecond();
    $user = User::factory()->create([
        'credits' => 10, 'trial_credits_remaining' => 10, 'trial_credits_granted' => 10,
        'bonus_expira_em' => $bonus,
    ]);

    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');

    $fresh = $user->fresh();
    expect($fresh->bonus_expira_em->equalTo($bonus))->toBeTrue()
        ->and((float) $fresh->trial_credits_remaining)->toBe(10.0)
        ->and((float) $fresh->trial_credits_granted)->toBe(10.0)
        ->and((float) $fresh->credits)->toBe(30.0);
});

it('consome campanha, depois trial, depois o dinheiro pago', function () {
    // 20 campanha + 10 trial + 30 pago = 60 de saldo.
    $user = User::factory()->create(['credits' => 40, 'trial_credits_remaining' => 10, 'trial_credits_granted' => 10]);
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');

    // Débito de 35 atravessa as três fronteiras: 20 + 10 + 5 pagos.
    expect($this->servico->debitar($user, 35.00, 'consulta_lote'))->toBeInstanceOf(SaldoTransacao::class);

    $fresh = $user->fresh();
    expect((float) $fresh->credito_campanha_restante)->toBe(0.0)
        ->and((float) $fresh->trial_credits_remaining)->toBe(0.0)
        ->and((float) $fresh->credits)->toBe(25.0);
});

it('debito menor que a campanha so mexe na campanha', function () {
    $user = User::factory()->create(['credits' => 10, 'trial_credits_remaining' => 10, 'trial_credits_granted' => 10]);
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');

    $this->servico->debitar($user, 8.00, 'consulta_lote');

    $fresh = $user->fresh();
    expect((float) $fresh->credito_campanha_restante)->toBe(12.0)
        ->and((float) $fresh->trial_credits_remaining)->toBe(10.0)
        ->and((float) $fresh->credits)->toBe(22.0);
});

it('INERTE: campanha zero debita exatamente como antes', function () {
    $user = User::factory()->create(['credits' => 50, 'trial_credits_remaining' => 10, 'trial_credits_granted' => 10]);
    expect((float) $user->fresh()->credito_campanha_restante)->toBe(0.0);

    $tx = $this->servico->debitar($user, 15.00, 'consulta_lote', 'x');

    $fresh = $user->fresh();
    expect((float) $fresh->credits)->toBe(35.0)
        ->and((float) $fresh->trial_credits_remaining)->toBe(0.0)
        ->and((float) $fresh->credito_campanha_restante)->toBe(0.0)
        ->and($fresh->credito_campanha_expira_em)->toBeNull()
        ->and($tx->type)->toBe('consulta_lote')
        ->and((float) $tx->amount)->toBe(-15.0)
        ->and((float) $tx->balance_after)->toBe(35.0);

    // Sem trial: só o pago cai.
    $pago = User::factory()->create(['credits' => 50]);
    $this->servico->debitar($pago, 15.00, 'consulta_lote');
    expect((float) $pago->fresh()->credits)->toBe(35.0)->and((float) $pago->fresh()->trial_credits_remaining)->toBe(0.0);
    expect(SaldoTransacao::where('user_id', $pago->id)->count())->toBe(1);
});

it('expira o que sobrou e lanca no extrato', function () {
    $user = User::factory()->create(['credits' => 5]);
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');
    $this->servico->debitar($user, 12.00, 'consulta_lote');

    // Ainda dentro da validade: nada expira.
    expect($this->servico->expirarCreditoCampanha($user))->toBe(0.0);

    $this->travelTo(now()->addDays(31));
    expect($this->servico->expirarCreditoCampanha($user))->toBe(8.0);

    $fresh = $user->fresh();
    expect((float) $fresh->credito_campanha_restante)->toBe(0.0)
        ->and((float) $fresh->credits)->toBe(5.0);
    $tx = SaldoTransacao::where('user_id', $user->id)->latest('id')->first();
    expect($tx->type)->toBe('credito_campanha_expiracao')->and((float) $tx->amount)->toBe(-8.0);

    // Idempotente.
    expect($this->servico->expirarCreditoCampanha($user))->toBe(0.0);
});

it('o comando trial:expirar-saldo expira a campanha vencida e respeita a vigente', function () {
    $vencido = User::factory()->create(['credits' => 0]);
    $vigente = User::factory()->create(['credits' => 0]);
    $this->servico->concederCreditoCampanha($vencido, 20.00, 'Campanha');
    $this->servico->concederCreditoCampanha($vigente, 20.00, 'Campanha');
    $vencido->forceFill(['credito_campanha_expira_em' => now()->subMinute()])->save();

    $this->artisan('trial:expirar-saldo')->assertSuccessful();

    expect((float) $vencido->fresh()->credito_campanha_restante)->toBe(0.0)
        ->and((float) $vencido->fresh()->credits)->toBe(0.0)
        ->and((float) $vigente->fresh()->credito_campanha_restante)->toBe(20.0);
});

it('nao depende de trial.aprovacao_manual e nao afrouxa a guarda do bonus antigo', function () {
    config(['trial.aprovacao_manual' => true]);
    $user = User::factory()->create(['credits' => 0]);

    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');

    expect((float) $user->fresh()->credito_campanha_restante)->toBe(20.0);
    expect(fn () => $this->servico->concederBonusQualificacao($user, 5.00, 'x'))->toThrow(RuntimeException::class);
    expect(fn () => $this->servico->grantTrial($user, 5.00, now()->addDay()))->toThrow(LogicException::class);
});

it('o comando conclui sem consultar a coluna quando o delta ainda nao foi aplicado', function () {
    \Illuminate\Support\Facades\Schema::table('users', function ($t) {
        $t->dropColumn(['credito_campanha_restante', 'credito_campanha_expira_em']);
    });
    expect(\Illuminate\Support\Facades\Schema::hasColumn('users', 'credito_campanha_restante'))->toBeFalse();

    $this->artisan('trial:expirar-saldo')->assertSuccessful();
});

it('fixa ordem E particao: campanha 20 + trial 10, debito 25 -> campanha 0 e trial 5', function () {
    $user = User::factory()->create(['credits' => 10, 'trial_credits_remaining' => 10, 'trial_credits_granted' => 10]);
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');

    $this->servico->debitar($user, 25.00, 'consulta_lote');

    $fresh = $user->fresh();
    expect((float) $fresh->credito_campanha_restante)->toBe(0.0)
        ->and((float) $fresh->trial_credits_remaining)->toBe(5.0)
        ->and((float) $fresh->credits)->toBe(5.0);
});

it('mantem campanha + trial <= credits depois de debito, estorno e chargeback', function () {
    $invariante = fn (User $u) => (float) $u->fresh()->credito_campanha_restante + (float) $u->fresh()->trial_credits_remaining
        <= (float) $u->fresh()->credits + 0.001;

    $user = User::factory()->create(['credits' => 10, 'trial_credits_remaining' => 10, 'trial_credits_granted' => 10]);
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');
    $origem = User::factory()->create();

    $this->servico->debitar($user, 25.00, 'consulta_lote', null, $origem);
    expect($invariante($user))->toBeTrue();

    $this->servico->add($user, 25.00, 'consulta_refund', null, $origem);
    expect($invariante($user))->toBeTrue();

    // Chargeback maior que o dinheiro pago: campanha e trial têm de ser aparados ao saldo.
    $this->servico->estornarCompra($user, 28.00, 'chargeback', User::factory()->create());
    $fresh = $user->fresh();
    expect($invariante($user))->toBeTrue()
        ->and((float) $fresh->credits)->toBe(2.0)
        ->and((float) $fresh->credito_campanha_restante + (float) $fresh->trial_credits_remaining)->toBeLessThanOrEqual(2.0);
});

it('chargeback com saldo zerado nao deixa campanha pendurada para expirar dinheiro pago', function () {
    $user = User::factory()->create(['credits' => 0]);
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');

    $this->servico->estornarCompra($user, 20.00, 'chargeback', User::factory()->create());

    expect((float) $user->fresh()->credito_campanha_restante)->toBe(0.0);
});

it('estorno de debito pago com campanha volta para a campanha, nao para o trial', function () {
    $user = User::factory()->create(['credits' => 10, 'trial_credits_remaining' => 10, 'trial_credits_granted' => 15, 'bonus_expira_em' => now()->addDays(5)]);
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');
    $origem = User::factory()->create();

    // Trial com espaço (granted 15, remaining 10); débito de 8 sai todo da campanha.
    $this->servico->debitar($user, 8.00, 'consulta_lote', null, $origem);
    $this->servico->add($user, 8.00, 'consulta_refund', null, $origem);

    $fresh = $user->fresh();
    expect((float) $fresh->credito_campanha_restante)->toBe(20.0)
        ->and((float) $fresh->trial_credits_remaining)->toBe(10.0)
        ->and((float) $fresh->credits)->toBe(30.0);
});

it('estorno de debito misto reparte campanha e trial pela proporcao paga', function () {
    $user = User::factory()->create(['credits' => 10, 'trial_credits_remaining' => 10, 'trial_credits_granted' => 10, 'bonus_expira_em' => now()->addDays(5)]);
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');
    $origem = User::factory()->create();

    $this->servico->debitar($user, 25.00, 'consulta_lote', null, $origem); // 20 campanha + 5 trial
    $this->servico->add($user, 25.00, 'consulta_refund', null, $origem);

    $fresh = $user->fresh();
    expect((float) $fresh->credito_campanha_restante)->toBe(20.0)
        ->and((float) $fresh->trial_credits_remaining)->toBe(10.0);
});

it('estorno nao repoe campanha depois de vencida e registra concedido/expirado', function () {
    $user = User::factory()->create(['credits' => 0]);
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');
    $origem = User::factory()->create();
    $this->servico->debitar($user, 5.00, 'consulta_lote', null, $origem);

    $this->travelTo(now()->addDays(31));
    expect($this->servico->expirarCreditoCampanha($user))->toBe(15.0);
    $this->servico->add($user, 5.00, 'consulta_refund', null, $origem);

    $fresh = $user->fresh();
    expect((float) $fresh->credito_campanha_concedido)->toBe(20.0)
        ->and((float) $fresh->credito_campanha_expirado)->toBe(15.0)
        ->and((float) $fresh->credito_campanha_restante)->toBe(0.0)
        ->and((float) $fresh->credits)->toBe(5.0);
});

it('credito_campanha_restante e float como os irmaos do trial', function () {
    $user = User::factory()->create(['credits' => 0]);
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');

    expect($user->fresh()->credito_campanha_restante)->toBeFloat();
});

it('fecha a identidade contabil: concedido = restante + gasto liquido + expirado + estornado', function () {
    $liquido = fn (User $u) => (float) SaldoTransacao::where('user_id', $u->id)->where('amount', '<', 0)->sum('valor_campanha')
        - (float) SaldoTransacao::where('user_id', $u->id)->where('amount', '>', 0)->sum('valor_campanha');
    $fecha = function (User $u) use ($liquido) {
        $f = $u->fresh();

        return round((float) $f->credito_campanha_concedido
            - ((float) $f->credito_campanha_restante + $liquido($u) + (float) $f->credito_campanha_expirado + (float) $f->credito_campanha_estornado), 2);
    };

    $user = User::factory()->create(['credits' => 0]);
    $origem = User::factory()->create();
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');   // concedido 20
    $this->servico->debitar($user, 12.00, 'consulta_lote', null, $origem); // gasto 12
    $this->servico->add($user, 4.00, 'consulta_refund', null, $origem);    // volta 4 -> liquido 8
    expect($fecha($user))->toBe(0.0);

    $this->servico->estornarCompra($user, 5.00, 'chargeback', User::factory()->create()); // credits 12-5=7, campanha 12->7: estornado 5
    $f = $user->fresh();
    expect((float) $f->credito_campanha_estornado)->toBe(5.0)
        ->and((float) $f->credito_campanha_restante)->toBe(7.0)
        ->and($fecha($user))->toBe(0.0);

    $this->travelTo(now()->addDays(31));
    $this->servico->expirarCreditoCampanha($user);
    $f = $user->fresh();
    expect((float) $f->credito_campanha_expirado)->toBe(7.0)
        ->and((float) $f->credito_campanha_restante)->toBe(0.0)
        ->and($fecha($user))->toBe(0.0);
});

it('um SEGUNDO estorno do mesmo debito nao repoe nada', function () {
    $user = User::factory()->create(['credits' => 0]);
    $origem = User::factory()->create();
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');
    $this->servico->debitar($user, 8.00, 'consulta_lote', null, $origem);

    $this->servico->add($user, 8.00, 'consulta_refund', null, $origem);
    expect((float) $user->fresh()->credito_campanha_restante)->toBe(20.0);

    $this->servico->add($user, 8.00, 'consulta_refund', null, $origem);
    $f = $user->fresh();
    expect((float) $f->credito_campanha_restante)->toBe(20.0)
        ->and((float) $f->credits)->toBe(28.0);
});

it('expira com credits menor que o restante e a identidade ainda fecha', function () {
    $user = User::factory()->create(['credits' => 0]);
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');
    // Anomalia forçada: saldo sem lastro para a campanha inteira.
    $user->forceFill(['credits' => 6])->save();

    $this->travelTo(now()->addDays(31));
    expect($this->servico->expirarCreditoCampanha($user))->toBe(6.0);

    $f = $user->fresh();
    expect((float) $f->credito_campanha_expirado)->toBe(20.0)
        ->and((float) $f->credito_campanha_restante)->toBe(0.0)
        ->and((float) $f->credits)->toBe(0.0)
        ->and((float) $f->credito_campanha_concedido)->toBe((float) $f->credito_campanha_restante + (float) $f->credito_campanha_expirado);
});

it('estorno maior que o espaco repoe so o que cabe e valor_campanha registra o real', function () {
    $user = User::factory()->create(['credits' => 0]);
    $origem = User::factory()->create();
    $this->servico->concederCreditoCampanha($user, 20.00, 'Campanha');
    $this->servico->debitar($user, 8.00, 'consulta_lote', null, $origem); // restante 12, espaco 8
    $this->servico->add($user, 5.00, 'consulta_refund', null, $origem);   // volta 5, espaco 3
    $this->servico->add($user, 8.00, 'consulta_refund', null, $origem);   // fatia 8 > espaco 3

    $f = $user->fresh();
    expect((float) $f->credito_campanha_restante)->toBe(20.0);
    $ultimo = SaldoTransacao::where('user_id', $user->id)->latest('id')->first();
    expect((float) $ultimo->amount)->toBe(8.0)->and((float) $ultimo->valor_campanha)->toBe(3.0);
});
