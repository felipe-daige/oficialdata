<?php

use App\Jobs\ProcessarAutoTopUpJob;
use App\Models\RecargaAutomatica;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Gatilho da recarga automática por saldo baixo (`AutoTopUpTrigger`, chamado pelo débito do
 * `SaldoService`). Só a linha do Asaas dispara: o Mercado Pago saiu em 2026-10-20.
 */
function recargaGatilhoAsaas(User $user, array $over = []): RecargaAutomatica
{
    return RecargaAutomatica::create(array_merge([
        'user_id' => $user->id, 'gatilho' => 'saldo', 'gateway' => 'asaas', 'limite_creditos' => 50,
        'pacote' => 'custom', 'creditos' => 1000, 'valor' => 200, 'status' => 'ativa',
        'asaas_customer_id' => 'cus_1', 'asaas_card_token' => 'tok-1', 'cobranca_em_andamento' => false,
    ], $over));
}

it('deduct que deixa saldo < limite despacha o job', function () {
    Queue::fake();
    $user = User::factory()->create(['credits' => 60]);
    recargaGatilhoAsaas($user);
    (new SaldoService)->deduct($user, 20); // 60-20=40 < 50
    Queue::assertPushed(ProcessarAutoTopUpJob::class);
});

it('deduct que mantém saldo >= limite NÃO despacha', function () {
    Queue::fake();
    $user = User::factory()->create(['credits' => 100]);
    recargaGatilhoAsaas($user);
    (new SaldoService)->deduct($user, 20); // 80 >= 50
    Queue::assertNotPushed(ProcessarAutoTopUpJob::class);
});

it('cobranca_em_andamento bloqueia o dispatch', function () {
    Queue::fake();
    $user = User::factory()->create(['credits' => 60]);
    recargaGatilhoAsaas($user, ['cobranca_em_andamento' => true]);
    (new SaldoService)->deduct($user, 20);
    Queue::assertNotPushed(ProcessarAutoTopUpJob::class);
});

it('dentro do cooldown bloqueia o dispatch', function () {
    Queue::fake();
    config(['recarga.cooldown_minutos' => 5]);
    $user = User::factory()->create(['credits' => 60]);
    recargaGatilhoAsaas($user, ['ultima_tentativa_em' => now()->subMinutes(2)]);
    (new SaldoService)->deduct($user, 20);
    Queue::assertNotPushed(ProcessarAutoTopUpJob::class);
});

it('gatilho=tempo nunca dispara a recarga por saldo', function () {
    Queue::fake();
    $user = User::factory()->create(['credits' => 60]);
    recargaGatilhoAsaas($user, ['gatilho' => 'tempo', 'limite_creditos' => null]);
    (new SaldoService)->deduct($user, 20);
    Queue::assertNotPushed(ProcessarAutoTopUpJob::class);
});

it('recarga legada do Mercado Pago não despacha', function () {
    Queue::fake();
    $user = User::factory()->create(['credits' => 60]);
    recargaGatilhoAsaas($user, ['gateway' => 'mercadopago', 'asaas_card_token' => null, 'mp_customer_id' => 'CUS', 'mp_card_id' => 'CARD']);
    (new SaldoService)->deduct($user, 20);
    Queue::assertNotPushed(ProcessarAutoTopUpJob::class);
});

it('recarga_automaticas tem as colunas do gatilho por saldo e do cartão do Asaas', function () {
    foreach (['gatilho', 'limite_creditos', 'cobranca_em_andamento', 'ultima_tentativa_em', 'gateway', 'asaas_customer_id', 'asaas_card_token'] as $coluna) {
        expect(Schema::hasColumn('recarga_automaticas', $coluna))->toBeTrue("falta {$coluna}");
    }
});

it('config da recarga tem cooldown, teto diário e teto de valor', function () {
    expect(config('recarga.cooldown_minutos'))->toBe(5)
        ->and(config('recarga.max_por_dia'))->toBe(3)
        ->and(config('recarga.teto_centavos'))->toBe(400000);
});
