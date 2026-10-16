<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Processo;
use App\Models\User;
use App\Services\Monitoramento\PrecoMonitoramento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Motor de cobrança POR VERIFICAÇÃO: o Gratuito virou mensal em 2026-10-08 (ver o helper).
    gratuitoPorVerificacao();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);
    Bus::fake([VarrerProcessosJob::class]);
    Http::preventStrayRequests();
    $this->user = User::factory()->create(['credits' => 0]);
    // A pasta virou obrigatória: processo não nasce sem cliente/participante
    // (`ParteDoProcesso`). O helper dá um dono válido sem inflar a carteira — quem TESTA o
    // vínculo passa o id explícito.
    donoTeste($this->user->id);
    $this->actingAs($this->user);
    $this->numero = '00419136220068260224';
    $this->precos = Mockery::mock(PrecoMonitoramento::class)->makePartial();
    $this->precos->shouldReceive('chaveFonteDe')->andReturn('fonte_teste');
    $this->app->instance(PrecoMonitoramento::class, $this->precos);
});

test('previa mostra preco efetivo sem ativar consultar ou cobrar', function (float $preco) {
    $this->precos->shouldReceive('porVarreduraDe')->withArgs(fn ($user, $fonte) => $fonte === 'fonte_teste')
        ->andReturn($preco);
    $this->postJson('/app/processos/verificar-cobertura', ['numero' => $this->numero])
        ->assertOk()->assertJsonPath('preco_verificacao', fn ($valor) => (float) $valor === $preco)
        ->assertJsonPath('preco_inicial', fn ($valor) => (float) $valor === $preco)->assertJsonPath('consulta_inicial', true);
    expect(Processo::count())->toBe(0);
    expect((float) $this->user->fresh()->credits)->toBe(0.0);
    Bus::assertNotDispatched(VarrerProcessosJob::class);
    Http::assertNothingSent();
})->with([0.0, 0.2, 1.0]);

test('historico verificado nao custa agora mas informa cobranca futura', function () {
    $this->precos->shouldReceive('porVarreduraDe')->andReturn(0.2);
    Processo::create(['user_id' => $this->user->id, 'numero_cnj' => $this->numero,
        'numero_formatado' => Processo::formatarNumero($this->numero), 'tribunal' => '8.26',
        'monitorado' => false, 'ultima_verificacao_em' => now()]);
    $this->postJson('/app/processos/verificar-cobertura', ['numero' => $this->numero])
        ->assertOk()->assertJsonPath('preco_inicial', 0)->assertJsonPath('preco_verificacao', 0.2)
        ->assertJsonPath('consulta_inicial', false);
    Bus::assertNotDispatched(VarrerProcessosJob::class);
});

test('previa nao usa historico de outra conta para dispensar consulta inicial', function () {
    $this->precos->shouldReceive('porVarreduraDe')->andReturn(0.2);
    Processo::create(['user_id' => User::factory()->create()->id, 'numero_cnj' => $this->numero,
        'numero_formatado' => Processo::formatarNumero($this->numero), 'tribunal' => '8.26',
        'monitorado' => true, 'ultima_verificacao_em' => now()]);
    $this->postJson('/app/processos/verificar-cobertura', ['numero' => $this->numero])
        ->assertOk()->assertJsonPath('consulta_inicial', true)->assertJsonPath('ja_monitorado', false)
        ->assertJsonPath('processo_id', null);
});

test('preco alterado desde a confirmacao bloqueia ativacao antes do job', function () {
    $this->precos->shouldReceive('porVarreduraDe')->andReturn(0.2);
    $this->postJson('/app/processos/monitorar', ['numero' => $this->numero, 'preco_confirmado' => 0])
        ->assertStatus(409)->assertJsonPath('ok', false);
    expect(Processo::count())->toBe(0);
    Bus::assertNotDispatched(VarrerProcessosJob::class);
});

test('monitoramento gratuito ativa com saldo zero usando preco da fonte', function () {
    $this->precos->shouldReceive('porVarreduraDe')->withArgs(fn ($user, $fonte = null) => $fonte === null)
        ->andReturn(1.0);
    $this->precos->shouldReceive('porVarreduraDe')->withArgs(fn ($user, $fonte = null) => $fonte === 'fonte_teste')
        ->andReturn(0.0);
    $this->postJson('/app/processos/monitorar', ['numero' => $this->numero, 'preco_confirmado' => 0])
        ->assertOk()->assertJsonPath('ok', true);
    expect(Processo::where('user_id', $this->user->id)->first()->monitorado)->toBeTrue();
    Bus::assertDispatched(VarrerProcessosJob::class);
    expect((float) $this->user->fresh()->credits)->toBe(0.0);
});

test('botao apresenta gratuidade ou preco da fonte e modal explica recorrencia', function (float $preco, string $rotulo) {
    $this->precos->shouldReceive('porVarreduraDe')->andReturn($preco);
    $html = Blade::render('<x-processos.botao-monitorar :numero="$numero" rotulo="Monitorar também" />', ['numero' => $this->numero]);
    expect($html)->toContain($rotulo);
    $modal = view('autenticado.processos._modal-confirmar-monitoramento')->render();
    expect($modal)->toContain('Consulta inicial', 'Cada próxima verificação', 'Frequência automática:', 'Confirmar e monitorar');
})->with([[0.0, 'Monitorar grátis'], [0.2, 'Monitorar também · R$ 0,20/verificação']]);

test('processo com só publicações do DJEN ainda tem consulta inicial na prévia', function () {
    $this->precos->shouldReceive('porVarreduraDe')->andReturn(0.2);
    $p = Processo::create(['user_id' => $this->user->id, 'numero_cnj' => $this->numero,
        'numero_formatado' => Processo::formatarNumero($this->numero), 'tribunal' => '8.26', 'monitorado' => false]);
    \App\Models\ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => now()->subDay(), 'texto' => 'Intimação publicada no DJEN',
        'rotulo' => 'djen', 'historica' => true, 'hash' => sha1('djen'), 'tier' => \App\Models\ProcessoMovimentacao::TIER_CRITICO]);

    $this->postJson('/app/processos/verificar-cobertura', ['numero' => $this->numero])
        ->assertOk()->assertJsonPath('consulta_inicial', true);
});

test('agenda recebe unidade e frequencia do servico de monitoramento sem executar consulta', function () {
    $this->precos->shouldReceive('porVarreduraDe')->andReturn(0.2);
    $this->precos->shouldReceive('precoMonitoramentoDe')->andReturn(3.0);
    $this->precos->shouldReceive('unidadeDe')->andReturn('mês');
    $this->precos->shouldReceive('frequenciaMinimaDias')->andReturn(4);

    $this->postJson('/app/processos/verificar-cobertura', ['numero' => $this->numero])
        ->assertOk()->assertJsonPath('preco_verificacao', 0.2)
        ->assertJsonPath('monitoramento.preco', 3)
        ->assertJsonPath('monitoramento.unidade', 'mês')
        ->assertJsonPath('monitoramento.frequencia_minima_dias', 4);

    expect(Processo::count())->toBe(0);
    Bus::assertNotDispatched(VarrerProcessosJob::class);
    Http::assertNothingSent();
});

test('agenda recusa valor mensal alterado mesmo com preco avulso confirmado correto', function () {
    $this->precos->shouldReceive('porVarreduraDe')->andReturn(0.2);
    $this->precos->shouldReceive('precoMonitoramentoDe')->andReturn(3.0);
    $this->precos->shouldReceive('unidadeDe')->andReturn('mês');
    $this->precos->shouldReceive('frequenciaMinimaDias')->andReturn(4);

    $this->postJson('/app/processos/monitorar', ['numero' => $this->numero,
        'preco_confirmado' => 0.2, 'preco_monitoramento_confirmado' => 1.0])
        ->assertStatus(409)->assertJsonPath('ok', false);

    expect(Processo::count())->toBe(0);
    Bus::assertNotDispatched(VarrerProcessosJob::class);
    Http::assertNothingSent();
});
