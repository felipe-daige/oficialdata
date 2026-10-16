<?php

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjalEsajSegundoGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Primeira leitura do OUTRO grau de um processo que já tinha trilha: o que é antigo entra no
 * histórico (sem aviso e sem prazo morto), o que é recente avisa. A data de corte vem de quem chama.
 */
it('ato anterior à data de corte entra como histórico; posterior é novidade', function () {
    $user = User::factory()->create();
    donoTeste($user->id);
    $p = Processo::create(['user_id' => $user->id, 'numero_cnj' => '07000010020258020001', 'tribunal' => '8.02', 'grau' => 1, 'monitorado' => true]);
    ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => '2026-05-27', 'texto' => 'Remetidos os autos ao Tribunal',
        'hash' => ProcessoMovimentacao::hashDe('2026-05-27', 'Remetidos os autos ao Tribunal'), 'notificada_em' => now(), 'detectada_em' => now()]);
    $raw = ['data' => [['processos' => [['processo' => '0700001-00.2025.8.02.0001', 'ultimas_movimentacoes' => [
        ['data' => '10/06/2026', 'movimento' => 'Recebidos os autos no Tribunal'],
        ['data' => now('America/Sao_Paulo')->subDays(3)->format('d/m/Y'), 'movimento' => 'Pauta de julgamento publicada'],
    ]]]]]];

    $r = app(PersistenciaProcessos::class)->gravar(new TjalEsajSegundoGrauFonte, $raw, $user->id,
        numeroConsultado: '07000010020258020001', historicoAntesDe: now('America/Sao_Paulo')->subDays(15)->toDateString());

    expect($r['movimentacoes_novas'])->toBe(1)->and($r['movimentacoes_historicas'])->toBe(1)
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->where('texto', 'Recebidos os autos no Tribunal')->value('historica'))->toBeTrue();
});
