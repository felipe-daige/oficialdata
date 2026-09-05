<?php

use App\Models\Alerta;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\SaldoBaixoNotifier;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

/**
 * Aviso GLOBAL de saldo baixo. Vive no `SaldoService::deduct`, então vale para consulta CNPJ,
 * clearance, monitoramento contínuo e monitoramento de processos — todo consumo passa por lá.
 */
beforeEach(function () {
    Cache::flush();
    $this->user = User::factory()->create();
    $this->saldo = app(SaldoService::class);
});

/** Cria histórico de consumo para a média diária ficar previsível. */
function historicoDeConsumo(User $u, float $totalMes): void
{
    SaldoTransacao::create([
        'user_id' => $u->id,
        'amount' => -$totalMes,
        'balance_after' => 0,
        'type' => 'consulta_lote',
        'description' => 'histórico',
        'created_at' => now()->subDays(10),
    ]);
}

test('avisa quando o saldo cobre poucos dias, com base no CONSUMO real', function () {
    // R$ 300/mês = R$ 10/dia. Com R$ 20 restando, são ~2 dias.
    historicoDeConsumo($this->user, 300.00);
    $this->saldo->add($this->user, 21.00, 'manual_add');

    $this->saldo->deduct($this->user, 1.00, 'consulta_lote');

    $alerta = Alerta::where('tipo', 'saldo_baixo')->firstOrFail();

    // Valor fixo não serviria: R$ 20 é folga para quem gasta R$ 20/mês e véspera de pane para
    // quem gasta R$ 600. O número acionável é "dias restantes".
    expect($alerta->severidade)->toBe('alta')
        ->and($alerta->titulo)->toContain('poucos dias')
        // O consumo citado inclui o débito que acabou de acontecer — é a média real dos 30 dias.
        ->and($alerta->descricao)->toContain('consumo dos últimos 30 dias')
        ->and($alerta->descricao)->toContain('monitoramento de processos e de CNPJs é pausado');
});

test('nao avisa quem tem folga', function () {
    historicoDeConsumo($this->user, 30.00); // R$ 1/dia
    $this->saldo->add($this->user, 500.00, 'manual_add');

    $this->saldo->deduct($this->user, 1.00, 'consulta_lote');

    expect(Alerta::where('tipo', 'saldo_baixo')->count())->toBe(0);
});

test('nao avisa quem nunca consumiu — sem base, nao ha estimativa', function () {
    $this->saldo->add($this->user, 5.00, 'manual_add');

    $this->saldo->deduct($this->user, 1.00, 'consulta_lote');

    expect(Alerta::where('tipo', 'saldo_baixo')->count())->toBe(0);
});

test('throttle impede enxurrada — um lote de 40 notas gera UM aviso, nao 40', function () {
    historicoDeConsumo($this->user, 300.00);
    $this->saldo->add($this->user, 25.00, 'manual_add');

    // Simula o clearance debitando nota a nota.
    for ($i = 0; $i < 10; $i++) {
        $this->saldo->deduct($this->user, 1.00, 'clearance_documento');
    }

    // Sem throttle, o usuário passaria a ignorar todos os avisos — inclusive o que importa.
    expect(Alerta::where('tipo', 'saldo_baixo')->count())->toBe(1);
});

test('degrau mais grave ESCALA o mesmo alerta, sem empilhar avisos', function () {
    historicoDeConsumo($this->user, 300.00); // R$ 10/dia
    $this->saldo->add($this->user, 130.00, 'manual_add');

    // ~13 dias => degrau de 15, severidade baixa.
    $this->saldo->deduct($this->user, 1.00, 'consulta_lote');
    expect(Alerta::where('tipo', 'saldo_baixo')->first()->severidade)->toBe('baixa');

    // Cai para poucos dias => degrau de 3. Chave de throttle diferente, então reavalia.
    $this->saldo->deduct($this->user, 110.00, 'consulta_lote');

    // UM alerta, escalado — dois avisos de saldo simultâneos na central seriam ruído, e o
    // upsert por (user, tipo) do AlertaCentralService já garante isso.
    $alertas = Alerta::where('tipo', 'saldo_baixo')->get();
    expect($alertas)->toHaveCount(1)
        ->and($alertas->first()->severidade)->toBe('alta')
        ->and($alertas->first()->titulo)->toContain('poucos dias');
});

test('recarregar resolve o aviso e destrava os degraus', function () {
    historicoDeConsumo($this->user, 300.00);
    $this->saldo->add($this->user, 21.00, 'manual_add');
    $this->saldo->deduct($this->user, 1.00, 'consulta_lote');

    expect(SaldoBaixoNotifier::temAvisoAberto($this->user->fresh()))->toBeTrue();

    $this->saldo->add($this->user, 500.00, 'manual_add');

    // Sem isso, um NOVO período de saldo baixo passaria mudo pelo resto da semana — e o segundo
    // susto é pior, porque a essa altura o usuário já confiava no aviso.
    expect(SaldoBaixoNotifier::temAvisoAberto($this->user->fresh()))->toBeFalse()
        ->and(Cache::has("saldo_baixo:{$this->user->id}:3"))->toBeFalse();
});

test('saldo zerado nao entra aqui — o produto ja pausa e sinaliza', function () {
    historicoDeConsumo($this->user, 300.00);
    $this->saldo->add($this->user, 10.00, 'manual_add');

    $this->saldo->deduct($this->user, 10.00, 'consulta_lote');

    // Este notificador cobre o que ANTECEDE a pausa; o zero tem tratamento próprio por produto.
    expect(Alerta::where('tipo', 'saldo_baixo')->count())->toBe(0);
});

test('falha no aviso NUNCA derruba o debito — a operacao paga ja aconteceu', function () {
    historicoDeConsumo($this->user, 300.00);
    $this->saldo->add($this->user, 21.00, 'manual_add');

    // Central de alertas quebrada: é a dependência real que pode falhar em produção (banco,
    // e-mail). O notificador captura Throwable, então o débito tem de seguir intacto.
    app()->bind(\App\Services\AlertaCentralService::class, fn () => new class extends \App\Services\AlertaCentralService
    {
        public function __construct() {}

        public function registrarAlertaMonitoramento(array $payload): \App\Models\Alerta
        {
            throw new RuntimeException('central fora do ar');
        }
    });

    // O dinheiro já saiu e a consulta está em curso — falhar aqui seria perder a operação paga.
    expect($this->saldo->deduct($this->user, 1.00, 'consulta_lote'))->toBeTrue()
        ->and(round($this->user->fresh()->credits, 2))->toBe(20.00)
        ->and(Alerta::where('tipo', 'saldo_baixo')->count())->toBe(0);
});
