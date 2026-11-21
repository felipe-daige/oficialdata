<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Relatório de medição da busca nacional (Task 9 do plano): só leitura, sem rede. É o que mede
 * duração, desfecho por tribunal e custo real de cada busca antes de fixar preço e teto.
 */
function loteRelatorioBusca(bool $comTempos = false): ConsultaLote
{
    $owner = User::factory()->create();
    $p = Participante::create([
        'user_id' => $owner->id, 'cliente_id' => donoTeste($owner->id),
        'documento' => '63112970000107', 'tipo_documento' => 'PJ', 'razao_social' => 'OFICIALDATA',
    ]);
    $inicio = now()->subMinutes(12)->startOfSecond();
    $lote = ConsultaLote::create([
        'user_id' => $owner->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => 3.90, 'tab_id' => (string) Str::uuid(), 'origem' => ConsultaLote::ORIGEM_API,
        'fontes_selecionadas' => ['tjsp_esaj_primeiro_grau', 'tjsc_eproc_primeiro_grau'],
        'processado_em' => $inicio->copy()->addSeconds(700),
        'resultado_resumo' => ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => [
            'documento' => '63112970000107', 'fontes' => ['tjsp_esaj_primeiro_grau', 'tjsc_eproc_primeiro_grau'],
            'precos' => ['tjsp_esaj_primeiro_grau' => 1.95, 'tjsc_eproc_primeiro_grau' => 1.95], 'cota_registro_id' => null, 'fatias' => 2,
            'composicao_fatias' => [['tjsp_esaj_primeiro_grau'], ['tjsc_eproc_primeiro_grau']],
        ]],
    ]);
    ConsultaLote::whereKey($lote->id)->update(['created_at' => $inicio]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'consultado_em' => $inicio->copy()->addSeconds(650),
        'resultado_dados' => [
            'tjsp_esaj_primeiro_grau' => ['status' => 'Negativa', 'registros' => [], 'total_registros' => 0],
            'tjsc_eproc_primeiro_grau' => ['status' => 'Positiva', 'registros' => [['processo' => '1']], 'total_registros' => 1],
            '_fontes_meta' => [
                'tjsp_esaj_primeiro_grau' => ['em' => $inicio->copy()->addSeconds(40)->toIso8601String()] + ($comTempos
                    ? ['inicio' => $inicio->copy()->addSeconds(5)->format('Y-m-d\TH:i:s.vP'), 'duracao_ms' => 34_500] : []),
                'tjsc_eproc_primeiro_grau' => ['em' => $inicio->copy()->addSeconds(650)->toIso8601String()] + ($comTempos
                    ? ['inicio' => $inicio->copy()->addSeconds(45)->format('Y-m-d\TH:i:s.vP'), 'duracao_ms' => 600_000] : []),
            ],
        ],
    ]);
    DB::table('provedor_custos')->insert([
        ['provedor' => '2captcha', 'slug' => 'x', 'fonte_chave' => 'tjsp_esaj_primeiro_grau', 'custo_reais' => 0.06, 'billable' => true,
            'consulta_lote_id' => $lote->id, 'created_at' => now()],
        ['provedor' => '2captcha', 'slug' => 'x', 'fonte_chave' => 'tjsc_eproc_primeiro_grau', 'custo_reais' => 0.12, 'billable' => true,
            'consulta_lote_id' => $lote->id, 'created_at' => now()],
    ]);

    return $lote->refresh();
}

it('mede duração total, desfecho e tempo por tribunal, custo real e margem', function () {
    $lote = loteRelatorioBusca();

    expect(\Illuminate\Support\Facades\Artisan::call('api:busca-nacional-relatorio', ['protocolo' => $lote->id, '--json' => true]))->toBe(0);
    $r = json_decode(\Illuminate\Support\Facades\Artisan::output(), true);

    expect($r)->toMatchArray(['duracao_total_s' => 700, 'custo_real' => 0.18, 'cobrado' => 3.9, 'estornado' => 0.0, 'margem_bruta' => 3.72])
        ->and(collect($r['tribunais'])->keyBy('fonte')['tjsc_eproc_primeiro_grau'])
        ->toMatchArray(['estado' => 'positiva', 'duracao_s' => 610, 'custo_real' => 0.12, 'tribunal' => 'TJSC'])
        ->and(collect($r['tribunais'])->keyBy('fonte')['tjsp_esaj_primeiro_grau']['duracao_s'])->toBe(40);
});

it('mede cada etapa: fila, execução por sistema, fechamento e total', function () {
    $lote = loteRelatorioBusca(comTempos: true);

    \Illuminate\Support\Facades\Artisan::call('api:busca-nacional-relatorio', ['protocolo' => $lote->id, '--json' => true]);
    $r = json_decode(\Illuminate\Support\Facades\Artisan::output(), true);

    expect($r['etapas'])->toMatchArray(['fila_s' => 5, 'execucao_s' => 645, 'fechamento_s' => 50, 'total_s' => 700, 'ocupado_s' => 634.5])
        ->and($r['fatias'])->toEqual([
            ['fontes' => ['tjsp_esaj_primeiro_grau'], 'inicio_s' => 5, 'fim_s' => 40, 'duracao_s' => 35],
            ['fontes' => ['tjsc_eproc_primeiro_grau'], 'inicio_s' => 45, 'fim_s' => 650, 'duracao_s' => 605],
        ])
        ->and(collect($r['tribunais'])->keyBy('fonte')['tjsp_esaj_primeiro_grau'])->toMatchArray(['duracao_s' => 34.5, 'inicio_s' => 5])
        ->and(collect($r['tribunais'])->keyBy('fonte')['tjsc_eproc_primeiro_grau']['duracao_s'])->toEqual(600);
});

it('recusa protocolo que não é busca nacional', function () {
    [$loteId] = montarLoteParticipante();

    $this->artisan('api:busca-nacional-relatorio', ['protocolo' => $loteId])->assertFailed();
});
