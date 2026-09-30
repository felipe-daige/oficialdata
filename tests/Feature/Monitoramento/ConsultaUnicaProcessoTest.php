<?php

use App\Jobs\ConsultarProcessoUmaVezJob;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Monitoramento\PrecoMonitoramento;
use App\Services\Monitoramento\ProgressoVarredura;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Consulta ÚNICA de um processo (2026-09-30, decisão do Felipe): o processo que veio pela OAB é
 * lido no tribunal UMA vez — ficha e movimentações — sem ligar o monitoramento recorrente. Cobra
 * uma verificação e estorna se o tribunal não responder, pelo mesmo motor do monitoramento.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);
    $this->user = User::factory()->create();
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    $this->p = Processo::create(['user_id' => $this->user->id, 'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224', 'tribunal' => '8.26', 'grau' => 1, 'monitorado' => false]);
    $this->preco = app(PrecoMonitoramento::class)->porVarreduraDe($this->user,
        app(PrecoMonitoramento::class)->chaveFonteDe('00419136220068260224', 1));
});

function saldoDe(User $u): float
{
    return app(SaldoService::class)->getBalance($u->fresh());
}

it('consulta coberta: cobra UMA verificação, põe na espera e despacha — sem ligar o monitoramento', function () {
    Bus::fake([ConsultarProcessoUmaVezJob::class]);

    $this->actingAs($this->user)->postJson("/app/processos/{$this->p->id}/consultar")
        ->assertOk()->assertJson(['ok' => true]);

    expect(saldoDe($this->user))->toBe(round(100 - $this->preco, 2))
        ->and(ProgressoVarredura::ler($this->user->id, $this->p->id)['concluido'])->toBeFalse()
        ->and($this->p->fresh()->monitorado)->toBeFalse();
    Bus::assertDispatched(ConsultarProcessoUmaVezJob::class, fn ($j) => $j->processoId === $this->p->id);
});

it('clique repetido não cobra duas vezes', function () {
    Bus::fake([ConsultarProcessoUmaVezJob::class]);

    $this->actingAs($this->user)->postJson("/app/processos/{$this->p->id}/consultar")->assertOk();
    $this->actingAs($this->user)->postJson("/app/processos/{$this->p->id}/consultar")->assertOk()->assertJson(['ok' => true]);

    expect(saldoDe($this->user))->toBe(round(100 - $this->preco, 2));
    Bus::assertDispatchedTimes(ConsultarProcessoUmaVezJob::class, 1);
});

it('tribunal não atendido: explica e não cobra', function () {
    Bus::fake([ConsultarProcessoUmaVezJob::class]);
    config()->set('advocacia.fontes_publicas_liberadas', []);

    $this->actingAs($this->user)->postJson("/app/processos/{$this->p->id}/consultar")
        ->assertStatus(422)->assertJson(['ok' => false]);

    expect(saldoDe($this->user))->toBe(100.0);
    Bus::assertNotDispatched(ConsultarProcessoUmaVezJob::class);
});

it('sem saldo: recusa antes de qualquer coisa', function () {
    Bus::fake([ConsultarProcessoUmaVezJob::class]);
    $pobre = User::factory()->create();
    $p = Processo::create(['user_id' => $pobre->id, 'numero_cnj' => '15058994220208260344',
        'numero_formatado' => '1505899-42.2020.8.26.0344', 'tribunal' => '8.26', 'grau' => 1, 'monitorado' => false]);

    $this->actingAs($pobre)->postJson("/app/processos/{$p->id}/consultar")
        ->assertStatus(422)->assertJsonFragment(['ok' => false]);

    Bus::assertNotDispatched(ConsultarProcessoUmaVezJob::class);
});

it('processo de outra conta é 404', function () {
    Bus::fake([ConsultarProcessoUmaVezJob::class]);

    $this->actingAs(User::factory()->create())->postJson("/app/processos/{$this->p->id}/consultar")->assertNotFound();
});

it('o job lê o tribunal, grava ficha e movimentações e fecha a espera', function () {
    $raw = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/tjsp_primeiro_grau_p1.json')), true);
    app()->instance(ConsultaProvider::class, new class($raw) implements ConsultaProvider
    {
        public function __construct(private array $raw) {}

        public function nome(): string
        {
            return 'fake';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            return new RespostaProvider('sucesso', 200, $this->raw, null);
        }
    });
    app(ProgressoVarredura::class)->fila([$this->p]);

    (new ConsultarProcessoUmaVezJob($this->p->id))->handle(app(\App\Services\Monitoramento\VarreduraProcessos::class));

    expect(ProcessoMovimentacao::where('processo_id', $this->p->id)->count())->toBeGreaterThan(0)
        ->and($this->p->fresh()->monitorado)->toBeFalse()
        ->and(ProgressoVarredura::ler($this->user->id, $this->p->id)['concluido'])->toBeTrue();
});

it('o job estorna quando o tribunal não responde', function () {
    app()->instance(ConsultaProvider::class, new class implements ConsultaProvider
    {
        public function nome(): string
        {
            return 'fake';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            return new RespostaProvider('retry', 0, [], 'fora');
        }
    });
    Bus::fake([ConsultarProcessoUmaVezJob::class]);
    $this->actingAs($this->user)->postJson("/app/processos/{$this->p->id}/consultar")->assertOk();

    (new ConsultarProcessoUmaVezJob($this->p->id))->handle(app(\App\Services\Monitoramento\VarreduraProcessos::class));

    expect(saldoDe($this->user))->toBe(100.0);
});
