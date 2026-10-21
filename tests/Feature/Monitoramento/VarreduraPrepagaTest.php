<?php

use App\Jobs\VarrerLoteMonitoradoJob;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Monitoramento\DespachoVarredura;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Varredura pré-paga (2026-10-21): a confirmação do lote colado cobra no pedido e o job só lê.
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md.
 */
function prepagoProcesso(User $user, string $numero, ?int $clienteId = null): Processo
{
    return Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'numero_formatado' => $numero,
        'tribunal' => Processo::tribunalDoNumero($numero),
        'grau' => 1,
        'monitorado' => true,
        'cliente_id' => $clienteId,
        'monitorado_desde' => now(),
        'frequencia_dias' => 1,
        'proxima_varredura_em' => now()->addMinutes(15),
    ]);
}

test('job pré-pago não cobra e lê só quem tem a marca', function () {
    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 100, 'manual_add');
    $saldoAntes = app(SaldoService::class)->getBalance($user->fresh());
    $p1 = prepagoProcesso($user, '10034807520248260115');
    $p2 = prepagoProcesso($user, '10034817520248260115');
    Cache::put(VarrerLoteMonitoradoJob::PREPAGO.$p1->id, true, 3600);

    $lidos = [];
    $mock = Mockery::mock(VarreduraProcessos::class);
    $mock->shouldReceive('executar')->once()->andReturnUsing(function ($grupo) use (&$lidos) {
        $lidos = $grupo->pluck('id')->all();

        return ['chamadas' => 1, 'movimentacoes_novas' => 0];
    });
    app()->instance(VarreduraProcessos::class, $mock);

    app()->call([new VarrerLoteMonitoradoJob('esaj:8.26', [$p1->id, $p2->id], true), 'handle']);

    expect($lidos)->toBe([$p1->id])
        ->and(app(SaldoService::class)->getBalance($user->fresh()))->toBe($saldoAntes)
        ->and(SaldoTransacao::where('type', 'monitoramento_processo')->count())->toBe(0)
        ->and(Cache::has(VarrerLoteMonitoradoJob::PREPAGO.$p1->id))->toBeFalse();
});

test('job pré-pago que morre estorna quem não foi lido e devolve ao scheduler', function () {
    $user = User::factory()->create();
    donoTeste($user->id);
    $p1 = prepagoProcesso($user, '10034807520248260115');
    $p2 = prepagoProcesso($user, '10034817520248260115');
    foreach ([$p1, $p2] as $p) {
        // Plano de mensalidade só devolve se o pedido abriu o mês agora (`cobrado_ate` recém-gravado).
        $p->update(['cobrado_ate' => now()->addDays(\App\Services\Monitoramento\PrecoMonitoramento::DIAS_DO_MES)]);
        Cache::put(VarrerLoteMonitoradoJob::PREPAGO.$p->id, true, 3600);
        Cache::put(VarrerLoteMonitoradoJob::MARCA.$p->id, true, 3600);
    }

    (new VarrerLoteMonitoradoJob('x', [$p1->id, $p2->id], true))->failed(null);

    expect(SaldoTransacao::where('type', 'monitoramento_processo_refund')->count())->toBe(2)
        ->and($p1->fresh()->proxima_varredura_em->lte(now()))->toBeTrue()
        ->and($p2->fresh()->proxima_varredura_em->lte(now()))->toBeTrue()
        ->and(Cache::has(VarrerLoteMonitoradoJob::PREPAGO.$p1->id))->toBeFalse()
        ->and(Cache::has(VarrerLoteMonitoradoJob::MARCA.$p2->id))->toBeFalse();
});

test('job antigo desserializado nasce não pré-pago', function () {
    expect((new ReflectionProperty(VarrerLoteMonitoradoJob::class, 'prepago'))->hasDefaultValue())->toBeTrue()
        ->and((new ReflectionProperty(VarrerLoteMonitoradoJob::class, 'prepago'))->isPromoted())->toBeFalse();
});

test('despachar agrupa por origem e marca os processos', function () {
    Bus::fake();
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    $user = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'nome' => 'ACME LTDA', 'razao_social' => 'ACME LTDA', 'documento' => '11444777000161']);
    $a = prepagoProcesso($user, '10034807520248260115', $cliente->id);
    $b = prepagoProcesso($user, '10034817520248260115', $cliente->id);
    $c = prepagoProcesso($user, '10034827520248260115');

    $jobs = app(DespachoVarredura::class)->despachar(collect([$a, $b, $c]), prepago: true);

    expect($jobs)->toBe(1);
    Bus::assertDispatched(VarrerLoteMonitoradoJob::class, fn ($j) => $j->prepago === true
        && count($j->processoIds) === 3);
    foreach ([$a, $b, $c] as $p) {
        expect(Cache::has(VarrerLoteMonitoradoJob::MARCA.$p->id))->toBeTrue();
    }
});
