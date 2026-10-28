<?php

use App\Models\AccountSubscription;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Monitoramento\MonitoramentoNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\artisan;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush(); // guards 1x/ciclo vivem no cache
});

// Nomes proprios (prefixo avisaAntes): helper Pest de topo e global na suite inteira.
function avisaAntesUsuarioNoTetoDefault(float $gasto): User
{
    $user = User::factory()->create(['credits' => 1000]);
    $plano = SubscriptionPlan::create([
        'codigo' => 'avisa_'.uniqid(), 'nome' => 'Plano avisa', 'preco_mensal_centavos' => 4900,
        'preco_anual_centavos' => 0, 'creditos_inclusos' => 0, 'faixa_slug' => 'free',
        'is_active' => true, 'ordem' => 99,
    ]);
    // limite null => teto derivado: max(150, 3 x 49) = 150.00
    AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => $plano->id,
        'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal',
        'limite_consumo_automatico' => null,
    ]);
    DB::table('credit_transactions')->insert([
        'user_id' => $user->id, 'amount' => -$gasto, 'balance_after' => 0,
        'type' => 'monitoramento_assinatura', 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $user;
}

function avisaAntesAssinaturaVencida(User $user, string $doc, array $overrides = []): MonitoramentoAssinatura
{
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => $doc, 'razao_social' => 'ACME',
    ]);

    return MonitoramentoAssinatura::create(array_merge([
        'user_id' => $user->id, 'participante_id' => $p->id,
        'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id,
        'status' => 'ativo', 'frequencia_dias' => 30, 'proxima_execucao_em' => now()->subDay(),
    ], $overrides));
}

it('avisa que o consumo esta perto do limite antes de adiar qualquer ciclo', function () {
    $user = avisaAntesUsuarioNoTetoDefault(149.50);
    $assinatura = avisaAntesAssinaturaVencida($user, '11222333000181');

    $notifier = Mockery::spy(MonitoramentoNotifier::class);
    app()->instance(MonitoramentoNotifier::class, $notifier);

    artisan('monitoramento:executar-pendentes');

    $notifier->shouldHaveReceived('consumoProximoDoLimite')->once();
    $notifier->shouldHaveReceived('freioAtuou')->once();
    expect($assinatura->fresh()->status)->toBe('ativo'); // adia, nao pausa
});

it('uma conta com varias assinaturas adiadas recebe um aviso so', function () {
    $user = avisaAntesUsuarioNoTetoDefault(149.50);
    foreach (['11222333000181', '22333444000162', '33444555000143'] as $doc) {
        avisaAntesAssinaturaVencida($user, $doc);
    }

    $notifier = Mockery::spy(MonitoramentoNotifier::class);
    app()->instance(MonitoramentoNotifier::class, $notifier);

    artisan('monitoramento:executar-pendentes');

    $notifier->shouldHaveReceived('consumoProximoDoLimite')->once();
    $notifier->shouldHaveReceived('freioAtuou')->once();
});

it('avisa tambem quando quem adia e a renovacao por vencimento', function () {
    $user = avisaAntesUsuarioNoTetoDefault(149.50);
    avisaAntesAssinaturaVencida($user, '11222333000181', ['modo' => MonitoramentoAssinatura::MODO_VENCIMENTO]);
    // O expediente (dia util 9h-17h) e checado pelo comando: fixa uma terca ao meio-dia de SP.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-03 15:00:00', 'UTC'));

    // O veredito do freio na renovacao e do ExecutarRenovacao (coberto a parte); aqui importa o
    // que o comando faz com ele.
    $renovar = Mockery::mock(\App\Actions\Monitoramento\ExecutarRenovacao::class);
    $renovar->shouldReceive('execute')->andReturn(\App\Actions\Monitoramento\ExecutarRenovacao::ADIADA_FREIO);
    app()->instance(\App\Actions\Monitoramento\ExecutarRenovacao::class, $renovar);

    $notifier = Mockery::spy(MonitoramentoNotifier::class);
    app()->instance(MonitoramentoNotifier::class, $notifier);

    artisan('monitoramento:executar-pendentes', ['--modo' => MonitoramentoAssinatura::MODO_VENCIMENTO]);

    $notifier->shouldHaveReceived('freioAtuou')->once();
    $notifier->shouldHaveReceived('consumoProximoDoLimite')->once();
});

it('nao avisa quem esta longe do teto e nao teve ciclo adiado', function () {
    $user = avisaAntesUsuarioNoTetoDefault(10.00);
    avisaAntesAssinaturaVencida($user, '11222333000181');

    $notifier = Mockery::spy(MonitoramentoNotifier::class);
    app()->instance(MonitoramentoNotifier::class, $notifier);

    artisan('monitoramento:executar-pendentes');

    $notifier->shouldNotHaveReceived('freioAtuou');
});
