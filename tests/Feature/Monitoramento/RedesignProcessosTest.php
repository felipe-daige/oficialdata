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
    'indisponivel' => [['status_consulta' => 'INDISPONIVEL'], 'retry', 'indisponivel'],
    'erro' => [[], 'fatal', 'erro'],
]);

test('sem sinal terminal nao vira sucesso nem ausencia', function () {
    $this->lote->update(['status' => 'concluido', 'processado_em' => now()]);
    expect(array_column(app(ResultadoBuscaProcessos::class)->snapshot($this->lote)['fontes'], 'estado'))->toBe(['sem_atualizacao', 'sem_atualizacao']);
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
