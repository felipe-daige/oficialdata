<?php

use App\Actions\Monitoramento\ContratarRecorrencia;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

function rmAlvo(User $user): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11222333000181', 'uf' => 'SP', 'razao_social' => 'ACME',
    ]);
}

function rmRenovacao(User $user, Participante $p, $quando): MonitoramentoAssinatura
{
    return MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'fontes' => ['certidao_stj'],
        'modo' => MonitoramentoAssinatura::MODO_VENCIMENTO, 'status' => 'ativo',
        'frequencia_dias' => 180, 'proxima_execucao_em' => $quando,
    ]);
}

it('assinatura nova nasce no modo frequencia', function () {
    $user = User::factory()->create();
    $a = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => rmAlvo($user)->id, 'fontes' => ['cadastro'],
        'status' => 'ativo', 'frequencia_dias' => 30,
    ]);

    expect($a->fresh()->modo)->toBe('frequencia')
        ->and($a->ehRenovacao())->toBeFalse();
});

it('a varredura das 04:00 ignora renovação vencida', function () {
    Bus::fake();
    $user = User::factory()->create(['credits' => 100]);
    $a = rmRenovacao($user, rmAlvo($user), now()->subDay());

    $this->artisan('monitoramento:executar-pendentes')->assertSuccessful();

    expect(MonitoramentoConsulta::where('assinatura_id', $a->id)->count())->toBe(0)
        ->and(MonitoramentoAssinatura::pendentesExecucao()->pluck('id')->all())->not->toContain($a->id)
        ->and(MonitoramentoAssinatura::pendentesExecucao(MonitoramentoAssinatura::MODO_VENCIMENTO)->pluck('id')->all())->toContain($a->id);
});

it('o retry das 04:00 ignora erro de renovação', function () {
    Bus::fake();
    $user = User::factory()->create(['credits' => 100]);
    $p = rmAlvo($user);
    $a = rmRenovacao($user, $p, now()->addDays(10));
    $erro = MonitoramentoConsulta::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'assinatura_id' => $a->id,
        'tipo' => 'assinatura', 'status' => 'erro', 'creditos_cobrados' => 1, 'executado_em' => now()->subDays(2),
    ]);

    $this->artisan('monitoramento:executar-pendentes')->assertSuccessful();

    expect(MonitoramentoConsulta::where('parent_consulta_id', $erro->id)->count())->toBe(0);
});

it('contratar monitoramento mensal não funde fontes na renovação do mesmo alvo', function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    $user = User::factory()->create(['credits' => 100]);
    $p = rmAlvo($user);
    $renovacao = rmRenovacao($user, $p, now()->addDays(30));
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0, 'fontes_selecionadas' => ['cndt'],
    ]);

    app(ContratarRecorrencia::class)->execute($user, (int) $lote->id, [[
        'tipo' => 'participante', 'id' => $p->id, 'tipo_pessoa' => 'PJ', 'fontes' => ['cndt'], 'nome' => 'ACME',
    ]], 30);

    expect($renovacao->fresh()->fontes)->toBe(['certidao_stj'])
        ->and(MonitoramentoAssinatura::where('participante_id', $p->id)->where('modo', 'frequencia')->count())->toBe(1);
});

/**
 * `between()` congela o fuso NA HORA em que é chamado: antes de `->timezone()`, a janela
 * 09h–17h ficava em UTC (06h–14h de SP) e as rodadas das 14h, 15h e 16h de SP nunca saíam.
 */
test('janela do agendador da renovação é 09h–17h de São Paulo', function (string $utc, bool $roda) {
    $this->travelTo(\Carbon\CarbonImmutable::parse($utc, 'UTC'));
    app()->forgetInstance(\Illuminate\Console\Scheduling\Schedule::class);
    \Illuminate\Support\Facades\Facade::clearResolvedInstance(\Illuminate\Console\Scheduling\Schedule::class);
    require base_path('routes/console.php');

    $evento = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($e) => str_contains($e->command ?? '', '--modo=vencimento'));

    expect($evento)->not->toBeNull()
        ->and($evento->isDue(app()) && $evento->filtersPass(app()))->toBe($roda);
})->with([
    '06:05 SP' => ['2026-10-15 09:05:00', false],
    '10:05 SP' => ['2026-10-15 13:05:00', true],
    '15:05 SP' => ['2026-10-15 18:05:00', true],
    '16:05 SP' => ['2026-10-15 19:05:00', true],
    '17:05 SP' => ['2026-10-15 20:05:00', false],
]);
