<?php

use App\Actions\Monitoramento\AvaliarMudancaSituacao;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use App\Services\Monitoramento\DiffPorFonte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;

uses(RefreshDatabase::class);

/**
 * Diff FONTE A FONTE entre dois ciclos.
 *
 * O buraco que isto fecha: `situacaoGeral()` resume o ciclo olhando só as cinco certidões de
 * regularidade (`CERTIDOES_BADGE`) + a situação cadastral da Receita. Protesto, CADIN, sanção e
 * processo — tudo que o catálogo à la carte abriu para monitoramento — não movem aquele escalar.
 * Antes disto o ciclo detectava o protesto novo, cobrava por ele e não avisava ninguém.
 *
 * `protestos` é usada aqui justamente por estar FORA de `CERTIDOES_BADGE`: se o
 * alerta sair, saiu pelo caminho novo.
 */
function cicloMonitorado(User $user, Participante $p, array $dados, ?MonitoramentoAssinatura $assinatura = null): MonitoramentoConsulta
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1, 'tab_id' => (string) Str::uuid(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => $dados,
    ]);

    return MonitoramentoConsulta::create([
        'user_id' => $user->id, 'participante_id' => $p->id,
        'assinatura_id' => $assinatura?->id,
        'tipo' => 'assinatura', 'status' => 'sucesso', 'situacao_geral' => 'regular',
        'consulta_lote_id' => $lote->id, 'creditos_cobrados' => 1,
    ]);
}

function participanteDoDiff(User $user): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11222333000181', 'razao_social' => 'ACME',
    ]);
}

it('acusa a fonte que mudou de estado, nomeando-a', function () {
    $user = User::factory()->create();
    $p = participanteDoDiff($user);

    $antes = cicloMonitorado($user, $p, [
        'situacao_cadastral' => 'ATIVA',
        'protestos' => ['status' => 'Negativa', 'registros' => []],
    ]);
    $agora = cicloMonitorado($user, $p, [
        'situacao_cadastral' => 'ATIVA',
        'protestos' => ['status' => 'Positiva', 'registros' => [['numero' => '1']]],
    ]);

    $mudancas = app(DiffPorFonte::class)->entre($antes, $agora);

    expect($mudancas)->toHaveCount(1)
        ->and($mudancas[0]['chave'])->toBe('protestos')
        ->and($mudancas[0]['de'])->toBe('regular')
        ->and($mudancas[0]['para'])->toBe('atencao')
        ->and($mudancas[0]['piorou'])->toBeTrue();
});

it('não acusa nada quando a fonte fica no mesmo estado', function () {
    $user = User::factory()->create();
    $p = participanteDoDiff($user);

    // Payload diferente (registro novo no corpo), MESMO veredito. Um hash do payload cru
    // acusaria mudança aqui — e como quase toda fonte devolve protocolo/data novos a cada
    // ciclo, o alerta dispararia sempre, que é o mesmo que nunca disparar.
    $antes = cicloMonitorado($user, $p, [
        'protestos' => ['status' => 'Negativa', 'protocolo_consulta' => 'A-1'],
    ]);
    $agora = cicloMonitorado($user, $p, [
        'protestos' => ['status' => 'Negativa', 'protocolo_consulta' => 'B-2'],
    ]);

    expect(app(DiffPorFonte::class)->entre($antes, $agora))->toBe([]);
});

it('ignora fonte que só existe em um dos ciclos — seleção mudou, o alvo não', function () {
    $user = User::factory()->create();
    $p = participanteDoDiff($user);

    $antes = cicloMonitorado($user, $p, ['protestos' => ['status' => 'Negativa']]);
    $agora = cicloMonitorado($user, $p, [
        'protestos' => ['status' => 'Negativa'],
        'pref_sp_cadin' => ['status' => 'Positiva'],
    ]);

    // O CADIN entrou agora: não há ciclo anterior dele para comparar, e anunciar "mudou"
    // seria inventar um fato que ninguém mediu.
    expect(app(DiffPorFonte::class)->entre($antes, $agora))->toBe([]);
});

it('não compara um protesto paulista histórico com a consulta nacional de outro ciclo', function () {
    $user = User::factory()->create();
    $p = participanteDoDiff($user);
    $antes = cicloMonitorado($user, $p, ['cenprot_sp_protestos' => ['status' => 'Negativa']]);
    $agora = cicloMonitorado($user, $p, ['protestos' => ['status' => 'Positiva']]);

    expect(app(DiffPorFonte::class)->entre($antes, $agora))->toBe([]);
});

it('ordena piora antes de melhora — a linha que custa dinheiro vem primeiro', function () {
    $user = User::factory()->create();
    $p = participanteDoDiff($user);

    $antes = cicloMonitorado($user, $p, [
        'protestos' => ['status' => 'Positiva'],
        'pref_sp_cadin' => ['status' => 'Negativa'],
    ]);
    $agora = cicloMonitorado($user, $p, [
        'protestos' => ['status' => 'Negativa'],
        'pref_sp_cadin' => ['status' => 'Positiva'],
    ]);

    $mudancas = app(DiffPorFonte::class)->entre($antes, $agora);

    expect($mudancas)->toHaveCount(2)
        ->and($mudancas[0]['piorou'])->toBeTrue()
        ->and($mudancas[0]['chave'])->toBe('pref_sp_cadin')
        ->and($mudancas[1]['piorou'])->toBeFalse();
});

it('gera alerta de fonte MESMO com a situação geral parada — o buraco que isto fecha', function () {
    $user = User::factory()->create();
    $p = participanteDoDiff($user);
    $assinatura = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => null,
        'fontes' => ['protestos'], 'status' => 'ativo', 'frequencia_dias' => 30,
        'proxima_execucao_em' => now(),
    ]);

    $antes = cicloMonitorado($user, $p, [
        'situacao_cadastral' => 'ATIVA',
        'protestos' => ['status' => 'Negativa'],
    ], $assinatura);
    $agora = cicloMonitorado($user, $p, [
        'situacao_cadastral' => 'ATIVA',
        'protestos' => ['status' => 'Positiva'],
    ], $assinatura);

    app(AvaliarMudancaSituacao::class)->execute($agora);

    // 🔴 O ponto do teste: protestos NÃO está em `CERTIDOES_BADGE`, então `situacao_geral`
    // continua 'regular' nos dois ciclos e o alerta antigo não sai. O novo sai, e nomeia a fonte.
    assertDatabaseMissing('alertas', [
        'user_id' => $user->id,
        'tipo' => 'monitoramento_situacao_piorou',
    ]);
    assertDatabaseHas('alertas', [
        'user_id' => $user->id,
        'participante_id' => $p->id,
        'tipo' => 'monitoramento_fonte_piorou',
        'categoria' => 'monitoramento',
    ]);
});
