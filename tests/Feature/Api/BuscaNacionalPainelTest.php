<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Api\BuscaNacional\PainelBuscaNacional;
use App\Support\Api\PrecoBuscaNacional;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Tela de processamento da busca nacional na plataforma (20/11/2026, desenho "A · mapa por estado"
 * aprovado pelo Felipe): um quadrado por UF em vez de um card por pesquisa. O montador lê o MESMO
 * desfecho da API (`ProjecaoBuscaNacional`) e só acrescenta o que a API não precisa: quem está na
 * fila, quem está rodando agora e a UF de cada pesquisa.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §12.
 */
const FONTES_PAINEL_BUSCA = [
    'tjsp_esaj_primeiro_grau',      // 8.26 → SP
    'tjsp_esaj_segundo_grau',       // 8.26 → SP
    'tjsc_eproc_primeiro_grau',     // 8.24 → SC
    'trf4_processos_primeiro_grau', // 4.04 → PR, SC, RS
    'ceat_trt_digital_nacional_trt15', // 5.15 → SP
];

function lotePainelBusca(User $owner, string $status, array $dados): ConsultaLote
{
    $p = Participante::create([
        'user_id' => $owner->id, 'cliente_id' => donoTeste($owner->id),
        'documento' => '19131243000197', 'tipo_documento' => 'PJ', 'razao_social' => 'ALVO PAINEL',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $owner->id, 'status' => $status, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'tab_id' => (string) Str::uuid(), 'fontes_selecionadas' => FONTES_PAINEL_BUSCA, 'origem' => 'consulta',
        'resultado_resumo' => ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => [
            'documento' => '19131243000197', 'fontes' => FONTES_PAINEL_BUSCA,
            'precos' => PrecoBuscaNacional::ratear(3.90, FONTES_PAINEL_BUSCA), 'cota_registro_id' => null, 'fatias' => 3,
        ]],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'consultado_em' => now(),
        'resultado_dados' => $dados,
    ]);

    return $lote->refresh();
}

function dadosPainelPositivoSp(): array
{
    return [
        'tjsp_esaj_primeiro_grau' => [
            'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 615, 'tem_mais_paginas' => true,
            'registros' => [['processo' => '0041913-62.2006.8.26.0224', 'classe' => 'Procedimento Comum Cível', 'vara' => '3ª Vara Cível', 'foro' => 'Foro de Guarulhos']],
        ],
        'tjsc_eproc_primeiro_grau' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => []],
    ];
}

it('em andamento: sem desfecho fica na fila e a pesquisa do progresso aparece pesquisando', function () {
    $owner = User::factory()->create();
    $lote = lotePainelBusca($owner, ConsultaLote::STATUS_PROCESSANDO, dadosPainelPositivoSp());
    Cache::put("progresso:{$owner->id}:{$lote->tab_id}", ['fonte_chave' => 'trf4_processos_primeiro_grau'], 600);

    $painel = app(PainelBuscaNacional::class)->montar($lote);
    $estados = collect($painel['pesquisas'])->pluck('estado', 'fonte')->all();

    expect($painel['terminal'])->toBeFalse()
        ->and($estados)->toBe([
            'tjsp_esaj_primeiro_grau' => 'processo',
            'tjsp_esaj_segundo_grau' => 'fila',
            'tjsc_eproc_primeiro_grau' => 'nada',
            'trf4_processos_primeiro_grau' => 'pesquisando',
            'ceat_trt_digital_nacional_trt15' => 'fila',
        ])
        ->and($painel['feitas'])->toBe(2)
        ->and($painel['previstas'])->toBe(5)
        ->and($painel['agora'])->toBe(['TRF4']);
});

it('concluída: o que não gravou desfecho falhou, e erro gravado também', function () {
    $owner = User::factory()->create();
    $dados = dadosPainelPositivoSp() + [
        '_fontes_erro' => ['trf4_processos_primeiro_grau' => ['status' => 'retry', 'codigo' => 0, 'mensagem' => 'O TRF4 não respondeu.']],
        'ceat_trt_digital_nacional_trt15' => ['status' => 'Negativa', 'total_registros' => 0, 'registros' => []],
    ];
    $lote = lotePainelBusca($owner, ConsultaLote::STATUS_CONCLUIDO, $dados);

    $painel = app(PainelBuscaNacional::class)->montar($lote);
    $estados = collect($painel['pesquisas'])->pluck('estado', 'fonte')->all();

    expect($painel['terminal'])->toBeTrue()
        ->and($estados['tjsp_esaj_segundo_grau'])->toBe('falhou')
        ->and($estados['trf4_processos_primeiro_grau'])->toBe('falhou')
        ->and($painel['resumo'])->toBe(['com_processo' => 1, 'processos' => 615, 'falhas' => 2])
        ->and($painel['grupos'])->toBe(['sem_processo' => 2, 'inconclusivos' => 0, 'falhas' => 2, 'na_fila' => 0]);
});

it('o estado junta TJ, TRF e TRT da UF e conta só o processo do próprio estado', function () {
    $owner = User::factory()->create();
    $lote = lotePainelBusca($owner, ConsultaLote::STATUS_PROCESSANDO, dadosPainelPositivoSp());
    Cache::put("progresso:{$owner->id}:{$lote->tab_id}", ['fonte_chave' => 'trf4_processos_primeiro_grau'], 600);

    $ufs = app(PainelBuscaNacional::class)->montar($lote)['ufs'];

    expect($ufs['SP']['esferas'])->toBe(['estadual' => 'processo', 'federal' => null, 'trabalhista' => 'fila'])
        ->and($ufs['SP']['n'])->toBe(615)
        ->and($ufs['SP']['classe'])->toBe('processo')
        ->and($ufs['SC']['esferas'])->toBe(['estadual' => 'nada', 'federal' => 'pesquisando', 'trabalhista' => null])
        ->and($ufs['SC']['classe'])->toBe('pesquisando')
        ->and($ufs['RS']['esferas'])->toBe(['estadual' => null, 'federal' => 'pesquisando', 'trabalhista' => null])
        ->and($ufs['AM']['classe'])->toBe('ausente')
        ->and(collect($ufs['SP']['pesquisas'])->pluck('fonte')->all())
        ->toBe(['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'ceat_trt_digital_nacional_trt15'])
        ->and(count($ufs))->toBe(27);
});

it('achados trazem só quem achou processo, do maior para o menor', function () {
    $owner = User::factory()->create();
    $dados = dadosPainelPositivoSp() + [
        'tjsp_esaj_segundo_grau' => ['status' => 'Positiva', 'total_registros' => 9, 'registros' => [['processo' => '2000001-00.2024.8.26.0000']]],
    ];
    $lote = lotePainelBusca($owner, ConsultaLote::STATUS_CONCLUIDO, $dados);

    $achados = app(PainelBuscaNacional::class)->montar($lote)['achados'];

    expect(collect($achados)->map(fn ($a) => [$a['fonte'], $a['n']])->all())
        ->toBe([['tjsp_esaj_primeiro_grau', 615], ['tjsp_esaj_segundo_grau', 9]])
        ->and($achados[0]['registros'][0]['processo'])->toBe('0041913-62.2006.8.26.0224')
        ->and($achados[0]['tem_mais_paginas'])->toBeTrue();
});

it('a tela do lote mostra o painel da busca nacional, e a visão completa segue disponível', function () {
    $owner = User::factory()->create();
    $lote = lotePainelBusca($owner, ConsultaLote::STATUS_PROCESSANDO, dadosPainelPositivoSp());

    actingAs($owner)->get(route('app.consulta.lote.show', ['id' => $lote->id]))
        ->assertOk()
        ->assertSee('data-bnp', false)
        ->assertSee('Por estado')
        ->assertSee(route('app.consulta.lote.show', ['id' => $lote->id, 'visao' => 'completa']), false);

    actingAs($owner)->get(route('app.consulta.lote.show', ['id' => $lote->id, 'visao' => 'completa']))
        ->assertOk()
        ->assertDontSee('data-bnp-corpo', false);
});

it('o polling recebe só o corpo do painel', function () {
    $owner = User::factory()->create();
    $lote = lotePainelBusca($owner, ConsultaLote::STATUS_PROCESSANDO, dadosPainelPositivoSp());

    $resposta = actingAs($owner)->get(route('app.consulta.lote.busca-nacional', ['id' => $lote->id]))
        ->assertOk()
        ->assertSee('data-bnp-corpo', false)
        ->assertHeader('X-Busca-Terminal', '0');

    expect($resposta->getContent())->not->toContain('<html');
});

// 24/11/2026: este endereço foi parar numa mensagem a cliente. Aberto no navegador, mostrava o corpo sem layout.
it('busca com outra na frente diz que está na fila, até a da frente fechar', function () {
    $owner = User::factory()->create();
    $frente = lotePainelBusca(User::factory()->create(), ConsultaLote::STATUS_PROCESSANDO, []);
    $lote = lotePainelBusca($owner, ConsultaLote::STATUS_PROCESSANDO, []);
    $resumo = $lote->resultado_resumo;
    $resumo['busca_nacional']['aguarda_lote'] = $frente->id;
    $lote->update(['resultado_resumo' => $resumo]);
    $url = "/app/consulta/lote/{$lote->id}/busca-nacional";

    $this->actingAs($owner)->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertSee('Na fila')->assertSee('A sua começa sozinha')->assertDontSee('Costuma levar');
    $frente->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);
    $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertSee('Em andamento')->assertSee('Costuma levar até 30 min.');
});

it('aberto como página, o endereço do polling leva à tela da busca', function () {
    $owner = User::factory()->create();
    $lote = lotePainelBusca($owner, ConsultaLote::STATUS_PROCESSANDO, dadosPainelPositivoSp());

    actingAs($owner)->get(route('app.consulta.lote.busca-nacional', ['id' => $lote->id]), ['Sec-Fetch-Mode' => 'navigate'])
        ->assertRedirect(route('app.consulta.lote.show', ['id' => $lote->id]));
    actingAs($owner)->get(route('app.consulta.lote.busca-nacional', ['id' => $lote->id]), ['Sec-Fetch-Mode' => 'cors'])
        ->assertOk()->assertHeader('X-Busca-Terminal', '0');
});

it('lote de outra conta não abre o painel', function () {
    $owner = User::factory()->create();
    $intruso = User::factory()->create();
    $lote = lotePainelBusca($owner, ConsultaLote::STATUS_PROCESSANDO, dadosPainelPositivoSp());

    actingAs($intruso)->get(route('app.consulta.lote.busca-nacional', ['id' => $lote->id]))->assertNotFound();
});

it('lote que não é da busca nacional não usa o painel', function () {
    $owner = User::factory()->create();
    $lote = lotePainelBusca($owner, ConsultaLote::STATUS_PROCESSANDO, []);
    $lote->update(['resultado_resumo' => []]);

    actingAs($owner)->get(route('app.consulta.lote.busca-nacional', ['id' => $lote->id]))->assertNotFound();
});
