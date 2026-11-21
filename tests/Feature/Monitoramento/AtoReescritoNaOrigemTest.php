<?php

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjalEsajSegundoGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * 18/11/2026: o eproc do TJMG republicou "Distribuído por sorteio (BHE 1ª V.Fe.Tr.E J)" como
 * "(BHE 1 V.Fe.Tr.E J)". Hash novo, mesma data → o ato de fevereiro saiu como novidade no WhatsApp.
 */
it('ato do mesmo dia com texto só reescrito pela origem não vira movimentação nova', function () {
    $user = User::factory()->create();
    donoTeste($user->id);
    $p = Processo::create(['user_id' => $user->id, 'numero_cnj' => '07000010020258020001', 'tribunal' => '8.02', 'grau' => 2, 'monitorado' => true]);
    foreach (['Distribuído por sorteio (BHE 1ª V.Fe.Tr.E J)', 'Conclusos para Decisão'] as $texto) {
        ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => '2026-02-11', 'texto' => $texto,
            'hash' => ProcessoMovimentacao::hashDe('2026-02-11', $texto), 'notificada_em' => now(), 'detectada_em' => now(), 'historica' => true]);
    }
    $raw = ['data' => [['processos' => [['processo' => '0700001-00.2025.8.02.0001', 'ultimas_movimentacoes' => [
        ['data' => '11/02/2026', 'movimento' => 'Distribuido por sorteio (BHE 1 V.FE.TR.E J)'],
        ['data' => '11/02/2026', 'movimento' => 'Conclusos para Decisão'],
        ['data' => '11/02/2026', 'movimento' => 'Juntada de petição'],
    ]]]]]];

    $r = app(PersistenciaProcessos::class)->gravar(new TjalEsajSegundoGrauFonte, $raw, $user->id,
        numeroConsultado: '07000010020258020001');

    expect(ProcessoMovimentacao::where('processo_id', $p->id)->where('texto', 'like', 'Distribu%')->count())->toBe(1)
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->where('texto', 'Juntada de petição')->exists())->toBeTrue();
});

it('comparável ignora acento, caixa, pontuação e marcador ordinal, mas não o número', function () {
    expect(ProcessoMovimentacao::textoComparavel('Distribuído por sorteio (BHE 1ª V.Fe.Tr.E J)'))
        ->toBe(ProcessoMovimentacao::textoComparavel('distribuido por sorteio (BHE 1 V.FE.TR.E J)'))
        ->and(ProcessoMovimentacao::textoComparavel('2º Juízo'))->toBe('2 juizo')
        ->and(ProcessoMovimentacao::textoComparavel('1ª Vara'))->not->toBe(ProcessoMovimentacao::textoComparavel('2ª Vara'));
});
