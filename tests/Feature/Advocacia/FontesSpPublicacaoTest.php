<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaLote;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
});

test('painel aceita somente as fontes SP publicadas e mantém CADE fora da cobrança', function () {
    Bus::fake();

    $user = User::factory()->create(['credits' => 100]);
    $participanteId = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA PARA TESTE',
        'uf' => 'SP',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $liberadas = [
        'sit_trabalho_escravo',
        'pref_sp_ccm',
        'carf_processo',
        'cvm_processo_administrativo',
        'ofac_sancoes',
        'onu_sancoes',
        'icij_offshore_leaks',
    ];

    // O total vem do catálogo (era R$ 1,00 por fonte): o assunto é quais fontes entram e quais não.
    $total = (float) app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precificar($liberadas, $user->id)['total'];
    $saldoFinal = round(100 - $total, 2);
    expect($total)->toBeGreaterThan(0.0);

    $resposta = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$participanteId],
        'fontes' => $liberadas,
        'tab_id' => 'fontes-sp-publicadas',
    ])->assertOk();
    expect((float) $resposta->json('valor_cobrado_reais'))->toBe($total);

    $lote = ConsultaLote::findOrFail($resposta->json('consulta_lote_id'));
    expect($lote->fontes_selecionadas)->toBe($liberadas)
        ->and((float) $user->fresh()->credits)->toBe($saldoFinal);

    Bus::assertBatched(function ($batch) use ($liberadas) {
        $job = collect($batch->jobs)->first();

        return $job instanceof ProcessarConsultaJob
            && array_keys($job->precosVenda) === $liberadas;
    });

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$participanteId],
        'fontes' => ['cade_processos'],
        'tab_id' => 'cade-sem-input',
    ])->assertUnprocessable()
        ->assertJsonPath('error', 'Fontes indisponíveis para consulta avulsa: cade_processos');

    expect((float) $user->fresh()->credits)->toBe($saldoFinal)
        ->and(ConsultaLote::query()->count())->toBe(1);

    $participantePfId = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '52998224725',
        'tipo_documento' => 'PF',
        'razao_social' => 'PESSOA PARA TESTE',
        'uf' => 'SP',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$participantePfId],
        'fontes' => ['pref_sp_ccm'],
        'tab_id' => 'ccm-pf-sem-smoke',
    ])->assertUnprocessable();

    expect((float) $user->fresh()->credits)->toBe($saldoFinal)
        ->and(ConsultaLote::query()->count())->toBe(1);
});
