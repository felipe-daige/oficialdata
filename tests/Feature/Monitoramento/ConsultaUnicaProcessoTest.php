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

it('varredura do agendador já em curso: o botão acompanha e não cobra de novo', function () {
    Bus::fake([ConsultarProcessoUmaVezJob::class]);
    app(ProgressoVarredura::class)->consultando([$this->p], 'TJSP');

    $this->actingAs($this->user)->postJson("/app/processos/{$this->p->id}/consultar")
        ->assertOk()->assertJson(['ok' => true, 'ja_em_andamento' => true]);

    expect(saldoDe($this->user))->toBe(100.0);
    Bus::assertNotDispatched(ConsultarProcessoUmaVezJob::class);
});

it('espera emperrada há mais de 15 minutos não trava o botão para sempre', function () {
    Bus::fake([ConsultarProcessoUmaVezJob::class]);
    $this->travel(-20)->minutes();
    app(ProgressoVarredura::class)->consultando([$this->p], 'TJSP');
    $this->travelBack();

    $this->actingAs($this->user)->postJson("/app/processos/{$this->p->id}/consultar")
        ->assertOk()->assertJsonMissing(['ja_em_andamento' => true]);

    Bus::assertDispatched(ConsultarProcessoUmaVezJob::class);
});

it('processo monitorado: reserva a varredura para o agendador não cobrar a mesma leitura', function () {
    Bus::fake([ConsultarProcessoUmaVezJob::class]);
    $this->p->update(['monitorado' => true, 'proxima_varredura_em' => now()->subMinute()]);

    $this->actingAs($this->user)->postJson("/app/processos/{$this->p->id}/consultar")->assertOk();

    expect(app(\App\Services\Monitoramento\CobrancaMonitoramento::class)->cobrarProcesso($this->p->fresh()))
        ->toBe(\App\Services\Monitoramento\CobrancaMonitoramento::AGENDADA)
        ->and(saldoDe($this->user))->toBe(round(100 - $this->preco, 2));
});

it('processo monitorado com varredura já agendada adiante: não adianta a data', function () {
    Bus::fake([ConsultarProcessoUmaVezJob::class]);
    $depois = now()->addDays(3)->startOfMinute();
    $this->p->update(['monitorado' => true, 'proxima_varredura_em' => $depois]);

    $this->actingAs($this->user)->postJson("/app/processos/{$this->p->id}/consultar")->assertOk();

    expect($this->p->fresh()->proxima_varredura_em->equalTo($depois))->toBeTrue();
});

it('a tela do processo oferece "Consultar agora" com o preço antes do clique', function () {
    // O preço vai no selo de consumo ao lado do botão (24/12/2026).
    $valor = $this->preco == 0 ? 'Grátis' : \App\Support\Dinheiro::brl((float) $this->preco);

    $this->actingAs($this->user)->get("/app/processos/{$this->p->id}")
        ->assertOk()
        ->assertSee('data-consultar-agora="'.$this->p->id.'"', false)
        ->assertSeeInOrder(['Consultar Agora', '<span class="seloPalavra">'.$valor.'</span>'], false)
        ->assertSee('window.consultarProcessoAgora = function', false);
});

it('processo monitorado: o botão vira "Verificar Agora"', function () {
    $this->p->update(['monitorado' => true, 'proxima_varredura_em' => now()->addDay()]);

    $this->actingAs($this->user)->get("/app/processos/{$this->p->id}")
        ->assertOk()->assertSee('Verificar Agora', false)->assertDontSee('Consultar Agora', false);
});

it('tribunal não atendido: botão desabilitado com o motivo, sem rota de cobrança', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    $motivo = app(\App\Services\Monitoramento\TribunalRouter::class)->motivoNaoCobre($this->p->numero_cnj, 1);

    $this->actingAs($this->user)->get("/app/processos/{$this->p->id}")
        ->assertOk()
        ->assertSee('Consultar Agora, Indisponível', false)
        ->assertSee('title="'.e($motivo).'"', false)
        ->assertDontSee('data-consultar-agora=', false);
});

it('consulta em andamento: o botão sai desabilitado, dizendo que está consultando', function () {
    app(ProgressoVarredura::class)->consultando([$this->p], 'TJSP');

    $html = $this->actingAs($this->user)->get("/app/processos/{$this->p->id}")->assertOk()->getContent();

    expect($html)->toMatch('/<button[^>]*data-consultar-agora="'.$this->p->id.'"[^>]*data-em-andamento[^>]*disabled/')
        ->toContain('Consultando o tribunal…')
        // O rótulo normal só sobrevive no `data-rotulo` (para voltar), nunca como texto do botão.
        ->not->toMatch('/>\s*Consultar Agora\s*</');
});

it('logo depois do clique, antes do job escrever a espera, o botão já sai travado', function () {
    \Illuminate\Support\Facades\Cache::add(\App\Services\Monitoramento\ConsultaUnicaProcesso::chaveTrava($this->p), true, now()->addMinutes(15));

    $this->actingAs($this->user)->get("/app/processos/{$this->p->id}")->assertOk()->assertSee('Consultando o tribunal…');
});

it('espera emperrada há mais de 15 minutos não deixa o botão desabilitado', function () {
    $this->travel(-20)->minutes();
    app(ProgressoVarredura::class)->consultando([$this->p], 'TJSP');
    $this->travelBack();

    $this->actingAs($this->user)->get("/app/processos/{$this->p->id}")->assertOk()
        ->assertSee('Consultar Agora', false)->assertDontSee('Consultando o tribunal…')->assertDontSee('data-em-andamento', false);
});
