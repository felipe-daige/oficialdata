<?php

use App\Models\Processo;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\MonitorarProcessoService;
use App\Services\Monitoramento\PrecoMonitoramento;
use App\Services\SaldoService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Gratuito: monitoramento de processo por MÊS (R$ 4,90 a cada 30 dias), não por verificação
// (Felipe, 2026-10-08). A consulta única segue avulsa. Tribunal com custo real varre a cada 4 dias.

beforeEach(function () {
    (new SubscriptionPlanSeeder)->run();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);
    $this->gratis = User::factory()->create();
    donoTeste($this->gratis->id);
    $this->precos = app(PrecoMonitoramento::class);
});

function processoMensalidade(User $u): Processo
{
    return Processo::create([
        'user_id' => $u->id, 'numero_cnj' => '00000011120268260099', 'tribunal' => '8.26',
        'monitorado' => true, 'frequencia_dias' => 1, 'proxima_varredura_em' => now()->subMinute(),
    ]);
}

test('o Gratuito declara R$ 4,90 por processo por mês', function () {
    expect(App\Models\SubscriptionPlan::where('codigo', 'free')->first()->capabilities['preco_mensal_processo'])->toBe(4.90);
});

test('no Gratuito o monitoramento cobra R$ 4,90 no mês e R$ 0 nas verificações seguintes', function () {
    app(SaldoService::class)->add($this->gratis, 20, 'manual_add');
    $processo = processoMensalidade($this->gratis);
    $cobranca = app(CobrancaMonitoramento::class);

    expect($cobranca->cobrarProcesso($processo))->toBe(CobrancaMonitoramento::COBRADO)
        ->and(app(SaldoService::class)->getBalance($this->gratis->fresh()))->toBe(15.10)
        ->and($processo->fresh()->cobrado_ate->isAfter(now()->addDays(29)))->toBeTrue();

    // Segunda verificação no mesmo período: não debita nada.
    $processo->fresh()->update(['proxima_varredura_em' => now()->subMinute()]);
    expect($cobranca->cobrarProcesso($processo->fresh()))->toBe(CobrancaMonitoramento::COBRADO)
        ->and(app(SaldoService::class)->getBalance($this->gratis->fresh()))->toBe(15.10);

    // Período vencido: cobra o mês de novo.
    $processo->fresh()->update(['proxima_varredura_em' => now()->subMinute(), 'cobrado_ate' => now()->subMinute()]);
    $cobranca->cobrarProcesso($processo->fresh());
    expect(app(SaldoService::class)->getBalance($this->gratis->fresh()))->toBe(10.20);
});

test('a estimativa e a unidade do Gratuito são por mês', function () {
    processoMensalidade($this->gratis);

    expect($this->precos->mensalEstimadoPorProcesso($this->gratis, 1))->toBe(4.90)
        ->and($this->precos->mensalEstimadoDe($this->gratis))->toBe(4.90)
        ->and($this->precos->unidadeDe($this->gratis))->toBe('mês')
        ->and($this->precos->precoMonitoramentoDe($this->gratis, null))->toBe(4.90);
});

test('a consulta única segue avulsa (R$ 1,00), não vira mensalidade', function () {
    expect($this->precos->porVarreduraDe($this->gratis))->toBe(1.00);
});

test('plano pago segue por verificação', function () {
    $pago = usuarioNoPlano('essencial');

    expect($this->precos->unidadeDe($pago))->toBe('verificação')
        ->and($this->precos->mensalidadeProcessoDe($pago))->toBeNull();
});

test('🔴 estorno de varredura falha devolve o mês e reabre o período', function () {
    app(SaldoService::class)->add($this->gratis, 20, 'manual_add');
    processoMensalidade($this->gratis);
    app()->instance(\App\Services\Consultas\Contracts\ConsultaProvider::class, new class implements \App\Services\Consultas\Contracts\ConsultaProvider
    {
        public function nome(): string
        {
            return 'fake';
        }

        public function consultar(string $slug, array $params): \App\Services\Consultas\Dto\RespostaProvider
        {
            return new \App\Services\Consultas\Dto\RespostaProvider('fatal', 500, []);
        }
    });

    $this->artisan('monitoramento:varrer-processos')->assertSuccessful();

    expect(app(SaldoService::class)->getBalance($this->gratis->fresh()))->toBe(20.00)
        ->and(SaldoTransacao::where('type', 'monitoramento_processo_refund')->sum('amount'))->toEqual(4.90)
        ->and(Processo::firstOrFail()->cobrado_ate)->toBeNull();
});

test('no Gratuito, tribunal com custo real varre no máximo a cada 4 dias', function () {
    config()->set('advocacia.custo_provedor.tjsp_primeiro_grau', 0.20);
    $processo = processoMensalidade($this->gratis);

    app(MonitorarProcessoService::class)->agendarProxima($processo, true);

    // Houve movimentação (pediria diário), mas a fonte do TJSP aqui é paga: o piso do Gratuito vence.
    expect($processo->fresh()->frequencia_dias)->toBe(Processo::FREQUENCIA_MAX_DIAS);
});
