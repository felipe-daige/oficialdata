<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Processo;
use App\Models\User;
use App\Services\Monitoramento\ResultadoBuscaProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->user = User::factory()->create();
    $this->cliente = Cliente::create(['user_id' => $this->user->id, 'nome' => 'Alvo da busca', 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191']);
    $this->lote = ConsultaLote::create(['user_id' => $this->user->id, 'status' => 'processando', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'fontes_selecionadas' => ['tjsp_segundo_grau', 'tjmg_eproc_primeiro_grau'], 'tab_id' => 'redesign-teste']);
    $this->row = ConsultaResultado::create(['consulta_lote_id' => $this->lote->id, 'cliente_id' => $this->cliente->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => $this->cliente->documento, 'status' => 'pendente', 'resultado_dados' => []]);
});

function processoRedesign(User $user, Cliente $cliente, string $numero): Processo
{
    return Processo::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'numero_cnj' => $numero, 'numero_formatado' => Processo::formatarNumero($numero), 'tribunal' => 'TJSP', 'monitorado' => false, 'ultima_vez_visto_em' => now()]);
}

function respostaRedesign(string $numero): array
{
    return ['tjsp_segundo_grau' => ['status' => 'Positiva', 'total_registros' => 1, 'registros' => [['processo' => $numero]]], '_fontes_meta' => ['tjsp_segundo_grau' => ['status' => 'sucesso', 'em' => now()->toIso8601String()]]];
}

test('a entrada oferece busca inline e o que pede acao, sem modal intermediario', function () {
    // Painel de 2026-10-25: os 4 atalhos saíram (as abas de cima já levam ao acervo, prazos e
    // vigilância); no lugar, os números do que pede ação e a busca inline no topo.
    $this->actingAs($this->user)->get('/app/processos')->assertOk()
        ->assertSee('Precisa de você')->assertSee('Prazos em aberto')
        ->assertSee('Novidades que você não viu')->assertSee('Buscas recentes')->assertSee('/app/prazos')
        ->assertDontSee('processos-atalhos', false)
        ->assertDontSee('id="modal-buscar-processos"', false)->assertSee('id="input-buscar-processos"', false);
});

test('o historico so mostra lotes processuais da propria conta', function () {
    $outro = User::factory()->create();
    $alheio = ConsultaLote::create(['user_id' => $outro->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'fontes_selecionadas' => ['tjsp_segundo_grau'], 'tab_id' => 'outra-conta']);
    $naoProcessual = ConsultaLote::create(['user_id' => $this->user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'fontes_selecionadas' => ['cndt']]);
    $this->actingAs($this->user)->get('/app/processos')->assertOk()
        ->assertSee('/app/processos/busca/'.$this->lote->id, false)
        ->assertDontSee('/app/processos/busca/'.$naoProcessual->id.'"', false)
        ->assertDontSee('/app/processos/busca/'.$alheio->id.'"', false)->assertSee('Alvo da busca');
});

test('consulta repetida conta retornados conhecidos e exclui acervo simultaneo e apensos', function () {
    $numero = '10007440420268260022';
    $deOutraBusca = '10036434720248260344';
    $p = processoRedesign($this->user, $this->cliente, $numero);
    $p->update(['ultima_vez_visto_em' => now()->subDays(2)]);
    processoRedesign($this->user, $this->cliente, $deOutraBusca);
    $dados = respostaRedesign($numero);
    $dados['tjsp_segundo_grau']['registros'][0]['processo_principal'] = $deOutraBusca;
    $this->row->update(['resultado_dados' => $dados]);
    $this->actingAs($this->user)->getJson('/app/processos/busca/'.$this->lote->id.'/status')
        ->assertOk()->assertJsonPath('encontrados', 1)->assertJsonPath('vinculo_exato', true)
        ->assertJsonPath('fontes.0.estado', 'concluida')->assertJsonPath('fontes.1.estado', 'aguardando');
    $this->getJson('/app/processos/busca/'.$this->lote->id.'?fragmento=processos')->assertOk()
        ->assertSee(Processo::formatarNumero($numero))->assertDontSee(Processo::formatarNumero($deOutraBusca));
    Http::assertNothingSent();
});

test('ordem do executor e cadastro injetado nao antecipam sucesso de fontes', function () {
    $this->row->update(['resultado_dados' => ['_rede_execucao' => ['tab_id' => $this->lote->tab_id, 'ativa' => 'tjmg_eproc_primeiro_grau', 'fontes' => [
        ['chave' => 'cadastro', 'nome' => 'Cadastro', 'atributos' => ['razao_social']],
        ['chave' => 'tjmg_eproc_primeiro_grau', 'nome' => 'TJMG', 'atributos' => ['tjmg_eproc_primeiro_grau']],
        ['chave' => 'tjsp_segundo_grau', 'nome' => 'TJSP', 'atributos' => ['tjsp_segundo_grau']],
    ]]]]);
    expect(array_column(app(ResultadoBuscaProcessos::class)->snapshot($this->lote)['fontes'], 'estado'))->toBe(['aguardando', 'consultando']);
});

test('vazio parcial indisponivel e falha sao estados distintos', function (array $bloco, string $status, string $esperado) {
    $this->row->update(['resultado_dados' => ['tjsp_segundo_grau' => $bloco, '_fontes_meta' => ['tjsp_segundo_grau' => ['status' => $status, 'em' => now()->toIso8601String()]]]]);
    expect(app(ResultadoBuscaProcessos::class)->snapshot($this->lote)['fontes'][0]['estado'])->toBe($esperado);
})->with([
    'vazio' => [['status' => 'Negativa', 'nada_consta' => true, 'registros' => [], 'total_registros' => 0], 'sucesso', 'vazio'],
    'parcial' => [['status' => 'Positiva', 'registros' => [['processo' => '10007440420268260022']], 'total_registros' => 1, 'tem_mais_paginas' => true], 'sucesso', 'parcial'],
    'teto sem pagina compravel' => [['status' => 'Positiva', 'registros' => [['processo' => '10007440420268260022']], 'total_registros' => 1, 'relacao_limitada' => true], 'sucesso', 'parcial'],
    'acervo parcialmente consultado' => [['status' => 'Negativa', 'registros' => [], 'total_registros' => 0, 'relacao_parcial' => true], 'sucesso', 'parcial'],
    'indice com cursor pendente' => [['status' => 'Positiva', 'registros' => [['processo' => '10007440420268260022']], 'indice_truncado' => true], 'sucesso', 'parcial'],
    'historico fora da janela recente' => [['status' => 'Positiva', 'registros' => [['processo' => '10007440420268260022']], 'janela_recente' => ['acervo_excede' => false]], 'sucesso', 'parcial'],
    'relacao persistida menor que total' => [['status' => 'Positiva', 'registros' => [['processo' => '10007440420268260022']], 'total_registros' => 50], 'sucesso', 'parcial'],
    'indisponivel' => [['status_consulta' => 'INDISPONIVEL'], 'retry', 'indisponivel'],
    'indisponivel pelo status do normalizador SAJ' => [['status' => 'INDISPONIVEL'], 'retry', 'indisponivel'],
    'erro' => [[], 'fatal', 'erro'],
]);

test('cobertura conserva data e ressalvas da execucao sem reconsultar', function () {
    $dados = respostaRedesign('10007440420268260022');
    $dados['tjsp_segundo_grau']['consultado_em'] = '2026-10-15T12:30:00Z';
    $dados['tjsp_segundo_grau']['mensagem'] = 'Acervo limitado pela origem.';
    $this->row->update(['resultado_dados' => $dados]);
    $fonte = app(ResultadoBuscaProcessos::class)->snapshot($this->lote)['fontes'][0];
    expect($fonte['consultado_em'])->toBe('2026-10-15T12:30:00Z')
        ->and($fonte['ressalvas'])->toBe(['Acervo limitado pela origem.']);
    $html = $this->actingAs($this->user)->getJson('/app/processos/busca/'.$this->lote->id.'?fragmento=processos')->assertOk()->json('html');
    expect($html)->toContain('data-cobertura-executada', '2026-10-15T12:30:00Z', 'Acervo limitado pela origem.',
        'Data da consulta não informada pela fonte.', 'Esta busca não atesta ausência de antecedentes',
        'Escolher certidões e outros complementos', 'alvo=cliente%3A'.$this->cliente->id);
    Http::assertNothingSent();
});

test('resposta vazia conserva horario do executor sem atribuir data a origem', function () {
    $this->row->update(['resultado_dados' => [
        'tjsp_segundo_grau' => ['registros' => [], 'total_registros' => 0],
        '_fontes_meta' => ['tjsp_segundo_grau' => ['status' => 'sucesso', 'em' => '2026-11-01T09:30:00Z']],
    ]]);
    $fonte = app(ResultadoBuscaProcessos::class)->snapshot($this->lote)['fontes'][0];
    expect($fonte)->toMatchArray(['estado' => 'vazio', 'consultado_em' => null, 'registrado_em' => '2026-11-01T09:30:00Z']);
    $html = $this->actingAs($this->user)->getJson('/app/processos/busca/'.$this->lote->id.'?fragmento=processos')->assertOk()->json('html');
    expect($html)->toContain('Atualização registrada pelo sistema:', '2026-11-01T09:30:00Z', '01/11/2026 06:30', 'A fonte não informou data própria.');
    Http::assertNothingSent();
});

test('graus salvos no pedido sobrevivem a alteracoes no registro atual da fonte', function () {
    $numero = '10007440420268260022';
    $this->row->update(['resultado_dados' => respostaRedesign($numero)]);
    $this->lote->update(['resultado_resumo' => ['pedido_busca' => ['cobertura' => [
        'tjsp_segundo_grau' => ['graus' => [1, 2], 'limite' => 'Escopo histórico salvo'],
    ]]]]);
    expect(app(ResultadoBuscaProcessos::class)->snapshot($this->lote)['ocorrencias'][$numero][0]['graus'])->toBe([1, 2]);
    Http::assertNothingSent();
});

test('sem sinal terminal nao vira sucesso nem ausencia', function () {
    $this->lote->update(['status' => 'concluido', 'processado_em' => now()]);
    expect(array_column(app(ResultadoBuscaProcessos::class)->snapshot($this->lote)['fontes'], 'estado'))->toBe(['sem_atualizacao', 'sem_atualizacao']);
});

test('numero unico conserva respostas de cada fonte sem inventar participacao', function () {
    $numero = '10007440420268260022';
    $dados = respostaRedesign($numero);
    $dados['tjsp_segundo_grau']['registros'][0]['parte_consultada_polo'] = 'Recorrido';
    $dados['tjsp_segundo_grau']['registros'][0]['situacao'] = 'Arquivado';
    $dados['tjmg_eproc_primeiro_grau'] = ['registros' => [['processo' => $numero]], 'total_registros' => 1];
    $this->row->update(['resultado_dados' => $dados]);
    $snapshot = app(ResultadoBuscaProcessos::class)->snapshot($this->lote);
    expect($snapshot['numeros'])->toBe([$numero])
        ->and($snapshot['ocorrencias'][$numero])->toHaveCount(2)
        ->and($snapshot['ocorrencias'][$numero][0])->toMatchArray(['graus' => [2], 'participacao' => 'Recorrido', 'situacao' => 'Arquivado'])
        ->and($snapshot['ocorrencias'][$numero][1])->toMatchArray(['graus' => [1], 'participacao' => null, 'situacao' => null]);
});

test('PDF da busca preserva cobertura e exclui processos de outras buscas e contas', function () {
    $numero = '10007440420268260022';
    processoRedesign($this->user, $this->cliente, $numero);
    processoRedesign($this->user, $this->cliente, '10036434720248260344');
    $dados = respostaRedesign($numero);
    $dados['tjsp_segundo_grau']['mensagem'] = 'Recorte da origem para o relatório.';
    $this->row->update(['resultado_dados' => $dados]);
    $capturado = null;
    \Illuminate\Support\Facades\View::composer('reports.processo.lote', function ($view) use (&$capturado) {
        $capturado = $view->getData();
    });
    $url = '/app/processos/relatorio-lote.pdf?alvo=cliente:'.$this->cliente->id.'&busca='.$this->lote->id;
    $pdf = $this->actingAs($this->user)->get($url)->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf')
        ->and(strlen($pdf->getContent()))->toBeGreaterThan(1000)
        ->and($capturado['total'])->toBe(1)
        ->and($capturado['processos']->first()['processo']->numero_cnj)->toBe($numero)
        ->and($capturado['buscaRelatorio']['fontes'][0]['ressalvas'])->toBe(['Recorte da origem para o relatório.']);
    $outraParte = Cliente::create(['user_id' => $this->user->id, 'nome' => 'Outra', 'documento' => '00360305000104', 'tipo_pessoa' => 'PJ']);
    $this->get('/app/processos/relatorio-lote.pdf?alvo=cliente:'.$outraParte->id.'&busca='.$this->lote->id)->assertNotFound();
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    Http::assertNothingSent();
});

test('fonte unificada preserva as instancias do mesmo CNJ sem atribuir seus dois graus a cada processo', function () {
    $numero = '10007440420268260022';
    processoRedesign($this->user, $this->cliente, $numero);
    $this->lote->update(['fontes_selecionadas' => ['tjmt_processos']]);
    $this->row->update(['resultado_dados' => [
        'tjmt_processos' => ['total_registros' => 3, 'registros' => [
            ['processo' => $numero, 'instancia' => '1º grau — Apolo'],
            ['processo' => $numero, 'instancia' => '2º grau — PJe'],
            ['processo' => $numero],
        ]],
        '_fontes_meta' => ['tjmt_processos' => ['status' => 'sucesso', 'em' => now()->toIso8601String()]],
    ]]);
    $snapshot = app(ResultadoBuscaProcessos::class)->snapshot($this->lote);
    expect($snapshot['numeros'])->toBe([$numero])
        ->and($snapshot['ocorrencias'][$numero])->toHaveCount(3)
        ->and(array_column($snapshot['ocorrencias'][$numero], 'instancia_informada'))->toBe(['1º grau — Apolo', '2º grau — PJe', null])
        ->and(array_column($snapshot['ocorrencias'][$numero], 'grau_informado'))->toBe([null, null, null]);
    $capturado = null;
    \Illuminate\Support\Facades\View::composer('reports.processo.lote', function ($view) use (&$capturado) {
        $capturado = $view->getData();
    });
    $pdf = $this->actingAs($this->user)->get('/app/processos/relatorio-lote.pdf?alvo=cliente:'.$this->cliente->id.'&busca='.$this->lote->id)->assertOk();
    if (getenv('VARREDURA_PDF_VISUAL') === '1') {
        file_put_contents('/tmp/varredura-instancias.pdf', $pdf->getContent());
    }
    $html = view('reports.processo.lote', $capturado)->render();
    expect($html)->toContain('1º grau — Apolo', '2º grau — PJe', 'não informada nesta resposta', 'acervo da fonte: grau(s) 1, 2');
    Http::assertNothingSent();
});

test('PDF da busca oferece todos os volumes sem repetir os primeiros quarenta', function () {
    $numeros = [];
    foreach (range(1, 41) as $i) {
        $numero = str_pad((string) $i, 7, '0', STR_PAD_LEFT).'0420268260022';
        processoRedesign($this->user, $this->cliente, $numero);
        $numeros[] = $numero;
    }
    $dados = respostaRedesign($numeros[0]);
    $dados['tjsp_segundo_grau']['registros'] = array_map(fn ($n) => ['processo' => $n], $numeros);
    $dados['tjsp_segundo_grau']['total_registros'] = 41;
    $this->row->update(['resultado_dados' => $dados]);
    $capturado = null;
    \Illuminate\Support\Facades\View::composer('reports.processo.lote', function ($view) use (&$capturado) {
        $capturado = $view->getData();
    });
    $url = '/app/processos/relatorio-lote.pdf?alvo=cliente:'.$this->cliente->id.'&busca='.$this->lote->id;
    $pdf = $this->actingAs($this->user)->get($url.'&volume=2')->assertOk();
    if (getenv('VARREDURA_PDF_VISUAL') === '1') {
        file_put_contents('/tmp/varredura-volume-2.pdf', $pdf->getContent());
    }
    expect($capturado['total'])->toBe(41)
        ->and($capturado['processos'])->toHaveCount(1)
        ->and($capturado['processos']->first()['processo']->numero_cnj)->toBe($numeros[40])
        ->and($capturado['volumesRelatorio']['total'])->toBe(2)
        ->and($capturado['volumesRelatorio']['anterior'])->toContain('volume=1')
        ->and($capturado['volumesRelatorio']['proximo'])->toBeNull();
    $this->get($url.'&volume=3')->assertNotFound();
    Http::assertNothingSent();
});

test('PDF conserva todas as fontes e limites de uma cobertura extensa', function () {
    $provas = config('varredura_judicial.fontes');
    $chaves = array_keys($provas);
    $numero = '10007440420268260022';
    processoRedesign($this->user, $this->cliente, $numero);
    $dados = ['_fontes_meta' => []];
    $cobertura = [];
    foreach ($provas as $chave => $prova) {
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chave);
        $dados[$fonte->fornece()[0]] = [
            'registros' => [['processo' => $numero]], 'total_registros' => 1,
            'consultado_em' => '2026-11-01T12:00:00Z',
        ];
        $dados['_fontes_meta'][$chave] = ['status' => 'sucesso', 'em' => '2026-11-01T12:00:00Z'];
        $cobertura[$chave] = ['limite' => $prova['limite'], 'graus' => $fonte->grausAtendidos()];
    }
    $this->lote->update(['fontes_selecionadas' => $chaves, 'status' => 'concluido',
        'resultado_resumo' => ['pedido_busca' => ['cobertura' => $cobertura]]]);
    $this->row->update(['resultado_dados' => $dados, 'status' => 'concluido']);
    $capturado = null;
    \Illuminate\Support\Facades\View::composer('reports.processo.lote', function ($view) use (&$capturado) {
        $capturado = $view->getData();
    });
    $pdf = $this->actingAs($this->user)->get('/app/processos/relatorio-lote.pdf?alvo=cliente:'.$this->cliente->id.'&busca='.$this->lote->id)->assertOk();
    if (getenv('VARREDURA_PDF_VISUAL') === '1') {
        file_put_contents('/tmp/varredura-cobertura-completa.pdf', $pdf->getContent());
    }
    expect(array_column($capturado['buscaRelatorio']['fontes'], 'chave'))->toBe($chaves)
        ->and(array_column($capturado['buscaRelatorio']['fontes'], 'limite_contratado'))->toBe(array_column($provas, 'limite'))
        ->and($capturado['buscaRelatorio']['ocorrencias'][$numero])->toHaveCount(count($chaves))
        ->and($capturado['total'])->toBe(1)
        ->and(strlen($pdf->getContent()))->toBeGreaterThan(1000);
    Http::assertNothingSent();
});

test('status e fragmento recusam lote de outra conta e AJAX de navegacao continua HTML', function () {
    $this->actingAs(User::factory()->create())->getJson('/app/processos/busca/'.$this->lote->id.'/status')->assertNotFound();
    $this->getJson('/app/processos/busca/'.$this->lote->id.'?fragmento=processos')->assertNotFound();
    $this->actingAs($this->user)->get('/app/processos/busca/'.$this->lote->id, ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8')->assertSee('processos-resultado');
});

test('fragmento parcial apresenta a lista antes de encerrar e nao inclui a pagina inteira', function () {
    $numero = '10007440420268260022';
    processoRedesign($this->user, $this->cliente, $numero);
    $this->row->update(['resultado_dados' => respostaRedesign($numero)]);
    $r = $this->actingAs($this->user)->getJson('/app/processos/busca/'.$this->lote->id.'?fragmento=processos')->assertOk()->assertJsonPath('total', 1);
    expect($r->json('html'))->toContain('data-selecionar-processo')->not->toContain('<!DOCTYPE', 'id="processos-page"');
});

test('painel prioriza monitoramentos e permite retomar buscas depois da carteira', function () {
    $html = $this->actingAs($this->user)->get('/app/processos')->assertOk()->getContent();
    expect(strpos($html, 'id="processos-monitoramentos"'))->toBeLessThan(strpos($html, 'id="processos-recentes"'));
    // Caixa única (27/10/2026), a mesma do acervo.
    expect($html)->toContain('data-caixa-adicionar')->toContain('Número do processo, CPF/CNPJ, OAB');
});

test('a busca lista em tabela e preserva monitorar, relatorio e partes', function () {
    $numero = '10007440420268260022';
    $p = processoRedesign($this->user, $this->cliente, $numero);
    $p->update(['classe' => 'Ação de cobrança', 'polos' => ['reqte' => 'Empresa Autora', 'reqdo' => 'Empresa Ré'], 'foro' => 'Foro central']);
    $this->row->update(['resultado_dados' => respostaRedesign($numero)]);
    $html = $this->actingAs($this->user)->getJson('/app/processos/busca/'.$this->lote->id.'?fragmento=processos')->assertOk()->json('html');
    // Busca em tabela (2026-10-25): a parte buscada vira "Contra"; sem casar com os polos, a linha
    // mostra as duas partes. Monitorar e o relatório em PDF continuam na linha.
    expect($html)->toContain('class="acervo-tabela', '>Contra<', 'Ação de cobrança', 'Empresa Autora', 'Empresa Ré', 'Foro central', 'data-monitorar="'.$numero.'"', 'Gerar relatório (PDF)')
        ->not->toContain('processo-previa', 'Cliente vinculado', 'Cliente: Alvo da busca');
});

test('acompanhamento canonico conserva estados e falhas de cada fonte', function () {
    $dados = respostaRedesign('10007440420268260022');
    $dados['_fontes_meta']['tjmg_eproc_primeiro_grau'] = ['status' => 'retry', 'em' => now()->toIso8601String()];
    $dados['tjmg_eproc_primeiro_grau'] = ['status_consulta' => 'INDISPONIVEL'];
    $this->row->update(['resultado_dados' => $dados]);
    $this->actingAs($this->user)->get('/app/processos/busca/'.$this->lote->id)->assertOk()
        ->assertSee('data-processos-acompanhamento', false)
        ->assertSee('tjsp_segundo_grau')->assertSee('tjmg_eproc_primeiro_grau')
        ->assertSee('1 sem resposta');
});

test('a busca poe os novos no acervo primeiro e recorta por monitoramento', function () {
    $novoNumero = '10007440420268260022';
    $antigoNumero = '00419136220068260224';
    $novo = processoRedesign($this->user, $this->cliente, $novoNumero);
    $antigo = processoRedesign($this->user, $this->cliente, $antigoNumero);
    // "Novo" = entrou no acervo por esta busca (primeira vez visto depois que o lote abriu).
    $novo->update(['primeira_vez_em' => now()->addSecond()]);
    $antigo->update(['primeira_vez_em' => now()->subYear(), 'monitorado' => true]);
    $dados = respostaRedesign($novoNumero);
    $dados['tjsp_segundo_grau']['registros'][] = ['processo' => $antigoNumero];
    $dados['tjsp_segundo_grau']['total_registros'] = 2;
    $this->row->update(['resultado_dados' => $dados]);

    $html = $this->actingAs($this->user)->getJson('/app/processos/busca/'.$this->lote->id.'?fragmento=processos')->assertOk()->json('html');
    expect($html)->toContain('Novos no acervo <strong>1</strong>', 'Não monitorados <strong>1</strong>', 'Já monitorados <strong>1</strong>', 'class="acervo-novo"')
        ->and(strpos($html, $novo->numero_formatado))->toBeLessThan(strpos($html, $antigo->numero_formatado))
        ->and(substr_count($html, 'class="acervo-novo"'))->toBe(1);

    $recorte = $this->actingAs($this->user)->getJson('/app/processos/busca/'.$this->lote->id.'?fragmento=processos&recorte=monitorados')->assertOk()->json('html');
    expect($recorte)->toContain($antigo->numero_formatado)->not->toContain($novo->numero_formatado)
        // As pílulas seguem contando a relação inteira.
        ->toContain('Novos no acervo <strong>1</strong>');
});
