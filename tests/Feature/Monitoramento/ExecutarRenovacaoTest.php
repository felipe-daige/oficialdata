<?php

use App\Actions\Monitoramento\ExecutarRenovacao;
use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use App\Support\Monitoramento\RenovacaoCertidao;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    Bus::fake();
    Notification::fake();
});

/** Certidão que vence em 23/11/2026 (renovação em 17/11) e a assinatura já vencida. */
function erCenario(float $credits = 100): array
{
    test()->travelTo(CarbonImmutable::parse('2026-10-14 13:00:00', 'UTC'));
    $user = User::factory()->create(['credits' => $credits]);
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11222333000181', 'uf' => 'SP', 'razao_social' => 'ACME LTDA',
    ]);
    $c = Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'certidao_stj', 'status' => 'Negativa',
        'emitida_em' => '2026-05-27', 'valida_ate' => '2026-11-23',
    ]);
    $a = app(RenovacaoCertidao::class)->ligar($c);
    test()->travelTo(CarbonImmutable::parse('2026-11-17 13:05:00', 'UTC')); // terça 10:05 SP

    return [$user, $p, $c, $a->fresh()];
}

it('dispara, cobra pela pipeline e agenda a rede de segurança no próximo dia útil', function () {
    [, , , $a] = erCenario();

    expect(app(ExecutarRenovacao::class)->execute($a))->toBe(ExecutarRenovacao::DISPARADA)
        ->and(MonitoramentoConsulta::where('assinatura_id', $a->id)->count())->toBe(1)
        ->and($a->fresh()->proxima_execucao_em->toIso8601String())->toBe('2026-11-18T13:00:00+00:00');
});

it('já renovada à mão: não cobra e anda para a validade nova', function () {
    [, , $c, $a] = erCenario();
    $c->update(['emitida_em' => '2026-11-16', 'valida_ate' => '2027-05-15']);

    expect(app(ExecutarRenovacao::class)->execute($a))->toBe(ExecutarRenovacao::JA_RENOVADA)
        ->and(MonitoramentoConsulta::where('assinatura_id', $a->id)->count())->toBe(0)
        ->and($a->fresh()->proxima_execucao_em->gt(now()->addMonths(5)))->toBeTrue();
});

it('pedido de duas etapas aberto: adia um dia útil sem pedir de novo', function () {
    [$user, $p, $c, $a] = erCenario();
    CertidaoPedido::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $c->alvo_documento, 'tipo' => 'certidao_stj',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['tribunal' => 'stj'], 'solicitado_em' => now()->subDay(),
    ]);

    expect(app(ExecutarRenovacao::class)->execute($a))->toBe(ExecutarRenovacao::PEDIDO_ABERTO)
        ->and(MonitoramentoConsulta::where('assinatura_id', $a->id)->count())->toBe(0)
        ->and($a->fresh()->proxima_execucao_em->toIso8601String())->toBe('2026-11-18T13:00:00+00:00');
});

it('três tentativas sem certidão nova: pausa por falhas e avisa no resumo', function () {
    [$user, $p, , $a] = erCenario();
    foreach (range(1, 3) as $i) {
        MonitoramentoConsulta::create([
            'user_id' => $user->id, 'participante_id' => $p->id, 'assinatura_id' => $a->id,
            'tipo' => 'assinatura', 'status' => 'erro', 'creditos_cobrados' => 0, 'executado_em' => now(),
        ]);
    }

    expect(app(ExecutarRenovacao::class)->execute($a))->toBe(ExecutarRenovacao::PAUSADA_FALHAS)
        ->and($a->fresh()->pausada_motivo)->toBe('falhas')
        ->and(Alerta::where('tipo', 'certidao_renovacao_pausada')->count())->toBe(1);
    Notification::assertNothingSent();
});

it('sem saldo: pausa e avisa no resumo, sem e-mail imediato', function () {
    [, , , $a] = erCenario(credits: 0);
    // Sem custo a guarda não é exercitada: se falhar aqui, o plano de teste deu cortesia —
    // forçar o preço da fonte (config `advocacia.precos.certidao_stj`) em vez de aceitar o verde.
    expect($a->custoCiclo())->toBeGreaterThan(0.0);

    expect(app(ExecutarRenovacao::class)->execute($a))->toBe(ExecutarRenovacao::PAUSADA_SALDO)
        ->and($a->fresh()->pausada_motivo)->toBe('saldo')
        ->and(Alerta::where('tipo', 'certidao_renovacao_pausada')->count())->toBe(1);
    Notification::assertNothingSent();
});

it('o comando --modo=vencimento só roda no expediente', function () {
    [, , , $a] = erCenario();
    $this->travelTo(CarbonImmutable::parse('2026-11-17 22:00:00', 'UTC')); // 19h SP

    $this->artisan('monitoramento:executar-pendentes --modo=vencimento')->assertSuccessful();
    expect(MonitoramentoConsulta::where('assinatura_id', $a->id)->count())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-11-20 13:05:00', 'UTC')); // sexta, feriado nacional
    $this->artisan('monitoramento:executar-pendentes --modo=vencimento')->assertSuccessful();
    expect(MonitoramentoConsulta::where('assinatura_id', $a->id)->count())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-11-17 13:05:00', 'UTC'));
    $this->artisan('monitoramento:executar-pendentes --modo=vencimento')->assertSuccessful();
    expect(MonitoramentoConsulta::where('assinatura_id', $a->id)->count())->toBe(1);
});

it('o lote disparado tem a origem da renovação', function () {
    [, , , $a] = erCenario();

    app(ExecutarRenovacao::class)->execute($a);

    $consulta = MonitoramentoConsulta::where('assinatura_id', $a->id)->sole();
    expect(ConsultaLote::find($consulta->consulta_lote_id)->origem)->toBe('renovacao_certidao');
});
