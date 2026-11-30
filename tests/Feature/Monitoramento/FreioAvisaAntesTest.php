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

it('avisa o adiamento com consumo e teto, sem dizer que chegou a 80%', function () {
    $user = avisaAntesUsuarioNoTetoDefault(149.50);
    $assinatura = avisaAntesAssinaturaVencida($user, '11222333000181');

    $notifier = Mockery::spy(MonitoramentoNotifier::class);
    app()->instance(MonitoramentoNotifier::class, $notifier);

    artisan('monitoramento:executar-pendentes');

    // um aviso so, com o consumo e o teto do ciclo
    $notifier->shouldHaveReceived('freioAtuou')
        ->withArgs(fn ($u, $n, $prox, $consumo, $cap) => $u->is($user) && $n === 1 && $consumo === 149.5 && $cap === 150.0)
        ->once();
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

    $notifier->shouldHaveReceived('freioAtuou')
        ->withArgs(fn ($u, $n) => $n === 3)
        ->once();
});

it('avisa tambem quando quem adia e a renovacao por vencimento', function () {
    // O expediente (dia util 9h-17h) e checado pelo comando: fixa uma terca ao meio-dia de SP.
    // ANTES de criar a assinatura: a vencida nasce em `now()->subDay()`, e com o relogio movido
    // depois ela ficava no futuro e nao entrava na rodada.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-03 15:00:00', 'UTC'));
    $user = avisaAntesUsuarioNoTetoDefault(149.50);
    avisaAntesAssinaturaVencida($user, '11222333000181', ['modo' => MonitoramentoAssinatura::MODO_VENCIMENTO]);

    // O veredito do freio na renovacao e do ExecutarRenovacao (coberto a parte); aqui importa o
    // que o comando faz com ele.
    $renovar = Mockery::mock(\App\Actions\Monitoramento\ExecutarRenovacao::class);
    $renovar->shouldReceive('execute')->andReturn(\App\Actions\Monitoramento\ExecutarRenovacao::ADIADA_FREIO);
    app()->instance(\App\Actions\Monitoramento\ExecutarRenovacao::class, $renovar);

    $notifier = Mockery::spy(MonitoramentoNotifier::class);
    app()->instance(MonitoramentoNotifier::class, $notifier);

    artisan('monitoramento:executar-pendentes', ['--modo' => MonitoramentoAssinatura::MODO_VENCIMENTO]);

    $notifier->shouldHaveReceived('freioAtuou')->once();
});

it('nao avisa quem esta longe do teto e nao teve ciclo adiado', function () {
    $user = avisaAntesUsuarioNoTetoDefault(10.00);
    avisaAntesAssinaturaVencida($user, '11222333000181');

    $notifier = Mockery::spy(MonitoramentoNotifier::class);
    app()->instance(MonitoramentoNotifier::class, $notifier);

    artisan('monitoramento:executar-pendentes');

    foreach (['freioAtuou', 'consumoProximoDoLimite', 'assinaturaPausadaSemSaldo', 'assinaturaPausadaPorFalhas'] as $metodo) {
        $notifier->shouldNotHaveReceived($metodo);
    }
});

it('adiar abaixo de 80% do teto avisa o adiamento e nao o alerta de 80%', function () {
    // teto explicito 7, gasto 3,40 (48%): o ciclo de R$ 4 estoura (7,40 > 7) com consumo bem abaixo de 80%.
    $user = avisaAntesUsuarioNoTetoDefault(3.40);
    DB::table('account_subscriptions')->where('user_id', $user->id)->update(['limite_consumo_automatico' => 7]);
    $assinatura = avisaAntesAssinaturaVencida($user, '11222333000181');
    expect(app(\App\Services\Entitlements\EntitlementService::class)->monitoramentoCapEstourado($user, $assinatura->custoCiclo()))->toBeTrue();

    $notifier = Mockery::spy(MonitoramentoNotifier::class);
    app()->instance(MonitoramentoNotifier::class, $notifier);

    artisan('monitoramento:executar-pendentes');

    $notifier->shouldHaveReceived('freioAtuou')->once();
    $notifier->shouldNotHaveReceived('consumoProximoDoLimite');
});

it('o aviso de adiamento sai mesmo quando o alerta de 80% ja foi enviado neste ciclo', function () {
    $user = avisaAntesUsuarioNoTetoDefault(149.50);
    avisaAntesAssinaturaVencida($user, '11222333000181');
    $svc = app(\App\Services\Entitlements\EntitlementService::class);
    Cache::put("monitor_consumo80:{$user->id}:{$svc->cicloInicioMonitoramento($user)->timestamp}", true, 3600);

    $notifier = Mockery::spy(MonitoramentoNotifier::class);
    app()->instance(MonitoramentoNotifier::class, $notifier);

    artisan('monitoramento:executar-pendentes');

    $notifier->shouldHaveReceived('freioAtuou')->once();
    $notifier->shouldNotHaveReceived('consumoProximoDoLimite');
});

it('o texto do aviso de adiamento traz consumo e teto, nao afirma 80% e nao tem emoji', function () {
    $user = User::factory()->create();
    app(\App\Support\Monitoramento\AlertaCentralNotifier::class)->freioAtuou($user, 2, now()->addDays(5), 149.5, 150.0);

    $alerta = DB::table('alertas')->where('user_id', $user->id)->first();
    $texto = $alerta->titulo.$alerta->descricao;
    expect($alerta->tipo)->toBe('monitoramento_freio_atuou')
        ->and($alerta->descricao)->toContain("o consumo automático atingiu o limite definido, R\$\u{A0}149,50 de R\$\u{A0}150,00 neste ciclo. Nada foi pausado")
        ->and($texto)->not->toContain('80%')
        ->and(preg_match('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}]/u', $texto))->toBe(0);
});
