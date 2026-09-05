<?php

use App\Actions\Monitoramento\ContratarRecorrencia;
use App\Actions\Monitoramento\DispararConsultaMonitoramento;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoAssinatura;
use App\Models\Participante;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Monitoramento de fonte SENSÍVEL (LGPD art. 11).
 *
 * A repetição é permitida — o que a autoriza é a declaração de finalidade feita na contratação,
 * congelada na assinatura e carimbada no lote de CADA ciclo. É o que substitui o humano que
 * digitaria a finalidade na consulta avulsa, e é o que mantém a trilha do art. 11 por execução.
 *
 * Sem declaração (ou com ela vencida, `advocacia.sensivel.monitoramento_validade_dias`), a fonte
 * sensível continua fora da repetição — e sai do ciclo sem derrubar as outras fontes junto.
 */
beforeEach(function () {
    // Sensível que não exige campo do alvo: destrava com a finalidade e nada mais a barra.
    config()->set('advocacia.fontes_sensiveis.mandado_prisao', true);
    config()->set('advocacia.fontes_publicas_liberadas', ['mandado_prisao']);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
});

/** Alvo PF: `mandado_prisao` fala de pessoa, e para CNPJ ela nem existe no catálogo. */
function alvoSensivel(User $user): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '52998224725', 'tipo_documento' => 'PF', 'uf' => 'SP',
        'razao_social' => 'JOAO DA SILVA',
    ]);
}

function contratarComFinalidade(User $user, Participante $p, ?string $finalidade): array
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['mandado_prisao', 'participacao_societaria'],
    ]);

    return app(ContratarRecorrencia::class)->execute(
        $user,
        (int) $lote->id,
        [[
            'tipo' => 'participante', 'id' => $p->id, 'tipo_pessoa' => 'PF',
            'fontes' => ['mandado_prisao', 'participacao_societaria'], 'nome' => 'JOAO DA SILVA',
        ]],
        30,
        $finalidade,
    );
}

it('com finalidade declarada, a fonte sensível entra na assinatura e a declaração fica guardada', function () {
    $user = User::factory()->create();
    $p = alvoSensivel($user);

    $r = contratarComFinalidade($user, $p, 'diligência da execução nº 1234567-89.2024.8.26.0100');

    $assinatura = MonitoramentoAssinatura::where('participante_id', $p->id)->firstOrFail();

    expect($assinatura->fontesSelecionadas())->toContain('mandado_prisao')
        ->and($r['barradas'])->not->toHaveKey('mandado_prisao')
        ->and($assinatura->sensivel_finalidade)->toContain('1234567-89')
        // Base legal e data vêm junto: declaração sem as duas não prova nada numa auditoria.
        ->and($assinatura->sensivel_base_legal)->toBe(config('advocacia.sensivel.base_legal'))
        ->and($assinatura->sensivel_declarado_em)->not->toBeNull();
});

it('sem finalidade, a sensível continua fora da repetição e o motivo é nomeado', function () {
    $user = User::factory()->create();
    $p = alvoSensivel($user);

    $r = contratarComFinalidade($user, $p, null);

    $assinatura = MonitoramentoAssinatura::where('participante_id', $p->id)->firstOrFail();

    expect($assinatura->fontesSelecionadas())->not->toContain('mandado_prisao')
        ->and($r['barradas']['mandado_prisao'] ?? null)->toBe('sensivel')
        ->and($assinatura->sensivel_finalidade)->toBeNull();
});

it('texto curto demais não vira base legal — vale o mesmo mínimo do executar', function () {
    $user = User::factory()->create();
    $p = alvoSensivel($user);

    $r = contratarComFinalidade($user, $p, 'oi');

    expect($r['barradas']['mandado_prisao'] ?? null)->toBe('sensivel')
        ->and(MonitoramentoAssinatura::where('participante_id', $p->id)->firstOrFail()->sensivel_finalidade)
        ->toBeNull();
});

it('finalidade vencida tira a sensível do ciclo sem derrubar as outras fontes', function () {
    config()->set('advocacia.sensivel.monitoramento_validade_dias', 180);

    $user = User::factory()->create();
    $p = alvoSensivel($user);
    $assinatura = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => null,
        'fontes' => ['mandado_prisao', 'participacao_societaria'], 'status' => 'ativo',
        'frequencia_dias' => 30, 'proxima_execucao_em' => now()->subDay(),
        'sensivel_finalidade' => 'diligência encerrada há muito tempo',
        'sensivel_base_legal' => config('advocacia.sensivel.base_legal'),
        'sensivel_declarado_em' => now()->subDays(200),
    ]);

    expect($assinatura->finalidadeSensivelVigente())->toBeNull()
        ->and($assinatura->fontesDoCiclo())->toBe(['participacao_societaria']);

    // Dentro do prazo, nada muda.
    $assinatura->update(['sensivel_declarado_em' => now()->subDays(10)]);
    expect($assinatura->fresh()->fontesDoCiclo())->toContain('mandado_prisao');
});

it('sem prazo configurado, a declaração antiga continua valendo', function () {
    config()->set('advocacia.sensivel.monitoramento_validade_dias', 0);

    $user = User::factory()->create();
    $assinatura = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => alvoSensivel($user)->id, 'plano_id' => null,
        'fontes' => ['mandado_prisao'], 'status' => 'ativo', 'frequencia_dias' => 30,
        'sensivel_finalidade' => 'diligência da execução nº 1234567-89.2024.8.26.0100',
        'sensivel_declarado_em' => now()->subYears(3),
    ]);

    expect($assinatura->finalidadeSensivelVigente())->not->toBeNull();
});

it('o ciclo carimba a finalidade no lote — a trilha do art. 11 existe por execução', function () {
    Bus::fake();

    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 100);
    $p = alvoSensivel($user);
    $assinatura = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => null,
        'fontes' => ['mandado_prisao'], 'status' => 'ativo', 'frequencia_dias' => 30,
        'proxima_execucao_em' => now()->subDay(),
        'sensivel_finalidade' => 'diligência da execução nº 1234567-89.2024.8.26.0100',
        'sensivel_base_legal' => config('advocacia.sensivel.base_legal'),
        'sensivel_declarado_em' => now()->subDays(2),
    ]);

    app(DispararConsultaMonitoramento::class)->execute($assinatura);

    $lote = ConsultaLote::where('user_id', $user->id)->latest('id')->firstOrFail();

    expect($lote->sensivel_finalidade)->toContain('1234567-89')
        ->and($lote->sensivel_base_legal)->toBe(config('advocacia.sensivel.base_legal'))
        ->and($lote->sensivel_declarado_em)->not->toBeNull();
});

it('assinatura que ficou sem fonte nenhuma erra o ciclo em vez de fingir que vigiou', function () {
    config()->set('advocacia.sensivel.monitoramento_validade_dias', 180);
    Bus::fake();

    $user = User::factory()->create();
    $assinatura = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => alvoSensivel($user)->id, 'plano_id' => null,
        'fontes' => ['mandado_prisao'], 'status' => 'ativo', 'frequencia_dias' => 30,
        'proxima_execucao_em' => now()->subDay(),
        'sensivel_finalidade' => 'diligência encerrada há muito tempo',
        'sensivel_declarado_em' => now()->subDays(400),
    ]);

    $consulta = app(DispararConsultaMonitoramento::class)->execute($assinatura);

    expect($consulta->fresh()->status)->toBe('erro')
        ->and(ConsultaLote::where('user_id', $user->id)->count())->toBe(0);
});
