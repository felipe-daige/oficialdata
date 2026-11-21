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

// Gratuito: monitoramento de processo por MÊS, não por verificação (Felipe, 2026-10-08). A consulta
// única segue avulsa. Em 2026-10-31 o preço caiu de R$ 4,90 para R$ 1,10 e a unidade passou a valer
// em TODA a escada — a cota inclusa e o excedente dos planos pagos ficam em
// `MensalidadePorProcessoTest`; aqui segue só o que é do Gratuito, que não tem cota.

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

test('o Gratuito declara R$ 1,10 por processo por mês', function () {
    expect(App\Models\SubscriptionPlan::where('codigo', 'free')->first()->capabilities['preco_mensal_processo'])->toBe(1.10);
});

test('no Gratuito o monitoramento cobra R$ 1,10 no mês e R$ 0 nas verificações seguintes', function () {
    app(SaldoService::class)->add($this->gratis, 20, 'manual_add');
    $processo = processoMensalidade($this->gratis);
    $cobranca = app(CobrancaMonitoramento::class);

    expect($cobranca->cobrarProcesso($processo))->toBe(CobrancaMonitoramento::COBRADO)
        ->and(app(SaldoService::class)->getBalance($this->gratis->fresh()))->toBe(18.90)
        ->and($processo->fresh()->cobrado_ate->isAfter(now()->addDays(29)))->toBeTrue();

    // Segunda verificação no mesmo período: não debita nada.
    $processo->fresh()->update(['proxima_varredura_em' => now()->subMinute()]);
    expect($cobranca->cobrarProcesso($processo->fresh()))->toBe(CobrancaMonitoramento::COBRADO)
        ->and(app(SaldoService::class)->getBalance($this->gratis->fresh()))->toBe(18.90);

    // Período vencido: cobra o mês de novo.
    $processo->fresh()->update(['proxima_varredura_em' => now()->subMinute(), 'cobrado_ate' => now()->subMinute()]);
    $cobranca->cobrarProcesso($processo->fresh());
    expect(app(SaldoService::class)->getBalance($this->gratis->fresh()))->toBe(17.80);
});

test('a estimativa e a unidade do Gratuito são por mês', function () {
    processoMensalidade($this->gratis);

    expect($this->precos->mensalEstimadoPorProcesso($this->gratis, 1))->toBe(1.10)
        ->and($this->precos->mensalEstimadoDe($this->gratis))->toBe(1.10)
        ->and($this->precos->unidadeDe($this->gratis))->toBe('mês')
        ->and($this->precos->precoMonitoramentoDe($this->gratis, null))->toBe(1.10);
});

test('a consulta única segue avulsa (R$ 1,00), não vira mensalidade', function () {
    expect($this->precos->porVarreduraDe($this->gratis))->toBe(1.00);
});

test('plano pago TAMBÉM cobra por mês desde 2026-10-31, com cota inclusa', function () {
    $pago = usuarioNoPlano('essencial');

    // Invertido de propósito: até 2026-10-31 este teste afirmava `'verificação'` e `null`. A
    // unidade do mercado é o processo/mês, e manter o plano de entrada na unidade antiga punha um
    // processo acompanhado todo dia a R$ 21/mês contra R$ 0,69 do Judit.
    expect($this->precos->unidadeDe($pago))->toBe('mês')
        ->and($this->precos->mensalidadeProcessoDe($pago))->toBe(1.05);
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
        ->and(SaldoTransacao::where('type', 'monitoramento_processo_refund')->sum('amount'))->toEqual(1.10)
        ->and(Processo::firstOrFail()->cobrado_ate)->toBeNull();
});

test('tribunal com custo real é espaçado pelo orçamento de leitura, não pelo teto fixo', function () {
    config()->set('advocacia.custo_provedor.tjsp_primeiro_grau', 0.20);
    $processo = processoMensalidade($this->gratis);

    app(MonitorarProcessoService::class)->agendarProxima($processo, true);

    // Houve movimentação (pediria diário), mas a fonte do TJSP aqui é paga: o piso vence.
    //
    // 🔴 Era `FREQUENCIA_MAX_DIAS` (4) até 2026-10-31, e 4 dias NÃO bastavam: 5,25 leituras a
    // R$ 0,20 custam R$ 1,05 do caixa contra R$ 1,10 cobrados — margem negativa depois dos
    // impostos. O piso agora sai do orçamento (`ORCAMENTO_LEITURA_MES`): 21 × 0,20 / 0,42 = 10.
    expect($processo->fresh()->frequencia_dias)->toBe(10);
});
