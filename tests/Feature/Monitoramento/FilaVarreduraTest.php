<?php

use App\Jobs\VarrerLoteMonitoradoJob;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Fila da varredura (2026-10-01): o comando DESPACHA por origem em vez de varrer síncrono no
 * scheduler. Spec: docs/produtos/monitoramento-processos/fila-varredura.md.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjal_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', 'https://esaj.test');
    config()->set('consultas.providers.esaj.portais.tjal', 'https://tjal.test');
});

function filaVencido(User $user, string $numero, int $atrasoMin = 30): Processo
{
    return Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'tribunal' => Processo::tribunalDoNumero($numero),
        'grau' => 1,
        'monitorado' => true,
        'monitorado_desde' => now()->subDays(5),
        'frequencia_dias' => 1,
        'proxima_varredura_em' => now()->subMinutes($atrasoMin),
    ]);
}

test('despacha um job por origem, na fila monitoramento', function () {
    Queue::fake();
    $user = User::factory()->create();
    $a = filaVencido($user, '10034807520248260115');
    $b = filaVencido($user, '10034817520248260115');
    $c = filaVencido($user, '07004856320218020010');

    $this->artisan('monitoramento:varrer-processos')->assertSuccessful();

    Queue::assertPushedOn('monitoramento', VarrerLoteMonitoradoJob::class);
    $jobs = Queue::pushed(VarrerLoteMonitoradoJob::class);

    expect($jobs)->toHaveCount(2)
        ->and($jobs->map(fn ($j) => $j->origem)->sort()->values()->all())->toBe(['esaj:8.02', 'esaj:8.26'])
        ->and($jobs->firstWhere('origem', 'esaj:8.26')->processoIds)->toEqualCanonicalizing([$a->id, $b->id])
        ->and($jobs->firstWhere('origem', 'esaj:8.02')->processoIds)->toBe([$c->id]);
});

test('processo já despachado não é despachado de novo no tick seguinte', function () {
    Queue::fake();
    filaVencido(User::factory()->create(), '10034807520248260115');

    $this->artisan('monitoramento:varrer-processos');
    $this->artisan('monitoramento:varrer-processos');

    Queue::assertPushed(VarrerLoteMonitoradoJob::class, 1);
});

test('prazo aberto passa na frente do atraso', function () {
    Queue::fake();
    $user = User::factory()->create();
    filaVencido($user, '10034807520248260115', atrasoMin: 300);
    $comPrazo = filaVencido($user, '07004856320218020010', atrasoMin: 10);
    ProcessoMovimentacao::create([
        'processo_id' => $comPrazo->id, 'data' => now()->subDays(2)->toDateString(),
        'texto' => 'Prazo: 15 dias', 'hash' => sha1('x'), 'prazo_inicio_em' => now()->subDays(2)->toDateString(),
    ]);

    $this->artisan('monitoramento:varrer-processos', ['--limite' => 1]);

    expect(Queue::pushed(VarrerLoteMonitoradoJob::class)->first()->processoIds)->toBe([$comPrazo->id]);
});

test('a rodada registra o atraso da fila', function () {
    Queue::fake();
    $user = User::factory()->create();
    filaVencido($user, '10034807520248260115', atrasoMin: 30);
    filaVencido($user, '07004856320218020010', atrasoMin: 90);

    $this->artisan('monitoramento:varrer-processos');

    $metricas = Cache::get('monitoramento:fila:ultima');

    expect($metricas['vencidos'])->toBe(2)
        ->and($metricas['despachados'])->toBe(2)
        ->and($metricas['jobs'])->toBe(2)
        ->and($metricas['atraso_max_min'])->toBeGreaterThanOrEqual(89);
});

test('uma origem por vez, e a marca de despacho some no fim do job', function () {
    $user = User::factory()->create();
    $p = filaVencido($user, '10034807520248260115');
    $p->update(['monitorado' => false]);
    Cache::put('monitoramento:despachado:'.$p->id, true, 3600);

    $job = new VarrerLoteMonitoradoJob('esaj:8.26', [$p->id]);

    expect($job->middleware()[0])->toBeInstanceOf(WithoutOverlapping::class)
        ->and($job->middleware()[0]->key)->toContain('esaj:8.26');

    app()->call([$job, 'handle']);

    expect(Cache::has('monitoramento:despachado:'.$p->id))->toBeFalse();
});

/**
 * Varredura que anota os grupos lidos e gasta, em cada um, mais que o orçamento do job inteiro —
 * o PJe do TJMG em 27/10/2026, quando uma leitura de 1,8 s levou 162,8 s.
 */
function filaVarreduraLenta(array &$lidos): void
{
    $mock = Mockery::mock(App\Services\Monitoramento\VarreduraProcessos::class);
    $mock->shouldReceive('executar')->andReturnUsing(function ($grupo) use (&$lidos) {
        $lidos[] = $grupo->pluck('id')->all();
        Illuminate\Support\Carbon::setTestNow(now()->addSeconds(VarrerLoteMonitoradoJob::ORCAMENTO_SEGUNDOS + 1));

        return ['chamadas' => 1, 'movimentacoes_novas' => 0];
    });
    app()->instance(App\Services\Monitoramento\VarreduraProcessos::class, $mock);
}

test('estourado o orçamento, o job não começa outro grupo: o resto segue num job novo, sem cobrança', function () {
    Illuminate\Support\Facades\Bus::fake();
    $user = User::factory()->create();
    app(App\Services\SaldoService::class)->add($user, 100, 'manual_add');
    $a = filaVencido($user, '10034807520248260115');
    $b = filaVencido($user, '10034817520248260115');
    $c = filaVencido($user, '10034827520248260115');
    foreach ([$a, $b, $c] as $p) {
        Cache::put(VarrerLoteMonitoradoJob::MARCA.$p->id, true, 3600);
    }
    $lidos = [];
    filaVarreduraLenta($lidos);

    app()->call([new VarrerLoteMonitoradoJob('esaj:8.26', [$a->id, $b->id, $c->id]), 'handle']);

    expect($lidos)->toHaveCount(1)
        ->and(App\Models\SaldoTransacao::where('type', 'monitoramento_processo')->count())->toBe(1)
        ->and(Cache::has(VarrerLoteMonitoradoJob::MARCA.$lidos[0][0]))->toBeFalse();
    $restantes = array_values(array_diff([$a->id, $b->id, $c->id], $lidos[0]));
    foreach ($restantes as $id) {
        expect(Cache::has(VarrerLoteMonitoradoJob::MARCA.$id))->toBeTrue();
    }
    Illuminate\Support\Facades\Bus::assertDispatched(VarrerLoteMonitoradoJob::class, fn ($j) => $j->origem === 'esaj:8.26'
        && $j->prepago === false && $j->processoIds == $restantes);
});

test('no lote pré-pago o resto também segue pré-pago, com o valor guardado na linha', function () {
    Illuminate\Support\Facades\Bus::fake();
    $user = User::factory()->create();
    $a = filaVencido($user, '10034807520248260115');
    $b = filaVencido($user, '10034817520248260115');
    VarrerLoteMonitoradoJob::marcarPrepago($a, 1.0, false);
    VarrerLoteMonitoradoJob::marcarPrepago($b, 1.0, false);
    $lidos = [];
    filaVarreduraLenta($lidos);

    app()->call([new VarrerLoteMonitoradoJob('esaj:8.26', [$a->id, $b->id], true), 'handle']);

    $resto = $lidos[0] === [$a->id] ? $b : $a;
    expect($lidos)->toHaveCount(1)
        ->and((float) $resto->fresh()->prepago_valor)->toBe(1.0);
    Illuminate\Support\Facades\Bus::assertDispatched(VarrerLoteMonitoradoJob::class, fn ($j) => $j->prepago === true
        && $j->processoIds === [$resto->id]);
});
