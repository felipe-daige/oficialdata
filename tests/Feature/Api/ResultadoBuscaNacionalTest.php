<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Api\BuscaNacional\ResultadoBuscaNacional;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Resultado da busca nacional (24/11/2026): cada processo conta UMA vez, no tribunal do próprio número.
 * O lote 1170 tinha 1.923 linhas e 1.564 processos, e as linhas foram parar numa mensagem ao cliente.
 */
const FONTES_RESULTADO_BUSCA = [
    'tjsp_esaj_primeiro_grau', 'tjsc_eproc_primeiro_grau', 'tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau',
    'trf4_processos_primeiro_grau', 'ceat_trt_digital_nacional_trt15', 'ceat_trt_nacional_trt15', 'ceat_trt_digital_nacional_trt12',
];

function loteResultadoBusca(User $owner, array $dados, string $status = ConsultaLote::STATUS_CONCLUIDO): ConsultaLote
{
    $p = Participante::firstOrCreate(['user_id' => $owner->id, 'documento' => '19131243000197'],
        ['cliente_id' => donoTeste($owner->id), 'tipo_documento' => 'PJ', 'razao_social' => 'ALVO RESULTADO']);
    $lote = ConsultaLote::create(['user_id' => $owner->id, 'status' => $status, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'tab_id' => (string) Str::uuid(), 'fontes_selecionadas' => FONTES_RESULTADO_BUSCA, 'origem' => 'consulta',
        'resultado_resumo' => ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => [
            'documento' => '19131243000197', 'fontes' => FONTES_RESULTADO_BUSCA, 'precos' => [], 'fatias' => 1]]]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'consultado_em' => now(), 'resultado_dados' => $dados]);

    return $lote->refresh();
}

function dadosResultadoBusca(): array
{
    $pos = fn (array $registros, array $extra = []) => ['status' => 'Positiva', 'total_registros' => count($registros), 'registros' => $registros] + $extra;

    return [
        'tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'total_registros' => 615, 'tem_mais_paginas' => true,
            'registros' => [['processo' => '0041913-62.2006.8.26.0224', 'classe' => 'Procedimento Comum', 'vara' => '3ª Vara Cível']]],
        'tjsc_eproc_primeiro_grau' => ['status' => 'Negativa', 'total_registros' => 0, 'registros' => []],
        'tjba_pje_primeiro_grau' => $pos([['processo' => '8000001-00.2024.8.05.0001'], ['processo' => '8000002-00.2023.8.05.0001']],
            ['relacao_limitada' => true, 'mensagem' => 'Lista incompleta.']),
        // O recurso leva o mesmo número do principal e traz a classe que o 1º grau não deu.
        'tjba_pje_segundo_grau' => $pos([['processo' => '8000001-00.2024.8.05.0001', 'classe' => 'Apelação', 'vara' => '2ª Câmara']]),
        'trf4_processos_primeiro_grau' => $pos([['processo' => '5000001-00.2022.4.04.7000']]),
        'ceat_trt_digital_nacional_trt15' => $pos([['processo' => '0010001-11.2019.5.15.0001', 'vara' => '1ª Vara'],
            // Bloco antigo: o BNDT ainda dentro dos registros, com número de outra região.
            ['processo' => '0010009-11.2014.5.05.0661', 'vara' => 'BNDT']], ['bndt' => ['0010009-11.2014.5.05.0661']]),
        'ceat_trt_nacional_trt15' => $pos([['processo' => '0010001-11.2019.5.15.0001', 'vara' => '1ª Vara'], ['processo' => '0010002-11.2019.5.15.0001', 'vara' => '2ª Vara']]),
        '_fontes_erro' => ['ceat_trt_digital_nacional_trt12' => ['status' => 'retry', 'codigo' => 0, 'mensagem' => 'O TRT12 não respondeu ao pedido da certidão.']],
    ];
}

it('conta cada processo uma vez, no tribunal do próprio número', function () {
    $r = app(ResultadoBuscaNacional::class)->montar(loteResultadoBusca(User::factory()->create(), dadosResultadoBusca()));
    $n = collect($r['tribunais'])->pluck('n', 'sigla')->all();

    // 1 TJSP listado + 2 TJBA + 1 TRF4 + 2 TRT15 + 1 do BNDT (TRT5); os 614 do TJSP o tribunal só contou.
    expect($r['listados'])->toBe(7)->and($r['nao_listados'])->toBe(614)->and($r['total'])->toBe(621)
        ->and($n)->toBe(['TJSP' => 615, 'TJBA' => 2, 'TRT15' => 2, 'TRF4' => 1, 'TRT5' => 1])
        ->and(collect($r['esferas'])->map(fn ($e) => $e['n'])->all())->toBe(['estadual' => 617, 'trabalhista' => 3, 'federal' => 1, 'superior' => 0])
        ->and($r['bndt'])->toBe(1)
        ->and(array_sum(array_column($r['tribunais'], 'n')))->toBe($r['total']);
});

it('por estado soma o TJ e o TRT de um estado só; o resto fica fora do mapa', function () {
    $r = app(ResultadoBuscaNacional::class)->montar(loteResultadoBusca(User::factory()->create(), dadosResultadoBusca()));

    expect(array_filter(array_map(fn ($u) => $u['n'], $r['ufs'])))->toBe(['BA' => 3, 'SP' => 617])
        ->and(count($r['ufs']))->toBe(27)
        ->and($r['ufs']['SC']['aviso'])->toBeTrue()
        ->and(collect($r['fora_do_mapa'])->pluck('n', 'nome')->all())->toBe(['TRF4' => 1])
        ->and(array_sum(array_column($r['ufs'], 'n')) + array_sum(array_column($r['fora_do_mapa'], 'n')))->toBe($r['total']);
});

it('TRT de dois estados não vai para nenhum deles', function () {
    // 5.08 = Pará e Amapá. Pôr no primeiro afirmaria um estado que o número não diz.
    $dados = ['ceat_trt_digital_nacional_trt15' => ['status' => 'Positiva', 'total_registros' => 1, 'registros' => [['processo' => '0010001-11.2019.5.08.0001', 'vara' => '1ª Vara']]]];
    $r = app(ResultadoBuscaNacional::class)->montar(loteResultadoBusca(User::factory()->create(), $dados));

    expect(array_sum(array_column($r['ufs'], 'n')))->toBe(0)->and($r['fora_do_mapa'])->toBe([['nome' => 'TRT8', 'n' => 1]]);
});

it('o BNDT de certidão negativa também conta, inclusive no bloco antigo', function (array $bloco) {
    $r = app(ResultadoBuscaNacional::class)->montar(loteResultadoBusca(User::factory()->create(),
        ['ceat_trt_digital_nacional_trt15' => ['status' => 'Negativa', 'total_registros' => 0, 'registros' => []] + $bloco]));

    expect($r['total'])->toBe(1)->and($r['bndt'])->toBe(1)->and($r['tribunais'][0]['sigla'])->toBe('TRT5')->and($r['sem_processo'])->toBe(['TRT15']);
})->with([
    'novo' => [['bndt' => ['0010009-11.2014.5.05.0661']]],
    'antigo' => [['processos_por_vara' => [['vara' => 'BNDT', 'processos' => ['0010009-11.2014.5.05.0661']]]]],
]);

it('junta o detalhe que cada fonte deu e diz de onde veio', function () {
    $r = app(ResultadoBuscaNacional::class)->montar(loteResultadoBusca(User::factory()->create(), dadosResultadoBusca()));
    $p = collect($r['processos'])->keyBy('numero');

    expect($p['8000001-00.2024.8.05.0001']['classe'])->toBe('Apelação')
        ->and($p['8000001-00.2024.8.05.0001']['orgao'])->toBe('2ª Câmara')
        ->and($p['0010009-11.2014.5.05.0661']['so_bndt'])->toBeTrue()
        ->and($p['0010009-11.2014.5.05.0661']['orgao'])->toBeNull()
        ->and($r['com_detalhe'])->toBe(2)
        ->and($r['anos'])->toBe([2006 => 1, 2014 => 1, 2019 => 2, 2022 => 1, 2023 => 1, 2024 => 1]);
});

it('o detalhe do próprio tribunal vem antes; o de outro é dito de onde veio', function () {
    $dados = ['pdpj_processos_stj' => ['status' => 'Positiva', 'total_registros' => 2, 'registros' => [
        ['processo' => '8000001-00.2024.8.05.0001', 'classe' => 'Agravo em Recurso Especial', 'vara' => 'Gabinete'],
        ['processo' => '8000002-00.2023.8.05.0001', 'classe' => 'Recurso Especial', 'vara' => 'Gabinete']]]] + dadosResultadoBusca();
    $lote = loteResultadoBusca(User::factory()->create(), $dados);
    $resumo = $lote->resultado_resumo;
    array_unshift($resumo['busca_nacional']['fontes'], 'pdpj_processos_stj');
    $lote->update(['resultado_resumo' => $resumo]);
    $p = collect(app(ResultadoBuscaNacional::class)->montar($lote->refresh())['processos'])->keyBy('numero');

    expect($p['8000001-00.2024.8.05.0001'])->toMatchArray(['classe' => 'Apelação', 'orgao' => '2ª Câmara', 'detalhe_de' => null])
        ->and($p['8000002-00.2023.8.05.0001'])->toMatchArray(['classe' => 'Recurso Especial', 'orgao' => 'Gabinete', 'detalhe_de' => 'STJ']);
});

it('separa quem não respondeu, quem veio incompleto e quem não tem processo', function () {
    $r = app(ResultadoBuscaNacional::class)->montar(loteResultadoBusca(User::factory()->create(), dadosResultadoBusca()));

    expect($r['tribunais_total'])->toBe(6)
        ->and($r['sem_resposta'])->toBe(['TRT12'])
        ->and($r['sem_processo'])->toBe(['TJSC'])
        ->and($r['com_processo'])->toBe(5)
        ->and(collect($r['avisos'])->pluck('tipo', 'sigla')->all())->toBe(['TRT12' => 'falhou', 'TJBA' => 'incompleto', 'TJSP' => 'nao_listado']);
});

it('diz em números o que falta numa lista incompleta', function () {
    $dados = dadosResultadoBusca();
    $dados['tjba_pje_primeiro_grau']['periodos_pendentes'] = [
        ['de' => '2024-10-18', 'ate' => '2024-10-18', 'declarados' => 34, 'entregues' => 30, 'limitada' => false, 'motivo' => 'contado'],
        ['de' => '2024-10-04', 'ate' => '2024-10-04', 'declarados' => 50, 'entregues' => 30, 'limitada' => true, 'motivo' => 'contado']];
    $avisos = collect(app(ResultadoBuscaNacional::class)->montar(loteResultadoBusca(User::factory()->create(), $dados))['avisos'])->pluck('texto', 'sigla');

    expect($avisos['TJBA'])->toBe('Faltam ao menos 24 processos de 2 períodos de autuação entre 04/10/2024 e 18/10/2024. O tribunal não mostra todos numa busca por documento.')
        ->and($avisos['TJSP'])->toBe('O tribunal contou mais 614 processos além dos listados aqui.')
        ->and($avisos['TRT12'])->toContain('não respondeu');
});

it('número sem os 20 dígitos não some nem vira repetição de outro', function () {
    $dados = ['tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'total_registros' => 2, 'registros' => [['processo' => '583.00.2001.123'], ['processo' => null]]]];
    $r = app(ResultadoBuscaNacional::class)->montar(loteResultadoBusca(User::factory()->create(), $dados));

    expect($r['listados'])->toBe(2)->and($r['tribunais'][0]['sigla'])->toBe('TJSP')->and($r['ufs']['SP']['n'])->toBe(2);
});

it('terminada, a tela mostra o resultado com mapa, totais e botões de baixar', function () {
    $owner = User::factory()->create();
    $lote = loteResultadoBusca($owner, dadosResultadoBusca());

    actingAs($owner)->get(route('app.consulta.lote.show', ['id' => $lote->id]))
        ->assertOk()
        ->assertSee('621 processos')
        ->assertSee('em 5 de 6 tribunais')
        ->assertSee('O que esta busca não conseguiu confirmar')
        ->assertSee('data-bnr-mapa', false)
        ->assertSee(route('app.consulta.lote.baixar', ['id' => $lote->id], false), false)
        ->assertSee(route('app.consulta.lote.busca-nacional.planilha', ['id' => $lote->id], false), false)
        // A lista vem sob demanda: com dezenas de milhares de processos a página não pode carregar todos.
        ->assertDontSee('0041913-62.2006.8.26.0224');
});

// Felipe, 25/11/2026: "não há processo" promete o que a busca não alcança (sistema consultado só por número).
it('a tela diz que a busca não achou processo, nunca que não há', function () {
    $owner = User::factory()->create();
    $lote = loteResultadoBusca($owner, dadosResultadoBusca());

    actingAs($owner)->get(route('app.consulta.lote.show', ['id' => $lote->id]))
        ->assertOk()
        ->assertDontSee('não há processo')
        ->assertDontSee('Sem processo')
        ->assertSee('não achou processo')
        ->assertSee('só pelo número do processo');
});

it('a tela traz o alcance como nota discreta no fim, com o mesmo texto do PDF', function () {
    app()->instance(\App\Services\Api\BuscaNacional\AlcanceBuscaNacional::class, new class extends \App\Services\Api\BuscaNacional\AlcanceBuscaNacional
    {
        public function __construct() {}

        public function lacunas(ConsultaLote $lote): array
        {
            return [['sigla' => 'TJRJ', 'sistema' => 'DCP (acervo antigo)', 'grau' => null, 'graus' => [], 'cnj' => false,
                'motivo' => 'Este sistema só pesquisa pelo número do processo, não pelo CPF ou CNPJ.', 'codigo' => 'sem_descoberta_documental']];
        }
    });
    $owner = User::factory()->create();
    $lote = loteResultadoBusca($owner, dadosResultadoBusca());

    actingAs($owner)->get(route('app.consulta.lote.show', ['id' => $lote->id]))
        ->assertOk()
        // Nota no fim, não grupo ao lado de "com processo" (Felipe, 25/11/2026).
        ->assertDontSee('Fora do alcance')
        ->assertSee('Alcance da busca')
        ->assertSee('Só pesquisam pelo número do processo: TJRJ DCP (acervo antigo).');
});

it('em andamento, segue o mapa ao vivo sem o resultado', function () {
    $owner = User::factory()->create();
    $lote = loteResultadoBusca($owner, dadosResultadoBusca(), ConsultaLote::STATUS_PROCESSANDO);

    actingAs($owner)->get(route('app.consulta.lote.show', ['id' => $lote->id]))
        ->assertOk()->assertSee('data-bnp-uf', false)->assertDontSee('data-bnr-mapa', false);
});

it('lista os processos do tribunal em páginas', function () {
    $owner = User::factory()->create();
    $dados = dadosResultadoBusca();
    $dados['tjba_pje_primeiro_grau']['registros'] = array_map(fn ($i) => ['processo' => sprintf('%07d-00.2024.8.05.0001', 8000000 + $i)], range(1, 130));
    $lote = loteResultadoBusca($owner, $dados);
    $url = fn (int $pagina) => route('app.consulta.lote.busca-nacional.processos', ['id' => $lote->id, 'tribunal' => 'TJBA', 'pagina' => $pagina]);

    $um = actingAs($owner)->get($url(1))->assertOk()->getContent();
    $dois = actingAs($owner)->get($url(2))->assertOk()->getContent();

    expect(substr_count($um, 'bnr-proc__numero'))->toBe(100)->and($um)->toContain('data-bnr-mais')
        ->and(substr_count($dois, 'bnr-proc__numero'))->toBe(30)->and($dois)->not->toContain('data-bnr-mais');
    actingAs($owner)->get($url(3))->assertOk()->assertDontSee('bnr-proc__numero', false);
    actingAs($owner)->get(route('app.consulta.lote.busca-nacional.processos', ['id' => $lote->id, 'tribunal' => 'TJXX']))->assertOk()->assertDontSee('bnr-proc__numero', false);
});

it('baixa o relatório próprio em PDF e a planilha com todos os processos, cada um uma vez', function () {
    $owner = User::factory()->create();
    $lote = loteResultadoBusca($owner, dadosResultadoBusca());

    $pdf = actingAs($owner)->get(route('app.consulta.lote.baixar', ['id' => $lote->id]))->assertOk();
    expect($pdf->headers->get('content-disposition'))->toContain('busca_nacional_'.$lote->id.'.pdf')->and($pdf->getContent())->toStartWith('%PDF');

    $csv = actingAs($owner)->get(route('app.consulta.lote.busca-nacional.planilha', ['id' => $lote->id]))->assertOk()->streamedContent();
    $linhas = array_values(array_filter(explode("\n", trim($csv))));
    expect($linhas)->toHaveCount(8)->and(substr_count($csv, '8000001-00.2024.8.05.0001'))->toBe(1)->and($csv)->toContain('Apelação');
});

it('sem processo nenhum, tela e PDF saem', function () {
    $owner = User::factory()->create();
    $vazio = fn () => ['status' => 'Negativa', 'total_registros' => 0, 'registros' => []];
    $lote = loteResultadoBusca($owner, array_fill_keys(FONTES_RESULTADO_BUSCA, $vazio()));

    actingAs($owner)->get(route('app.consulta.lote.show', ['id' => $lote->id]))->assertOk()->assertSee('Nenhum processo');
    actingAs($owner)->get(route('app.consulta.lote.baixar', ['id' => $lote->id]))->assertOk();
});

it('resultado de outra conta, ou de busca em andamento, não abre', function () {
    $owner = User::factory()->create();
    $lote = loteResultadoBusca($owner, dadosResultadoBusca());
    $aberto = loteResultadoBusca($owner, dadosResultadoBusca(), ConsultaLote::STATUS_PROCESSANDO);
    $rotas = ['app.consulta.lote.busca-nacional.processos', 'app.consulta.lote.busca-nacional.planilha'];
    foreach ($rotas as $rota) {
        actingAs(User::factory()->create())->get(route($rota, ['id' => $lote->id, 'tribunal' => 'TJBA']))->assertNotFound();
        actingAs($owner)->get(route($rota, ['id' => $aberto->id, 'tribunal' => 'TJBA']))->assertNotFound();
    }
});

it('a PDPJ ao lado da própria não soma de novo o que a própria já contou', function () {
    $fontes = ['tjmg_eproc_primeiro_grau', 'pdpj_processos_tjmg'];
    $linha = fn (int $i) => ['processo' => sprintf('50000%02d-00.2021.8.13.0525', $i)];
    $lote = loteResultadoBusca(User::factory()->create(), [
        // 200 no eproc (2 listados) e 250 na base nacional (2 listados, 1 deles o mesmo do eproc).
        'tjmg_eproc_primeiro_grau' => ['status' => 'Positiva', 'total_registros' => 200, 'registros' => [$linha(1), $linha(2)]],
        'pdpj_processos_tjmg' => ['status' => 'Positiva', 'total_registros' => 250, 'registros' => [$linha(2), $linha(3)]],
    ]);
    $resumo = $lote->resultado_resumo;
    $resumo['busca_nacional']['fontes'] = $fontes;
    $lote->update(['fontes_selecionadas' => $fontes, 'resultado_resumo' => $resumo]);

    $r = app(ResultadoBuscaNacional::class)->montar($lote->refresh());

    // 3 listados + 198 que só o eproc contou = 201; a base nacional conta 250, então faltam mais 49.
    expect($r['listados'])->toBe(3)->and($r['nao_listados'])->toBe(247)->and($r['total'])->toBe(250);
});
