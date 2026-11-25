<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Support\Api\PrecoBuscaNacional;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Busca processual nacional no Histórico de consultas (23/11/2026, pedido do Felipe sobre o lote
 * #1170): a linha dizia "Avulsa · 103 fontes", a origem saía crua ("consulta") e o resultado usava o
 * vocabulário de certidão ("4 irregulares"). A linha precisa dizer que é a busca nacional SEM esconder
 * o desfecho de cada pesquisa: os contadores somam todas as pesquisas, nos mesmos números da tela do
 * lote (`PainelBuscaNacional`), e cada pesquisa continua alcançável em `?visao=completa`.
 */
const FONTES_HIST_BUSCA = [
    'tjsp_esaj_primeiro_grau',
    'tjsp_esaj_segundo_grau',
    'tjsc_eproc_primeiro_grau',
    'trf4_processos_primeiro_grau',
    'ceat_trt_digital_nacional_trt15',
];

function loteHistoricoBuscaNacional(User $owner, string $status, array $dados, string $origem = 'consultas'): ConsultaLote
{
    $p = Participante::create([
        'user_id' => $owner->id, 'cliente_id' => donoTeste($owner->id),
        'documento' => '19131243000197', 'tipo_documento' => 'PJ', 'razao_social' => 'ALVO HISTORICO',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $owner->id, 'status' => $status, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'tab_id' => (string) Str::uuid(), 'fontes_selecionadas' => FONTES_HIST_BUSCA, 'origem' => $origem,
        'resultado_resumo' => ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => [
            'documento' => '19131243000197', 'fontes' => FONTES_HIST_BUSCA,
            'precos' => PrecoBuscaNacional::ratear(3.90, FONTES_HIST_BUSCA), 'cota_registro_id' => null, 'fatias' => 3,
        ]],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'consultado_em' => now(),
        'status' => ConsultaResultado::STATUS_SUCESSO, 'resultado_dados' => $dados,
    ]);

    return $lote->refresh();
}

function dadosHistoricoBuscaConcluida(): array
{
    return [
        'tjsp_esaj_primeiro_grau' => [
            'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 615, 'tem_mais_paginas' => true,
            'registros' => [['processo' => '0041913-62.2006.8.26.0224', 'classe' => 'Procedimento Comum Cível']],
        ],
        'tjsc_eproc_primeiro_grau' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => []],
        'ceat_trt_digital_nacional_trt15' => ['status' => 'Negativa', 'total_registros' => 0, 'registros' => []],
        '_fontes_erro' => ['trf4_processos_primeiro_grau' => ['status' => 'retry', 'codigo' => 0, 'mensagem' => 'O TRF4 não respondeu.']],
    ];
}

it('concluída: badge diz busca nacional e o resultado conta cada pesquisa no vocabulário da tela do lote', function () {
    $owner = User::factory()->create();
    $lote = loteHistoricoBuscaNacional($owner, ConsultaLote::STATUS_CONCLUIDO, dadosHistoricoBuscaConcluida());

    $resp = actingAs($owner)->get('/app/consulta/historico')->assertOk();
    $preview = $resp->viewData('previewsLotes')[$lote->id];

    expect($preview['busca_nacional'])->toBeTrue()
        ->and($preview['produto']['nome'])->toBe('Busca nacional')
        ->and($preview['produto']['detalhe'])->toBe('5 pesquisas')
        ->and($preview['produto']['origem'])->toBe('Consultas')
        ->and($preview['resultado']['titulo'])->toBe('615 processos achados')
        // Nenhuma pesquisa some: 1 com processo + 2 sem + 2 sem resposta = as 5 da busca.
        ->and(collect($preview['resultado']['estados'])->pluck('label')->all())
        ->toBe(['1 com processo', '2 sem processo', '2 não responderam']);

    $resp->assertSee('Ver cada pesquisa', false)
        ->assertSee('/app/consulta/lote/'.$lote->id.'?visao=completa', false);
});

it('em andamento: título mostra o progresso e a fila também é contada', function () {
    $owner = User::factory()->create();
    $dados = ['tjsc_eproc_primeiro_grau' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => []]];
    $lote = loteHistoricoBuscaNacional($owner, ConsultaLote::STATUS_PROCESSANDO, $dados);

    $preview = actingAs($owner)->get('/app/consulta/historico')->assertOk()
        ->viewData('previewsLotes')[$lote->id];

    expect($preview['resultado']['titulo'])->toBe('1 de 5 pesquisas')
        ->and(collect($preview['resultado']['estados'])->pluck('label')->all())
        ->toBe(['1 sem processo', '4 na fila']);
});

it('lote antigo gravado com origem "consulta" mostra a tela legível', function () {
    $owner = User::factory()->create();
    $lote = loteHistoricoBuscaNacional($owner, ConsultaLote::STATUS_CONCLUIDO, dadosHistoricoBuscaConcluida(), 'consulta');

    $preview = actingAs($owner)->get('/app/consulta/historico')->assertOk()
        ->viewData('previewsLotes')[$lote->id];

    expect($preview['produto']['origem'])->toBe('Consultas');
});

it('lote comum não ganha o atalho de pesquisa por pesquisa', function () {
    $owner = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $owner->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1,
        'creditos_cobrados' => 2, 'tab_id' => 'tab-hist-'.uniqid(), 'fontes_selecionadas' => ['cnd_federal'],
    ]);

    $resp = actingAs($owner)->get('/app/consulta/historico')->assertOk();

    expect($resp->viewData('previewsLotes')[$lote->id]['busca_nacional'])->toBeFalse();
    $resp->assertDontSee('Ver cada pesquisa', false);
});
