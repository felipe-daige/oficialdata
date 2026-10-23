<?php

use App\Jobs\VarrerLoteMonitoradoJob;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\DespachoVarredura;
use App\Services\Monitoramento\RegistroExecucaoMonitoramento;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Varredura pré-paga (2026-10-21): a confirmação do lote colado cobra no pedido e grava o valor em
 * `processos.prepago_valor`; quem lê depois passa pela `cobrarProcesso`, que CONSOME esse valor em
 * vez de debitar. Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjal_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', 'https://esaj.test');
    config()->set('consultas.providers.esaj.portais.tjal', 'https://tjal.test');
});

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

/** Estado do banco depois de uma confirmação, sem passar pelo helper que o grava. */
function prepagoNoBanco(Processo $processo, float $valor, bool $mensalidade): void
{
    DB::table('processos')->where('id', $processo->id)->update(['prepago_valor' => $valor, 'prepago_mensalidade' => $mensalidade]);
}

/** Mock da varredura que guarda os ids de cada grupo entregue a `executar`. */
function prepagoVarreduraQueRegistra(array &$grupos, int $vezes): void
{
    $mock = Mockery::mock(VarreduraProcessos::class);
    $mock->shouldReceive('executar')->times($vezes)->andReturnUsing(function ($grupo) use (&$grupos) {
        $grupos[] = $grupo->pluck('id')->all();

        return ['chamadas' => 1, 'movimentacoes_novas' => 0];
    });
    app()->instance(VarreduraProcessos::class, $mock);
}

function prepagoLinhaDaTrilha(int $processoId): ?object
{
    return DB::table('monitoramento_execucoes')->where('tipo', 'processo')->where('alvo_id', $processoId)->first();
}

test('cobrarProcesso consome o pré-pago: COBRADO sem débito, colunas zeradas e trilha com o valor', function () {
    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 100, 'manual_add');
    $saldoAntes = app(SaldoService::class)->getBalance($user->fresh());
    // A reserva de 15 min da confirmação ainda vale: o pré-pago vem ANTES dela.
    $verificacao = prepagoProcesso($user, '10034807520248260115');
    $mensal = prepagoProcesso($user, '10034817520248260115');
    prepagoNoBanco($verificacao, 0.75, false);
    prepagoNoBanco($mensal, 4.9, true);

    $cobranca = app(CobrancaMonitoramento::class);

    expect($cobranca->cobrarProcesso($verificacao))->toBe(CobrancaMonitoramento::COBRADO)
        ->and($cobranca->cobrarProcesso($mensal))->toBe(CobrancaMonitoramento::COBRADO)
        // Consumido: um segundo executor encontra a reserva e vai embora.
        ->and($cobranca->cobrarProcesso($verificacao))->toBe(CobrancaMonitoramento::AGENDADA)
        ->and(app(SaldoService::class)->getBalance($user->fresh()))->toBe($saldoAntes)
        ->and(SaldoTransacao::where('type', 'monitoramento_processo')->count())->toBe(0);

    foreach ([$verificacao, $mensal] as $p) {
        $p->refresh();
        expect($p->prepago_valor)->toBeNull()->and($p->prepago_mensalidade)->toBeNull()
            ->and($p->proxima_varredura_em->isFuture())->toBeTrue();
    }

    // A leitura grava a cobrança que o consumo anotou.
    app(RegistroExecucaoMonitoramento::class)->processos(collect([$verificacao, $mensal]), null, RegistroExecucaoMonitoramento::SEM_NOVIDADE, now()->subMinute());
    expect((float) prepagoLinhaDaTrilha($verificacao->id)->valor_cobrado)->toBe(0.75)
        ->and(prepagoLinhaDaTrilha($verificacao->id)->cobranca)->toBe(RegistroExecucaoMonitoramento::COBRANCA_VERIFICACAO)
        ->and((float) prepagoLinhaDaTrilha($mensal->id)->valor_cobrado)->toBe(4.9)
        ->and(prepagoLinhaDaTrilha($mensal->id)->cobranca)->toBe(RegistroExecucaoMonitoramento::COBRANCA_MENSALIDADE);
});

test('tribunal sem cobertura mantém o pré-pago para quando ela voltar', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    $user = User::factory()->create();
    $p = prepagoProcesso($user, '07004856320218020010');
    prepagoNoBanco($p, 0.6, false);
    $grupos = [];
    prepagoVarreduraQueRegistra($grupos, 0);

    expect(app(CobrancaMonitoramento::class)->cobrarProcesso($p))->toBe(CobrancaMonitoramento::SEM_COBERTURA);

    app()->call([new VarrerLoteMonitoradoJob('esaj:8.02', [$p->id], true), 'handle']);

    expect((float) $p->fresh()->prepago_valor)->toBe(0.6)
        ->and(SaldoTransacao::where('type', 'monitoramento_processo_refund')->count())->toBe(0);
});

test('job pré-pago lê só quem tem pré-pago, sem cobrar', function () {
    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 100, 'manual_add');
    $saldoAntes = app(SaldoService::class)->getBalance($user->fresh());
    $p1 = prepagoProcesso($user, '10034807520248260115');
    $p2 = prepagoProcesso($user, '10034817520248260115');
    VarrerLoteMonitoradoJob::marcarPrepago($p1, 1.0, false);
    $grupos = [];
    prepagoVarreduraQueRegistra($grupos, 1);

    app()->call([new VarrerLoteMonitoradoJob('esaj:8.26', [$p1->id, $p2->id], true), 'handle']);

    // p2 não tem pré-pago e está com a reserva de outro executor: AGENDADA, não lê.
    expect($grupos)->toBe([[$p1->id]])
        ->and(app(SaldoService::class)->getBalance($user->fresh()))->toBe($saldoAntes)
        ->and(SaldoTransacao::where('type', 'monitoramento_processo')->count())->toBe(0)
        ->and($p1->fresh()->prepago_valor)->toBeNull();
});

test('depois de Cache::flush o job normal lê o processo pré-pago sem debitar', function () {
    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 100, 'manual_add');
    $saldoAntes = app(SaldoService::class)->getBalance($user->fresh());
    $p = prepagoProcesso($user, '10034807520248260115');
    VarrerLoteMonitoradoJob::marcarPrepago($p, 1.0, false);
    // A reserva da confirmação venceu e o cache foi limpo: o scheduler pega o processo.
    $p->update(['proxima_varredura_em' => now()->subMinute()]);
    Cache::flush();
    $grupos = [];
    prepagoVarreduraQueRegistra($grupos, 1);

    app()->call([new VarrerLoteMonitoradoJob('esaj:8.26', [$p->id]), 'handle']);

    expect($grupos)->toBe([[$p->id]])
        ->and(app(SaldoService::class)->getBalance($user->fresh()))->toBe($saldoAntes)
        ->and(SaldoTransacao::where('type', 'monitoramento_processo')->count())->toBe(0)
        ->and($p->fresh()->prepago_valor)->toBeNull();
});

test('job pré-pago com o pré-pago já consumido por outro executor não lê nem devolve', function () {
    $user = User::factory()->create();
    $p = prepagoProcesso($user, '10034807520248260115');
    VarrerLoteMonitoradoJob::marcarPrepago($p, 1.0, false);
    // O scheduler chegou primeiro e usou o que já estava pago.
    expect(app(CobrancaMonitoramento::class)->cobrarProcesso($p))->toBe(CobrancaMonitoramento::COBRADO);
    $grupos = [];
    prepagoVarreduraQueRegistra($grupos, 0);

    app()->call([new VarrerLoteMonitoradoJob('esaj:8.26', [$p->id], true), 'handle']);

    expect($grupos)->toBe([])
        ->and(SaldoTransacao::where('type', 'monitoramento_processo_refund')->count())->toBe(0)
        ->and(prepagoLinhaDaTrilha($p->id))->toBeNull();
});

test('failed devolve o valor das colunas uma vez só, mesmo chamado duas vezes', function () {
    $user = User::factory()->create();
    donoTeste($user->id);
    $p1 = prepagoProcesso($user, '10034807520248260115');
    $p2 = prepagoProcesso($user, '10034817520248260115');
    $p2->update(['cobrado_ate' => now()->addDays(30)]);
    prepagoNoBanco($p1, 0.75, false);
    prepagoNoBanco($p2, 1.5, true);
    foreach ([$p1, $p2] as $p) {
        Cache::put(VarrerLoteMonitoradoJob::MARCA.$p->id, true, 3600);
    }

    $this->travel(190)->minutes();
    $job = new VarrerLoteMonitoradoJob('x', [$p1->id, $p2->id], true);
    $job->failed(null);
    $job->failed(null);

    $linhas = SaldoTransacao::where('type', 'monitoramento_processo_refund')->get();
    expect($linhas)->toHaveCount(2)
        ->and($linhas->map(fn ($l) => round((float) $l->amount, 2))->sort()->values()->all())->toBe([0.75, 1.5])
        ->and($p1->fresh()->prepago_valor)->toBeNull()
        ->and($p2->fresh()->prepago_valor)->toBeNull()
        ->and($p2->fresh()->cobrado_ate)->toBeNull()
        ->and($p1->fresh()->proxima_varredura_em->lte(now()))->toBeTrue()
        ->and($p2->fresh()->proxima_varredura_em->lte(now()))->toBeTrue()
        ->and(Cache::has(VarrerLoteMonitoradoJob::MARCA.$p2->id))->toBeFalse();

    // Trilha: uma linha por devolução, com o valor guardado cobrado e estornado.
    $trilha = DB::table('monitoramento_execucoes')->where('tipo', 'processo')->orderBy('alvo_id')->get();
    expect($trilha)->toHaveCount(2)
        ->and($trilha->pluck('desfecho')->unique()->all())->toBe([RegistroExecucaoMonitoramento::NAO_EXECUTADA])
        ->and($trilha->map(fn ($l) => [(float) $l->valor_cobrado, (float) $l->valor_estornado, $l->cobranca])->all())
        ->toBe([[0.75, 0.75, RegistroExecucaoMonitoramento::COBRANCA_VERIFICACAO], [1.5, 1.5, RegistroExecucaoMonitoramento::COBRANCA_MENSALIDADE]]);
});

test('timeout no meio do lote: failed devolve só quem ainda tinha o pré-pago', function () {
    $user = User::factory()->create();
    donoTeste($user->id);
    // Sem cliente: cada um é um grupo (`avulso{id}`), lidos em ordem.
    $p1 = prepagoProcesso($user, '10034807520248260115');
    $p2 = prepagoProcesso($user, '10034817520248260115');
    VarrerLoteMonitoradoJob::marcarPrepago($p1, 1.0, false);
    VarrerLoteMonitoradoJob::marcarPrepago($p2, 1.0, false);
    $mock = Mockery::mock(VarreduraProcessos::class);
    $mock->shouldReceive('executar')->once()->andThrow(new RuntimeException('timeout'));
    app()->instance(VarreduraProcessos::class, $mock);
    $job = new VarrerLoteMonitoradoJob('esaj:8.26', [$p1->id, $p2->id], true);

    expect(fn () => app()->call([$job, 'handle']))->toThrow(RuntimeException::class);
    $job->failed(null);

    $linhas = SaldoTransacao::where('type', 'monitoramento_processo_refund')->get();
    expect($linhas)->toHaveCount(1)
        ->and($linhas->first()->source_id)->toBe($p2->id)
        ->and($p1->fresh()->prepago_valor)->toBeNull()
        ->and($p2->fresh()->prepago_valor)->toBeNull();
});

test('processo desligado antes do job é devolvido com o valor guardado e a trilha registra', function () {
    $user = User::factory()->create();
    donoTeste($user->id);
    $p1 = prepagoProcesso($user, '10034807520248260115');
    $p2 = prepagoProcesso($user, '10034817520248260115');
    VarrerLoteMonitoradoJob::marcarPrepago($p1, 1.0, false);
    VarrerLoteMonitoradoJob::marcarPrepago($p2, 0.6, false);
    $p2->update(['monitorado' => false]);
    $grupos = [];
    prepagoVarreduraQueRegistra($grupos, 1);

    app()->call([new VarrerLoteMonitoradoJob('x', [$p1->id, $p2->id], true), 'handle']);

    $linhas = SaldoTransacao::where('type', 'monitoramento_processo_refund')->get();
    $trilha = prepagoLinhaDaTrilha($p2->id);
    expect($grupos)->toBe([[$p1->id]])
        ->and($linhas)->toHaveCount(1)
        ->and(round((float) $linhas->first()->amount, 2))->toBe(0.6)
        ->and($linhas->first()->source_id)->toBe($p2->id)
        ->and($p2->fresh()->prepago_valor)->toBeNull()
        ->and($trilha->desfecho)->toBe(RegistroExecucaoMonitoramento::NAO_EXECUTADA)
        ->and((float) $trilha->valor_cobrado)->toBe(0.6)
        ->and((float) $trilha->valor_estornado)->toBe(0.6);
});

test('marcarPrepago grava o valor e a mensalidade nas colunas', function () {
    $p = prepagoProcesso(User::factory()->create(), '10034807520248260115');

    VarrerLoteMonitoradoJob::marcarPrepago($p, 4.9, true);

    expect((float) $p->fresh()->prepago_valor)->toBe(4.9)->and($p->fresh()->prepago_mensalidade)->toBeTrue();
});

test('job antigo desserializado nasce não pré-pago', function () {
    expect((new ReflectionProperty(VarrerLoteMonitoradoJob::class, 'prepago'))->hasDefaultValue())->toBeTrue()
        ->and((new ReflectionProperty(VarrerLoteMonitoradoJob::class, 'prepago'))->isPromoted())->toBeFalse();
});

test('despachar agrupa por origem e marca os processos', function () {
    Bus::fake();
    $user = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'nome' => 'ACME LTDA', 'razao_social' => 'ACME LTDA', 'documento' => '11444777000161']);
    $a = prepagoProcesso($user, '10034807520248260115', $cliente->id);
    $b = prepagoProcesso($user, '10034817520248260115', $cliente->id);
    $c = prepagoProcesso($user, '07004856320218020010');

    $jobs = app(DespachoVarredura::class)->despachar(collect([$a, $b, $c]), prepago: true);

    expect($jobs)->toBe(2);
    Bus::assertDispatched(VarrerLoteMonitoradoJob::class, fn ($j) => $j->prepago === true
        && $j->origem === 'esaj:8.26' && count($j->processoIds) === 2);
    Bus::assertDispatched(VarrerLoteMonitoradoJob::class, fn ($j) => $j->prepago === true
        && $j->origem === 'esaj:8.02' && $j->processoIds === [$c->id]);
    foreach ([$a, $b, $c] as $p) {
        expect(Cache::has(VarrerLoteMonitoradoJob::MARCA.$p->id))->toBeTrue();
    }
});
