<?php

use App\Models\Account;
use App\Models\Cliente;
use App\Models\FontePreco;
use App\Models\SaldoTransacao;
use App\Models\VigilanciaParte;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\PreviaVigilancia;
use App\Services\Monitoramento\VigilanciaPartes;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    Bus::fake();
    config(['monitoramento_processos.vigilancia_parte.cobranca_por_verificacao' => true,
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.tjsp.habilitado' => false,
        'advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'],
        'advocacia.fontes_sensiveis' => [], 'advocacia.fontes_exigem_deposito' => []]);
    $this->user = usuarioNoPlano('free');
    Account::firstOrCreate(['owner_user_id' => $this->user->id], ['nome' => 'Conta de teste']);
    $this->cliente = Cliente::create(['user_id' => $this->user->id, 'documento' => '00000000000191',
        'razao_social' => 'Empresa de teste', 'nome' => 'Empresa de teste', 'tipo_pessoa' => 'PJ']);
    FontePreco::updateOrCreate(['chave' => 'tjsp_esaj_primeiro_grau'], ['preco' => 3.90, 'ativo' => true]);
    FontePreco::updateOrCreate(['chave' => 'tjsp_esaj_segundo_grau'], ['preco' => 3.90, 'ativo' => true]);
    $this->servico = app(VigilanciaPartes::class);
    $this->cobranca = app(CobrancaMonitoramento::class);
    app(SaldoService::class)->add($this->user, 100, type: 'purchase');
    $this->assinar = fn (int $dias = 7) => $this->servico->assinar($this->user,
        ['tipo' => 'cliente', 'id' => $this->cliente->id], '8.26', 1, $dias);
});

test('cada cadência cobra a consulta avulsa em cada rodada e não libera o mês', function (int $dias) {
    $v = ($this->assinar)($dias);
    $unitario = app(CatalogoFontesAvulsas::class)->precoDe('tjsp_esaj_primeiro_grau', [], $this->user->id);
    expect($unitario)->toBe(3.90)
        ->and($v->cobranca_por_verificacao)->toBeTrue()
        ->and((float) $v->preco_mensal)->toBe(round($unitario * $this->servico->verificacoesNoMes($dias), 2));
    $antes = app(SaldoService::class)->getBalance($this->user->fresh());
    expect($this->cobranca->cobrarVigilancia($v, true))->toBe(CobrancaMonitoramento::COBRADO)
        ->and($v->fresh()->cobrado_ate)->toBeNull()
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(round($antes - $unitario, 2));
    $v->refresh()->update(['proxima_varredura_em' => now()->subSecond(), 'ultima_varredura_em' => now()->subDays($dias)]);
    expect($this->cobranca->cobrarVigilancia($v, true))->toBe(CobrancaMonitoramento::COBRADO)
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(round($antes - 2 * $unitario, 2));
})->with([1, 3, 7, 30]);

test('duplo executor não cobra nem autoriza a mesma verificação duas vezes', function () {
    $v = ($this->assinar)();
    expect($this->cobranca->cobrarVigilancia($v, true))->toBe(CobrancaMonitoramento::COBRADO)
        ->and($this->cobranca->cobrarVigilancia($v->fresh(), true))->toBe(CobrancaMonitoramento::AGENDADA)
        ->and(SaldoTransacao::where('type', 'vigilancia_parte')->count())->toBe(1);
});

test('saldo insuficiente pausa sem abrir mês ou autorizar consulta', function () {
    $this->user->update(['credits' => 1]);
    $v = ($this->assinar)();
    expect($this->cobranca->cobrarVigilancia($v, true))->toBe(CobrancaMonitoramento::SEM_SALDO)
        ->and($v->fresh()->pausada_motivo)->toBe('saldo')
        ->and($v->fresh()->cobrado_ate)->toBeNull()
        ->and(SaldoTransacao::where('type', 'vigilancia_parte')->count())->toBe(0);
});

test('prévia mostra unitário e estimativa, primeira rodada não cobra o mês', function () {
    $p = app(PreviaVigilancia::class)->calcular($this->user, ['alvos' => ['cliente:'.$this->cliente->id],
        'destinos' => ['8.26|1', '8.26|2'], 'frequencia_dias' => 7]);
    expect($p['por_verificacao'])->toBeTrue()
        ->and($p['preco_verificacao'])->toBe(7.80)
        ->and($p['primeiro_ciclo'])->toBe(7.80)
        ->and($p['mensal_novo'])->toBe(31.20);
});

test('contrato mensal anterior mantém preço e período já pagos', function () {
    $v = VigilanciaParte::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id,
        'tribunal' => '8.26', 'grau' => 1, 'frequencia_dias' => 7, 'preco_mensal' => 1,
        'proxima_varredura_em' => now(), 'cobrado_ate' => now()->addDays(20)]);
    expect($this->cobranca->cobrarVigilancia($v))->toBe(CobrancaMonitoramento::VIGENTE)
        ->and($v->fresh()->cobranca_por_verificacao)->toBeFalse()
        ->and(SaldoTransacao::where('type', 'vigilancia_parte')->count())->toBe(0);
    $repetida = ($this->assinar)();
    expect($repetida->id)->toBe($v->id)->and((float) $repetida->preco_mensal)->toBe(1.0)
        ->and($repetida->cobranca_por_verificacao)->toBeFalse();
});

test('desconto do plano é o mesmo avulso e não é aplicado duas vezes', function () {
    $user = usuarioNoPlano('profissional');
    $catalogo = app(CatalogoFontesAvulsas::class);
    $avulso = $catalogo->precoDe('tjsp_esaj_primeiro_grau', [], $user->id);
    expect($avulso)->toBeGreaterThan(0.0)->toBeLessThan(3.90)
        ->and($this->servico->precoPorVerificacao($user, '8.26', 1))->toBe($avulso)
        ->and($this->servico->precoMensal(7, $user, '8.26', 1))->toBe(round($avulso * 4, 2));
});

test('quinta verificação no mês também é cobrada pelo mesmo unitário', function () {
    $v = ($this->assinar)();
    for ($i = 0; $i < 5; $i++) {
        $v->refresh()->update(['proxima_varredura_em' => now()->subSecond()]);
        expect($this->cobranca->cobrarVigilancia($v, true))->toBe(CobrancaMonitoramento::COBRADO);
    }
    expect(SaldoTransacao::where('type', 'vigilancia_parte')->count())->toBe(5)
        ->and(SaldoTransacao::where('type', 'vigilancia_parte')->sum('amount'))->toBe('-19.50');
});

test('combinação semanal incluída preserva o benefício do plano', function () {
    $user = usuarioNoPlano('essencial');
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta incluída']);
    $cliente = Cliente::create(['user_id' => $user->id, 'documento' => '00000000000191',
        'nome' => 'Cliente incluído', 'razao_social' => 'Cliente incluído', 'tipo_pessoa' => 'PJ']);
    $v = $this->servico->assinar($user, ['tipo' => 'cliente', 'id' => $cliente->id], '8.26', 1, 7);
    expect($v->inclusa_plano)->toBeTrue()->and($v->cobranca_por_verificacao)->toBeTrue()
        ->and($this->cobranca->cobrarVigilancia($v, true))->toBe(CobrancaMonitoramento::VIGENTE)
        ->and(SaldoTransacao::where('type', 'vigilancia_parte')->count())->toBe(0);
});

test('agendador cobra somente a verificação vencida e não repete a reserva', function () {
    $v = ($this->assinar)();
    $servico = Mockery::mock(VigilanciaPartes::class)->makePartial();
    $servico->shouldReceive('precoPorVerificacao')->andReturn(3.90);
    $servico->shouldReceive('executar')->once()->withArgs(fn ($vs) => $vs->count() === 1 && $vs->first()->id === $v->id)
        ->andReturn(['chamadas' => 1, 'processos' => 0, 'novos' => 0, 'alertas' => 0]);
    app()->instance(VigilanciaPartes::class, $servico);
    $this->artisan('monitoramento:varrer-vigilancias')->assertSuccessful();
    $this->artisan('monitoramento:varrer-vigilancias')->assertSuccessful();
    expect(SaldoTransacao::where('type', 'vigilancia_parte')->count())->toBe(1)
        ->and($v->fresh()->cobrado_ate)->toBeNull();
});

test('índice complementar do mesmo tribunal não duplica o preço da verificação', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_eproc_distribuicao'],
        'consultas.providers.eproc_distribuicao.habilitado' => true]);
    expect($this->servico->precoPorVerificacao($this->user, '8.26', 1))->toBe(3.90);
});

// Preço único da busca processual (10/11/2026): a verificação é uma busca de um tribunal.
test('preço único: verificação no gratuito sai a R$ 1,00, o piso de uma busca', function () {
    FontePreco::query()->delete();
    config()->set('advocacia.busca_processual.preco_unico', true);

    expect($this->servico->precoPorVerificacao($this->user, '8.26', 1, $this->cliente->documento))->toBe(1.0);
});

test('sem o preço único, a verificação segue a tabela de hoje', function () {
    config()->set('advocacia.busca_processual.preco_unico', false);
    FontePreco::query()->delete();

    expect($this->servico->precoPorVerificacao($this->user, '8.26', 1, $this->cliente->documento))
        ->toBe((float) config('advocacia.preco_gratuito_por_categoria.processos'));
});

test('preço único: o abatimento devolve o que a busca cobrou, não a soma dos unitários', function () {
    FontePreco::query()->delete();
    config()->set('advocacia.busca_processual.preco_unico', true);
    $lote = App\Models\ConsultaLote::create(['user_id' => $this->user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 1.00, 'fontes_selecionadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'tjmg_eproc_primeiro_grau']]);
    App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $this->cliente->id,
        'status' => 'sucesso', 'resultado_dados' => []]);

    expect(app(App\Services\Monitoramento\AbatimentoBusca::class)->aplicar($this->user, null, $this->cliente->id, 100.0))->toBe(1.0);
});
