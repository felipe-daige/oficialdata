<?php

use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\ProcessoPasta;
use App\Models\User;
use App\Services\Monitoramento\Estudio\CarteiraEstudio;
use App\Services\Monitoramento\Estudio\ListasEstudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const ESTUDIO_PROCESSOS = '/app/processos/studio';

beforeEach(function () {
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
    $this->processo = Processo::create([
        'user_id' => $this->admin->id, 'numero_cnj' => '12345678920268260001',
        'tribunal' => 'TJSP', 'classe' => 'Execução', 'primeira_vez_em' => now()->subDay(),
        'polos' => ['autor' => 'Cliente de teste', 'reu' => 'Outra parte'],
        'eproc_chave' => 'segredo-eproc', 'extras' => ['nao_exibir' => 'segredo-extras'],
    ]);
});

it('restringe o piloto ao titular administrador em leitura e escrita', function () {
    $this->actingAs(User::factory()->create())->get(ESTUDIO_PROCESSOS)->assertForbidden();
    $this->getJson(ESTUDIO_PROCESSOS.'/atos')->assertForbidden();
    $this->postJson(ESTUDIO_PROCESSOS.'/pastas', ['nome' => 'Pasta', 'cor' => 1])->assertForbidden();
});

it('aplica à gaveta a mesma posse e permissão dos detalhes', function () {
    $outro = Processo::create(['user_id' => User::factory()->create()->id, 'numero_cnj' => '22345678920268260001']);
    $url = fn (Processo $p) => route('app.processos.studio.gaveta', ['processo' => $p->id]);
    $this->getJson($url($outro))->assertNotFound();
    $this->processo->update(['excluido_em' => now()]);
    $this->getJson($url($this->processo))->assertNotFound();
    $this->actingAs(User::factory()->create())->getJson($url($this->processo))->assertForbidden();
});

it('monta o item da carteira sem usar situação padrão, nomes duvidosos ou atos fora da cobertura', function () {
    $pessoa = DB::table('pessoas')->insertGetId([
        'user_id' => $this->admin->id, 'documento' => '00000000000', 'nome' => 'Cliente de Teste',
    ]);
    $processo = $this->processo;
    $processo->forceFill(['pessoa_id' => $pessoa, 'polos' => [
        'autor' => 'Cliente de Teste', 'reu' => [['nome' => 'Empresa Imaginária'], ['nome' => 'Companhia Fictícia']],
    ]])->save();
    $primeiro = $processo->movimentacoes()->create(['data' => today()->subDay(), 'texto' => 'Ato inicial', 'hash' => 'inicial', 'historica' => true]);
    $processo->movimentacoes()->create(['data' => today(), 'texto' => 'Ato restrito', 'hash' => 'restrito',
        'tier' => 'RELEVANTE', 'detectada_em' => now()]);
    $url = route('app.processos.studio.gaveta', ['processo' => $processo->id]);

    $resposta = $this->getJson($url)->assertOk();
    expect($resposta->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    $resposta->assertJsonPath('item.id', $processo->numero_cnj)->assertJsonPath('item.cnj', $processo->numero_cnj)
        ->assertJsonPath('item.carteira', ['id' => $processo->id, 'monitorado' => false, 'lido' => true])
        ->assertJsonPath('item.lado', 'autora')->assertJsonPath('item.ativo', null)->assertJsonPath('item.url', null)
        ->assertJsonPath('item.ato', $primeiro->texto)
        ->assertJsonPath('item.contrapartes', ['Empresa Imaginária', 'Companhia Fictícia'])
        ->assertJsonPath('acompanhamento', ['prazo' => null, 'responsavel' => null, 'anotacao' => null, 'novidades' => 0])
        ->assertDontSee('Ato restrito')->assertDontSee('segredo-eproc')->assertDontSee('segredo-extras');

    $processo->update(['polos' => ['autor' => 'Cliente de Teste', 'reu' => 'Empresa Imaginária, Companhia Fictícia']]);
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'item.contrapartes');
    Http::assertNothingSent();
});

it('resume o próximo compromisso aberto, a anotação fixada mais recente e as novidades da carteira', function () {
    $processo = $this->processo;
    $processo->update(['monitorado' => true]);
    $base = ESTUDIO_PROCESSOS.'/'.$processo->id;
    $hoje = today(CarteiraEstudio::FUSO);
    $ato = $processo->movimentacoes()->create(['data' => $hoje, 'texto' => 'Ato novo', 'hash' => 'novo', 'detectada_em' => now()]);
    $processo->movimentacoes()->create(['data' => $hoje->copy()->subDay(), 'texto' => 'Ato histórico', 'hash' => 'hist', 'historica' => true]);

    foreach ([
        ['Prazo passado', false, -1], ['Concluído', true, 0], ['Próximo compromisso', false, 0], ['Tarefa futura', false, 2],
    ] as [$titulo, $concluido, $dias]) {
        DB::table('processo_estudio_compromissos')->insert([
            'processo_id' => $processo->id, 'titulo' => $titulo, 'concluido' => $concluido, 'tipo' => 'prazo',
            'data' => $hoje->copy()->addDays($dias)->toDateString(), 'hora' => '14:35', 'responsavel_id' => $this->admin->id,
        ]);
    }
    foreach ([['Fixada anterior', true], ['Fixada mais recente', true], ['Sem fixar', false]] as [$texto, $fixada]) {
        $this->postJson($base.'/anotacoes', compact('texto', 'fixada'))->assertOk();
    }
    $novidades = $this->postJson(ESTUDIO_PROCESSOS.'/carteira')->assertOk()->json('cases.0.unread');
    expect($novidades)->toBe(1);

    $this->getJson($base.'/gaveta')->assertOk()
        ->assertJsonPath('acompanhamento.prazo', ['titulo' => 'Próximo compromisso', 'data' => $hoje->toDateString(), 'hora' => '14:35'])
        ->assertJsonPath('acompanhamento.responsavel', trim($this->admin->name.' '.$this->admin->sobrenome))
        ->assertJsonPath('acompanhamento.anotacao', 'Fixada mais recente')
        ->assertJsonPath('acompanhamento.novidades', $novidades);
    $this->putJson($base.'/marcas', ['ato' => 'm:'.$ato->id, 'lido' => true])->assertNoContent();
    $this->getJson($base.'/gaveta')->assertOk()->assertJsonPath('acompanhamento.novidades', 0);
});

it('abre OAB e alertas em página completa pelo painel e pelo acervo somente para quem acessa o Estúdio', function (string $origem) {
    $destino = ESTUDIO_PROCESSOS.'#alertas';
    $html = $this->get($origem, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $links = (new DOMXPath($dom))->query('//nav[@data-abas-faixa="processos"]/a[@href="'.$destino.'"]');

    expect($links->length)->toBe(1)
        ->and(trim($links->item(0)->textContent))->toBe('OAB e alertas')
        ->and($links->item(0)->hasAttribute('data-link'))->toBeFalse();

    $this->actingAs(User::factory()->create())->get($origem)->assertOk()->assertDontSee($destino, false);
})->with(['/app/processos', '/app/processos/acervo']);

it('entrega a carteira sem expor credenciais, processos invisíveis ou atos fora da cobertura', function () {
    $outro = Processo::create(['user_id' => User::factory()->create()->id, 'numero_cnj' => '22345678920268260001']);
    Processo::create(['user_id' => $this->admin->id, 'numero_cnj' => '42345678920268260001', 'arquivado_em' => now()]);
    Processo::create(['user_id' => $this->admin->id, 'numero_cnj' => '52345678920268260001', 'excluido_em' => now()]);
    $ato = $this->processo->movimentacoes()->create(['data' => today(), 'texto' => 'restrito', 'teor' => 'sigiloso', 'tier' => 'RELEVANTE', 'hash' => 'a', 'detectada_em' => now()]);
    $this->processo->movimentacoes()->create(['data' => today(), 'texto' => 'Ato inicial', 'hash' => 'b', 'historica' => true]);

    $res = $this->get(ESTUDIO_PROCESSOS)->assertOk()->assertSee('estudio-processos.js')
        ->assertDontSee('segredo-eproc')->assertDontSee('segredo-extras')->assertDontSee('restrito')->assertDontSee('sigiloso');
    expect($res->viewData('dados')['feed']['items'])->toBeEmpty();
    $dados = $this->postJson(ESTUDIO_PROCESSOS.'/carteira')->assertOk()
        ->assertDontSee('segredo-eproc')->assertDontSee('segredo-extras')->assertDontSee('restrito')->assertDontSee('sigiloso')->json();
    expect($dados['cases'])->toHaveCount(1)
        ->and($dados['latest'][0]['title'])->toBe('Ato inicial');
    $this->getJson(ESTUDIO_PROCESSOS.'/atos?processo='.$outro->id)->assertNotFound();
    $this->getJson(ESTUDIO_PROCESSOS.'/atos?processo='.$this->processo->id.'&ato=m:'.$ato->id)->assertNotFound();
    $this->putJson(ESTUDIO_PROCESSOS.'/'.$this->processo->id.'/marcas', ['ato' => 'm:'.$ato->id, 'lido' => true])->assertNotFound();
    Http::assertNothingSent();
});

it('entrega só as marcas locais dos tribunais da carteira, com miniatura e recorte quando disponíveis', function () {
    Processo::create(['user_id' => $this->admin->id, 'numero_cnj' => '22345678920268160001', 'tribunal' => '8.16']);
    Processo::create(['user_id' => $this->admin->id, 'numero_cnj' => '32345678920268260001', 'tribunal' => '8.26']);
    Processo::create(['user_id' => $this->admin->id, 'numero_cnj' => '42345678920268990001', 'tribunal' => '8.99']);
    Processo::create(['user_id' => User::factory()->create()->id, 'numero_cnj' => '52345678920268190001', 'tribunal' => '8.19']);

    $logos = $this->postJson(ESTUDIO_PROCESSOS.'/carteira')->assertOk()->json('courtLogos');

    expect($logos)->toHaveCount(2)
        ->and($logos['TJSP']['logo'])->toBe('/images/orgaos/tjsp.png')
        ->and($logos['TJPR'])->toBe(['logo' => '/images/orgaos/mini/tjpr.webp', 'fundo' => '#193a60', 'simbolo_largura' => 20]);
    Http::assertNothingSent();
});

it('diz o lado da pessoa vinculada só quando os polos gravados o informam', function (array $dados, ?string $lado) {
    $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => '52998224725', 'nome' => 'Ana de Souza']);
    $this->processo->forceFill($dados + ['pessoa_id' => $pessoa, 'grau' => 1])->save();

    $caso = $this->postJson(ESTUDIO_PROCESSOS.'/carteira')->assertOk()->json('cases.0');
    expect($caso)->toHaveKey('side')->and($caso['side'])->toBe($lado);
})->with([
    'autora' => [['polos' => ['autor' => 'ANA DE SOUZA', 'reu' => 'Banco Azul']], 'autora'],
    'ré' => [['polos' => ['exeqte' => 'Banco Azul', 'exectdo' => 'ANA DE SOUZA Advogado: Outro Nome']], 'cobrada'],
    'dos dois lados' => [['polos' => ['autor' => 'Ana de Souza', 'reu' => 'Ana de Souza']], null],
    'fora dos polos' => [['polos' => ['autor' => 'Banco Azul', 'reu' => 'Outra Parte']], null],
    'recurso' => [['polos' => ['polo_ativo' => 'Ana de Souza', 'polo_passivo' => 'Banco Azul'], 'grau' => 2], null],
]);

it('inclui os demais nomes dos dois polos na carteira sem expor procuradores nem alterar os dados originais', function () {
    $this->processo->update([
        'polos' => [
            'polo_ativo' => [
                ['nome' => 'ANA DE SOUZA', 'representantes' => [['nome' => 'Advogada reservada']]],
                ['nome' => 'LUÍS FERREIRA (REQUERENTE)'],
                ['nome' => 'Ana de Souza'],
            ],
            'reqdo' => 'VALE SUL LTDA Advogado: Nome reservado | Banco Azul S.A.',
            'perito' => 'Terceiro reservado',
        ],
        'grau' => 2, 'assunto' => 'DIREITO CIVIL (14) - Locação de imóvel (1234)',
        'classe' => '[CÍVEL] EXECUÇÃO FISCAL (1116)',
        'vara' => '2ª Vara Cível da Comarca de Campinas', 'foro' => 'Comarca de Campinas',
    ]);

    $res = $this->postJson(ESTUDIO_PROCESSOS.'/carteira')->assertOk()
        ->assertDontSee('Advogada reservada')->assertDontSee('Nome reservado')->assertDontSee('Terceiro reservado');
    $caso = $res->json('cases.0');
    expect($caso['hub'])->toBe('Ana de Souza')
        ->and($caso['parties']['ativo'])->toBe(['Ana de Souza', 'Luís Ferreira'])
        ->and($caso['parties']['passivo'])->toBe(['Vale Sul LTDA', 'Banco Azul S.A.'])
        ->and($caso['degree'])->toBe(2)
        ->and($caso['shortType'])->toBe('Execução Fiscal')
        ->and($caso['shortUnit'])->toBe('2ª Vara Cível · Campinas')
        ->and($caso['subject'])->toBe('Locação de imóvel')
        ->and($caso['name'])->toBe('ANA DE SOUZA × VALE SUL LTDA')
        ->and($this->processo->fresh()->polos['polo_ativo'][0]['nome'])->toBe('ANA DE SOUZA');
    Http::assertNothingSent();
});

it('mantém o CNJ como referência da carteira quando não há partes identificadas', function () {
    $this->processo->update(['polos' => ['autor' => 'Advogado: Apenas representante', 'testemunha' => 'Outra pessoa']]);

    $res = $this->postJson(ESTUDIO_PROCESSOS.'/carteira')->assertOk()
        ->assertDontSee('Apenas representante')->assertDontSee('Outra pessoa');
    $caso = $res->json('cases.0');
    expect($caso['hub'])->toBe($caso['cnj'])
        ->and($caso['parties'])->toBe(['ativo' => [], 'passivo' => []]);
    Http::assertNothingSent();
});

it('une DJEN e tribunal, deduplica a publicação por CNJ e mantém as duas OABs', function () {
    $p = $this->processo;
    $p->update(['tribunal' => '8.26', 'monitorado' => true]);
    $texto = "Intime-se <b>a parte</b>.\n".str_repeat('Documento extenso. ', 80).'Trecho final do DJEN';
    foreach (['SP', 'MG'] as $uf) {
        $oab = OabMonitorada::create(['user_id' => $this->admin->id, 'uf' => $uf, 'numero' => '12345']);
        $oab->vincular($p->id, 'djen');
        DjenComunicacao::create(['oab_monitorada_id' => $oab->id, 'processo_id' => $p->id,
            'djen_id' => 1234, 'tipo' => 'Intimação', 'data_disponibilizacao' => today(), 'texto' => $texto]);
    }

    $ato = $p->movimentacoes()->create(['data' => today()->subDay(), 'texto' => 'Juntada', 'teor' => 'Inteiro teor do ato', 'hash' => 'c', 'detectada_em' => now()]);
    $outra = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'uf' => 'RJ', 'numero' => '45678']);
    DjenComunicacao::create(['oab_monitorada_id' => $outra->id, 'processo_id' => $p->id, 'djen_id' => 999,
        'data_disponibilizacao' => today(), 'texto' => 'Publicação de outra conta']);

    $res = $this->get(ESTUDIO_PROCESSOS)->assertOk()->assertDontSee('Trecho final do DJEN')->assertDontSee('Inteiro teor do ato')->assertDontSee('Publicação de outra conta');
    $dados = $this->postJson(ESTUDIO_PROCESSOS.'/carteira')->assertOk()->json();
    expect($dados['cases'])->toHaveCount(1)
        ->and($dados['cases'][0]['origins'])->toHaveCount(2)
        ->and(array_column($dados['sources'], 'states'))->toBe([['SP'], ['MG']])
        ->and($dados['cases'][0]['unread'])->toBe(2)
        ->and($dados['cases'][0]['court'])->toBe('TJSP')
        ->and($res->viewData('dados')['feed']['items']->pluck('source')->all())->toBe(['DJEN', 'TJSP']);

    $url = ESTUDIO_PROCESSOS.'/atos?processo='.$p->id;
    $this->getJson($url.'&ato=d:1234')->assertOk()->assertJsonPath('summary', strip_tags($texto));
    $this->getJson($url.'&ato=d:999')->assertNotFound();
    $this->getJson($url.'&ato=m:'.$ato->id)->assertOk()->assertJsonPath('body', 'Inteiro teor do ato');

    $marcar = ESTUDIO_PROCESSOS.'/'.$p->id.'/marcas';
    $this->putJson($marcar, ['ato' => 'd:1234', 'favorito' => true])->assertNoContent();
    $this->putJson($marcar, ['ato' => 'd:1234', 'lido' => true])->assertNoContent();
    $this->getJson(ESTUDIO_PROCESSOS.'/atos?filtro=pendentes')->assertJsonCount(1, 'items')->assertJsonPath('items.0.ref', 'm:'.$ato->id);
    $this->getJson(ESTUDIO_PROCESSOS.'/atos?filtro=favoritos')->assertJsonCount(1, 'items')->assertJsonPath('items.0.read', true);
    expect($p->fresh()->visto_em)->toBeNull();
    Http::assertNothingSent();
});

it('preserva as pastas não selecionadas e desfaz uma operação em lote com processo de outra conta', function () {
    $p = $this->processo;
    $userId = $this->admin->id;
    $outro = Processo::create(['user_id' => User::factory()->create()->id, 'numero_cnj' => '22345678920268260001']);
    $a = ProcessoPasta::paraNome($userId, 'Contratos', $userId);
    $b = ProcessoPasta::paraNome($userId, 'São Paulo', $userId);
    $outra = ProcessoPasta::paraNome($outro->user_id, 'Reservada', $outro->user_id);
    $p->pastas()->attach([$a->id, $b->id]);
    $url = ESTUDIO_PROCESSOS.'/pastas';
    $this->postJson($url, ['nome' => 'Inválida', 'cor' => 0, 'processos' => [$p->id, $outro->id]])->assertNotFound();
    $this->assertDatabaseMissing('processo_pastas', ['nome' => 'Inválida']);
    $this->postJson(ESTUDIO_PROCESSOS.'/mover', ['para' => $outra->id, 'processos' => [$p->id]])->assertNotFound();
    $this->postJson($url, ['id' => $outra->id, 'nome' => 'Outra', 'cor' => 0])->assertNotFound();
    $this->deleteJson($url.'/'.$outra->id)->assertNotFound();

    $id = $this->postJson($url, ['nome' => 'Recursos', 'cor' => 2, 'processos' => [$p->id], 'de' => $a->id])->assertOk()->json('id');
    expect($p->fresh()->pastas->modelKeys())->toEqualCanonicalizing([$b->id, $id]);
    $this->postJson($url, ['id' => $id, 'nome' => 'Recursos em curso', 'cor' => 4])->assertOk();
    $this->assertDatabaseHas('processo_pastas', ['id' => $id, 'nome' => 'Recursos em curso', 'cor' => 4]);
    $this->deleteJson($url.'/'.$id)->assertNoContent();
    expect($p->fresh()->pastas->modelKeys())->toBe([$b->id]);
    $this->postJson(ESTUDIO_PROCESSOS.'/mover', ['para' => null, 'processos' => [$p->id]])->assertNoContent();
    expect($p->fresh()->pastas)->toBeEmpty();
});

it('persiste anotações e compromissos sem alterar o início de prazo informado pelo tribunal', function () {
    $p = $this->processo;
    $ato = $p->movimentacoes()->create(['data' => today(), 'texto' => 'Ato do processo', 'hash' => 'teste', 'historica' => true, 'prazo_inicio_em' => today()->addDay()]);
    $url = ESTUDIO_PROCESSOS.'/'.$p->id;
    $ref = 'm:'.$ato->id;
    $texto = '</script><script>window.injetado=true</script>';
    $nota = $this->postJson($url.'/anotacoes', ['texto' => $texto, 'ato' => $ref, 'fixada' => true])->assertOk()->json('id');
    $tarefa = [
        'ato' => $ref, 'titulo' => 'Revisar o ato', 'tipo' => 3, 'responsavel_id' => $this->admin->id,
        'data' => today()->addDays(2)->toDateString(), 'hora' => '14:35', 'observacoes' => 'Conferir documento',
    ];
    $id = $this->postJson($url.'/compromissos', $tarefa)->assertOk()->json('id');
    $this->putJson($url.'/marcas', ['favorito' => true])->assertNoContent();
    $this->putJson($url.'/marcas', ['responsavel_id' => $this->admin->id])->assertNoContent();
    $this->patchJson($url.'/compromissos/'.$id, ['data' => today()->addDays(3)->toDateString(), 'concluido' => true])->assertNoContent();
    $this->get(ESTUDIO_PROCESSOS)->assertOk()->assertDontSee($texto, false)->assertDontSee('Conferir documento');
    $dados = $this->getJson($url.'/detalhes')->assertOk()->assertJsonMissingPath('tasks.1.details')->json();
    $this->getJson($url.'/compromissos/'.$id)->assertOk()->assertJsonPath('details', 'Conferir documento');
    expect($dados['cases'][0]['star'])->toBeTrue()
        ->and($dados['tasks'])->toHaveCount(2)
        ->and($dados['tasks'][1])->toMatchArray(['done' => true, 'ref' => $ref, 'date' => today()->addDays(3)->toDateString(), 'time' => '14:35'])
        ->and($dados['tasks'][0])->toMatchArray(['auto' => true, 'title' => 'Prazo começa a correr', 'date' => today()->addDay()->toDateString()])
        ->and($dados['notes'][0])->toMatchArray(['text' => $texto, 'pinned' => true, 'ref' => $ref])
        ->and($ato->fresh()->prazo_inicio_em->isTomorrow())->toBeTrue();
    $this->postJson($url.'/anotacoes', ['id' => $nota, 'texto' => 'Revisada', 'fixada' => false])->assertOk();
    $this->deleteJson($url.'/anotacoes/'.$nota)->assertNoContent();
    $this->assertDatabaseMissing('processo_estudio_anotacoes', ['id' => $nota]);
    $this->assertDatabaseHas('processo_estudio_compromissos', ['id' => $id, 'concluido' => true]);
});

it('recusa referências de outro processo, responsável externo e datas inválidas', function () {
    $p = $this->processo;
    $outro = Processo::create(['user_id' => User::factory()->create()->id, 'numero_cnj' => '22345678920268260001']);
    $ato = $outro->movimentacoes()->create(['data' => today(), 'texto' => 'Outra conta', 'hash' => 'teste']);
    $url = ESTUDIO_PROCESSOS.'/'.$p->id;
    $nota = ['ato' => 'm:'.$ato->id, 'texto' => 'Nota', 'fixada' => false];
    $this->postJson($url.'/anotacoes', $nota)->assertNotFound();
    $this->postJson(ESTUDIO_PROCESSOS.'/'.$outro->id.'/anotacoes', $nota)->assertNotFound();
    $this->putJson($url.'/marcas', ['responsavel_id' => $outro->user_id])->assertUnprocessable();
    $this->patchJson($url.'/compromissos/1', ['data' => '2026-02-31'])->assertUnprocessable();
    $this->getJson(ESTUDIO_PROCESSOS.'/atos?ato=q:1')->assertUnprocessable();
    $this->postJson($url.'/anotacoes', ['texto' => '   ', 'fixada' => false])->assertUnprocessable();
    $this->postJson(ESTUDIO_PROCESSOS.'/pastas', ['nome' => 'x', 'cor' => 55])->assertUnprocessable();
    $this->assertDatabaseCount('processo_estudio_anotacoes', 0);
    Http::assertNothingSent();
});

it('encaminha a parte para o formulário de cotação sem consultar fontes ou colocar o documento na URL', function () {
    $this->post(ESTUDIO_PROCESSOS.'/busca', ['termo' => '52998224725'])
        ->assertRedirect(route('app.processos.index'))->assertSessionHas('estudio_busca_'.$this->admin->id, '52998224725');
    $this->get('/app/processos')->assertOk()->assertSee('data-estudio-busca="52998224725"', false)->assertSee('Abrir Estúdio');
    $this->get('/app/processos')->assertOk()->assertDontSee('data-estudio-busca="52998224725"', false);
    Http::assertNothingSent();
});

it('identifica as origens em conjunto sem atribuir processo de outro grau à vigilância', function () {
    $cliente = App\Models\Cliente::create([
        'user_id' => $this->admin->id, 'tipo_pessoa' => 'PJ',
        'nome' => 'Cliente', 'razao_social' => 'Cliente do escritório', 'documento' => '11222333000181',
    ]);
    $p = $this->processo;
    $p->update(['cliente_id' => $cliente->id, 'tribunal' => '8.26', 'grau' => 1, 'extras' => ['correspondencia' => 'nome']]);
    $oab = OabMonitorada::create(['user_id' => $this->admin->id, 'uf' => 'SP', 'numero' => '98765', 'estados' => ['SP', 'MS']]);
    $oab->vincular($p->id, 'tribunal');
    foreach ([1, 2] as $grau) {
        $vigilancias[$grau] = App\Models\VigilanciaParte::create([
            'user_id' => $this->admin->id, 'cliente_id' => $cliente->id, 'tribunal' => '8.26',
            'grau' => $grau, 'status' => 'ativa',
        ]);
    }

    $dados = $this->postJson(ESTUDIO_PROCESSOS.'/carteira')->assertOk()->json();
    expect($dados['cases'][0]['origins'])->toBe([$oab->id, -$vigilancias[1]->id, 'Nome'])
        ->and($dados['cases'][0]['linked'])->toBe([-$vigilancias[1]->id])
        ->and($dados['sources'][0]['type'])->toBe('OAB')
        ->and($dados['sources'][0]['states'])->toBe(['SP', 'MS'])
        ->and($dados['sources'][0]['coverage'])->toBe('DJEN · SP, MS')
        ->and($dados['sources'][1]['type'])->toBe('CNPJ')
        ->and($dados['sources'][1]['docSuffix'])->toBe('0001-81')
        ->and($dados['sources'][1]['coverage'])->toBe('TJSP · 1º grau')
        ->and($dados['cases'][0]['client'])->toBe('Cliente do escritório');
});

it('pagina a caixa e mostra a pendência na visão geral mesmo quando a primeira página foi lida', function () {
    $p = $this->processo;
    $p->update(['monitorado' => true, 'visto_em' => now()->subHour()]);
    $linhas = [];
    foreach (range(0, 100) as $i) {
        $linhas[] = ['processo_id' => $p->id, 'data' => today()->subDays($i), 'hash' => 'ato-'.$i,
            'texto' => 'Ato '.$i, 'detectada_em' => $i === 100 ? now() : now()->subDay()];
    }
    DB::table('processo_movimentacoes')->insert($linhas);
    $dados = $this->get(ESTUDIO_PROCESSOS)->assertOk()->viewData('dados');
    expect($dados['feed']['items'])->toHaveCount(1)
        ->and($dados['feed']['items']->first()['title'])->toBe('Ato 100')
        ->and($dados['feed']['unread'])->toBe(1);
    $this->getJson(ESTUDIO_PROCESSOS.'/atos?contexto=1')->assertOk()->assertJsonCount(100, 'items')
        ->assertJsonPath('more', true)->assertJsonPath('cases.0.unread', 1)->assertJsonCount(0, 'latest');
    $this->postJson(ESTUDIO_PROCESSOS.'/atos', ['q' => 'Ato 0', 'contexto' => true])->assertOk()
        ->assertJsonCount(1, 'items')->assertJsonPath('items.0.read', true)->assertJsonPath('cases.0.unread', 1);
    $this->getJson(ESTUDIO_PROCESSOS.'/atos?pagina=2')->assertOk()->assertJsonCount(1, 'items')
        ->assertJsonPath('pages', 2)->assertJsonPath('items.0.title', 'Ato 100')->assertJsonPath('more', false);
    $this->getJson(ESTUDIO_PROCESSOS.'/atos?pagina=0')->assertUnprocessable();
});

it('salva anotações no Estúdio e só oferece a entrada no contexto elegível', function () {
    $this->get(ESTUDIO_PROCESSOS)->assertOk();
    expect(collect(App\Support\PaletteRegistry::build($this->admin))->pluck('href'))->toContain(ESTUDIO_PROCESSOS);
    $this->postJson(ESTUDIO_PROCESSOS.'/'.$this->processo->id.'/anotacoes', [
        'texto' => 'Preservar', 'fixada' => true,
    ])->assertOk();

    $this->assertDatabaseHas('processo_estudio_anotacoes', [
        'processo_id' => $this->processo->id, 'texto' => 'Preservar', 'fixada' => true,
    ]);
    $usuario = User::factory()->create();
    $this->actingAs($usuario)->get('/app/processos')->assertOk()->assertDontSee('Abrir Estúdio');
    expect(collect(App\Support\PaletteRegistry::build($usuario))->pluck('href'))->not->toContain(ESTUDIO_PROCESSOS);
});

it('grava a origem verificada pelo documento separada da vigilância por associação', function () {
    $this->artisan('tjsp:estrutura-vigilancia', ['--aplicar' => true])->assertSuccessful();
    $cliente = App\Models\Cliente::create([
        'user_id' => $this->admin->id, 'tipo_pessoa' => 'PF', 'nome' => 'Cliente', 'documento' => '52998224725',
    ]);
    $v = App\Models\VigilanciaParte::create([
        'user_id' => $this->admin->id, 'cliente_id' => $cliente->id, 'tribunal' => '8.26',
        'grau' => 1, 'status' => 'ativa',
    ]);
    $execucao = DB::table('vigilancia_execucoes')->insertGetId([
        'user_id' => $this->admin->id, 'vigilancia_id' => $v->id, 'documento' => $cliente->documento,
        'iniciada_em' => now(), 'acervos' => '[]',
    ]);
    $doc = DB::table('processo_documentos')->insertGetId([
        'user_id' => $this->admin->id, 'processo_id' => $this->processo->id, 'documento' => $cliente->documento,
        'evidencias' => '[]', 'primeira_deteccao_em' => now(), 'ultima_deteccao_em' => now(),
    ]);
    DB::table('vigilancia_descobertas')->insert([
        'execucao_id' => $execucao, 'processo_documento_id' => $doc, 'grau' => 1,
        'acervo' => 'tjsp', 'linha_de_base' => false, 'evento' => 'novo', 'evidencia' => '[]', 'detectada_em' => now(),
    ]);
    $dados = $this->postJson(ESTUDIO_PROCESSOS.'/carteira')->assertOk()->json();
    expect($dados['cases'][0]['origins'])->toBe([-$v->id])
        ->and($dados['cases'][0]['linked'])->toBe([])
        ->and($dados['sources'][0]['type'])->toBe('CPF')
        ->and($dados['sources'][0]['docSuffix'])->toBe('247-25');
    $this->getJson(ESTUDIO_PROCESSOS.'/fontes?tipo=people')->assertOk()->assertJsonPath('counts.active', 1)
        ->assertJsonPath('groups.people', 1)->assertJsonPath('sources.0.key', -$v->id)->assertJsonPath('sources.0.total', 1)
        ->assertJsonPath('sources.0.docSuffix', '247-25')->assertDontSee($cliente->documento);
    $this->getJson(ESTUDIO_PROCESSOS.'/filtros')->assertOk()->assertDontSee($cliente->documento);
    $this->postJson(ESTUDIO_PROCESSOS.'/carteira', ['tipoBusca' => 'CPF ou CNPJ', 'q' => $cliente->documento])
        ->assertOk()->assertJsonPath('total', 1)->assertDontSee($cliente->documento);
});

it('não carrega a carteira, notas ou conteúdo dos compromissos na visão geral', function () {
    $agora = now('America/Sao_Paulo')->setTime(10, 0);
    $this->travelTo($agora);
    foreach (range(1, 48) as $i) {
        $p = Processo::create(['user_id' => $this->admin->id, 'numero_cnj' => sprintf('%07d8920268260001', $i),
            'polos' => ['autor' => "Parte $i", 'reu' => 'Outra'], 'monitorado' => true]);
        $p->movimentacoes()->create(['data' => today(), 'texto' => "Despacho $i\nResumo reservado", 'teor' => 'Corpo reservado',
            'hash' => "hash-$i", 'detectada_em' => now()]);
        DB::table('processo_estudio_anotacoes')->insert(['processo_id' => $p->id, 'texto' => "Nota privada $i"]);
        DB::table('processo_estudio_compromissos')->insert([
            'processo_id' => $p->id, 'titulo' => "Audiência $i", 'tipo' => 'audiencia', 'data' => $agora->toDateString(),
            'hora' => '10:30', 'observacoes' => 'Observações privadas',
        ]);
    }
    DB::flushQueryLog();
    DB::enableQueryLog();
    $inicio = $this->get(ESTUDIO_PROCESSOS)->assertOk()
        ->assertDontSee('Nota privada')->assertDontSee('privadas')->assertDontSee('Corpo reservado')->assertDontSee('Resumo reservado');
    $sql = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    $d = $inicio->viewData('dados');
    expect($d['total'])->toBe(49)
        ->and($d['feed']['items'])->toHaveCount(5)
        ->and($d['feed']['unread'])->toBe(48)
        ->and($d['agenda']['total'])->toBe(48)
        ->and($d['agenda']['tasks'])->toHaveCount(8)
        ->and(count($d['cases']))->toBeLessThanOrEqual(14)
        ->and($sql->implode(' '))->not->toContain('processo_estudio_anotacoes', 'processo_pasta_itens')
        ->and($sql->count())->toBeLessThan(45)
        ->and(strlen($inicio->getContent()))->toBeLessThan(35000);

    $this->getJson(ESTUDIO_PROCESSOS.'/resumo')->assertOk()->assertJsonPath('total', 49);
    $dia = $this->getJson(ESTUDIO_PROCESSOS.'/agenda?modo=month&pagina=3&tamanho=5')->assertOk()->json();
    expect($dia['dayTasks'])->toHaveCount(5)
        ->and($dia['days'][$agora->toDateString()])->toMatchArray(['total' => 48, 'open' => 48])
        ->and($dia['pages'])->toBe(10);
    $this->getJson(ESTUDIO_PROCESSOS.'/agenda?modo=list&tipo=1&pagina=2&tamanho=25')
        ->assertOk()->assertJsonCount(23, 'tasks')->assertJsonPath('total', 48);
    $this->getJson(ESTUDIO_PROCESSOS.'/agenda?modo=week&situacao=done')->assertOk()->assertJsonCount(0, 'tasks');
    $this->getJson(ESTUDIO_PROCESSOS.'/agenda?modo=week&responsavel='.$this->admin->id)
        ->assertOk()->assertJsonCount(48, 'weekTasks');
    Http::assertNothingSent();
});

it('oferece os mesmos tipos de origem da busca completa sem misturar os cadastros de outros titulares', function () {
    $id = $this->admin->id;
    $cliente = App\Models\Cliente::create([
        'user_id' => $id, 'tipo_pessoa' => 'PF', 'nome' => 'Cliente local', 'documento' => '52998224725',
    ]);
    $participante = App\Models\Participante::create([
        'user_id' => $id, 'cliente_id' => $cliente->id, 'documento' => '11222333000181',
        'razao_social' => 'Parte local', 'tipo_documento' => 'PJ',
    ]);
    $outro = App\Models\Cliente::create([
        'user_id' => User::factory()->create()->id, 'tipo_pessoa' => 'PF', 'nome' => 'Cliente externo', 'documento' => '11144477735',
    ]);
    // O participante tem precedência sobre o cliente. Um vínculo de outra conta fica sem parte.
    $this->processo->update(['cliente_id' => $cliente->id, 'participante_id' => $participante->id]);
    Processo::create(['user_id' => $id, 'numero_cnj' => '00000018920268260001', 'cliente_id' => $outro->id]);
    Processo::create(['user_id' => $id, 'numero_cnj' => '00000028920268260001', 'extras' => ['correspondencia' => 'nome']]);
    $completos = $this->getJson(ESTUDIO_PROCESSOS.'/filtros')->assertOk()->assertDontSee('Cliente externo')->json('types');
    $rapidos = $this->postJson(ESTUDIO_PROCESSOS.'/carteira', ['tamanho' => 1])->assertOk()
        ->assertJsonCount(1, 'cases')->assertDontSee($outro->documento)->json('types');
    expect($rapidos)->toBe($completos)->toEqualCanonicalizing(['CNPJ', 'CNJ', 'Nome']);

    Processo::create(['user_id' => $id, 'numero_cnj' => '00000038920268260001', 'cliente_id' => $cliente->id]);
    expect($this->postJson(ESTUDIO_PROCESSOS.'/carteira', ['tamanho' => 1])->assertOk()->json('types'))
        ->toEqualCanonicalizing(['CNPJ', 'CNJ', 'Nome', 'CPF']);
    Http::assertNothingSent();
});

it('pagina as fontes no banco e só conta vínculos visíveis da conta na página pedida', function () {
    $id = $this->admin->id;
    foreach (range(1, 26) as $i) {
        $oab = OabMonitorada::create([
            'user_id' => $id, 'uf' => 'MS', 'numero' => (string) (10000 + $i),
            'status' => $i === 1 ? 'pausada' : 'ativa',
        ]);
        $cliente = App\Models\Cliente::create([
            'user_id' => $id, 'tipo_pessoa' => 'PJ', 'documento' => sprintf('40%012d', $i),
            'nome' => 'Cliente '.$i, 'razao_social' => 'Empresa '.$i,
        ]);
        $vigilancia = App\Models\VigilanciaParte::create([
            'user_id' => $id, 'cliente_id' => $cliente->id, 'tribunal' => '8.26', 'grau' => 1,
            'status' => match ($i) {
                1 => 'cancelada', 2 => 'pausada', default => 'ativa',
            },
        ]);
    }
    $outra = User::factory()->create();
    OabMonitorada::create(['user_id' => $outra->id, 'uf' => 'SP', 'numero' => '99999']);
    $this->processo->update(['cliente_id' => $cliente->id, 'grau' => 1, 'tribunal' => '8.26']);
    $oab->vincular($this->processo->id, 'djen');
    foreach ([['arquivado_em' => now()], ['excluido_em' => now()], ['user_id' => $outra->id]] as $i => $estado) {
        $p = Processo::create($estado + [
            'user_id' => $id, 'numero_cnj' => sprintf('%07d8920268260001', $i + 1),
            'cliente_id' => $cliente->id, 'grau' => 1, 'tribunal' => '8.26',
        ]);
        $oab->vincular($p->id, 'djen');
    }
    DB::enableQueryLog();
    $this->getJson(ESTUDIO_PROCESSOS.'/fontes?pagina=2')->assertOk()
        ->assertJsonPath('groups.oab', 26)->assertJsonPath('groups.people', 26)
        ->assertJsonPath('counts.active', 25)->assertJsonPath('counts.paused', 1)->assertJsonPath('pages', 2)
        ->assertJsonCount(1, 'sources')->assertJsonPath('sources.0.key', $oab->id)->assertJsonPath('sources.0.total', 1);
    $sql = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($sql->filter(fn ($q) => str_contains($q, 'from "oab_processos"')))->toHaveCount(1)
        ->and($sql->implode(' '))->toContain('limit 25 offset 25')
        ->not->toContain('vigilancia_descobertas', 'as correspondencia');
    $this->getJson(ESTUDIO_PROCESSOS.'/fontes?tipo=people&pagina=2')->assertOk()
        ->assertJsonPath('counts.active', 24)->assertJsonPath('counts.paused', 1)->assertJsonPath('counts.ended', 1)
        ->assertJsonCount(1, 'sources')->assertJsonPath('sources.0.key', -$vigilancia->id)
        ->assertJsonPath('sources.0.total', 1)->assertDontSee($cliente->documento);
    $this->getJson(ESTUDIO_PROCESSOS.'/fontes?tipo=people&pagina=3')->assertOk()
        ->assertJsonCount(0, 'sources')->assertJsonPath('total', 26);
});

it('ordena, pesquisa, seleciona e move processos fora da página corrente com totais globais', function () {
    $id = $this->admin->id;
    $pasta = ProcessoPasta::create(['user_id' => $id, 'nome' => 'Contratos antigos']);
    $outra = ProcessoPasta::create(['user_id' => $id, 'nome' => 'Revisão']);
    $p = $this->processo;
    $p->update(['ultima_vez_visto_em' => now()->subYear(), 'classe' => 'Inventário', 'tribunal' => '8.26']);
    $p->pastas()->attach($pasta);
    $this->putJson(ESTUDIO_PROCESSOS.'/'.$p->id.'/marcas', ['favorito' => true])->assertNoContent();
    $oab = OabMonitorada::create(['user_id' => $id, 'uf' => 'SP', 'numero' => '12345', 'status' => 'ativa']);
    $oab->vincular($p->id, 'djen');
    $p->movimentacoes()->create(['data' => today()->subYear(), 'texto' => 'Juntada antiga', 'hash' => 'a', 'historica' => true]);
    $p->movimentacoes()->create(['data' => today()->addDay(), 'texto' => 'Oculto pela cobertura',
        'tier' => 'RELEVANTE', 'hash' => 'bloqueado', 'detectada_em' => now()]);
    foreach (range(1, 32) as $i) {
        $outro = Processo::create(['user_id' => $id, 'numero_cnj' => sprintf('%07d8920268260001', $i),
            'ultima_vez_visto_em' => now()->subDays($i), 'monitorado' => true, 'polos' => ['autor' => 'Pessoa da carteira', 'reu' => "Réu $i"]]);
        $outro->movimentacoes()->create(['data' => today(), 'texto' => "Despacho $i", 'hash' => "m-$i", 'detectada_em' => now()]);
    }
    $url = ESTUDIO_PROCESSOS.'/carteira';
    $primeira = $this->postJson($url, ['tamanho' => 10])->assertOk()->assertJsonCount(10, 'cases')
        ->assertJsonPath('total', 33)->assertJsonPath('portfolio.total', 33)->assertJsonPath('portfolio.tracked', 32)
        ->assertJsonPath('portfolio.loose', 32)->assertJsonPath('folders.0.total', 1)->json();
    $ultima = $this->postJson($url, ['tamanho' => 10, 'pagina' => 4, 'meta' => false])->assertOk()
        ->assertJsonCount(3, 'cases')->assertJsonPath('cases.2.key', $p->id)->assertJsonMissingPath('folders')->json();
    expect(collect($primeira['cases'])->pluck('key'))->not->toContain($p->id);
    $this->postJson($url, ['pasta' => '0', 'meta' => false])->assertOk()->assertJsonPath('total', 32);
    $this->postJson($url, ['pasta' => $pasta->id])->assertOk()->assertJsonPath('latest.0.title', 'Juntada antiga')
        ->assertDontSee('Oculto pela cobertura');
    foreach ([
        ['q' => 'inventario'], ['q' => 'Contratos antigos'], ['pasta' => $pasta->id], ['favoritos' => true],
        ['origin' => (string) $oab->id], ['origem' => 'OAB'], ['tipoBusca' => 'OAB', 'q' => 'SP12345'],
        ['tipoBusca' => 'CNJ', 'q' => $p->numero_cnj], ['tipoBusca' => 'Parte', 'q' => 'cliente de teste'],
    ] as $busca) {
        $this->postJson($url, $busca + ['meta' => false])->assertOk()->assertJsonPath('total', 1)->assertJsonPath('cases.0.key', $p->id);
    }
    expect($this->getJson(ESTUDIO_PROCESSOS.'/filtros')->assertOk()->json('origin'))->toContain((string) $oab->id);
    $this->getJson(ESTUDIO_PROCESSOS.'/fontes')->assertOk()->assertJsonPath('sources.0.total', 1);
    $this->postJson(ESTUDIO_PROCESSOS.'/mover', ['processos' => [$primeira['cases'][0]['key'], $ultima['cases'][2]['key']], 'para' => $outra->id])
        ->assertNoContent();
    $this->postJson($url, ['pasta' => $outra->id, 'ordem' => 'client'])->assertOk()->assertJsonPath('total', 2)
        ->assertJsonPath('portfolio.loose', 31)->assertJsonPath('folders.0.total', 0)->assertJsonPath('folders.1.total', 2);
    $this->postJson($url, ['fora' => $outra->id, 'seletor' => true])->assertOk()->assertJsonPath('total', 31);

    Http::assertNothingSent();
});

it('encontra atos e anotações além da primeira página e protege os detalhes de outra conta', function () {
    $this->travelTo(today()->setTime(12, 0));
    $p = $this->processo;
    $p->update(['monitorado' => true, 'extras' => ['audiencias' => [
        ['data' => today()->addDay()->format('d/m/Y'), 'audiencia' => 'Conciliação', 'situacao' => 'Marcada'],
        ['data' => today()->addDay()->format('d/m/Y'), 'audiencia' => 'Descartada', 'situacao' => 'Cancelada'],
    ]]]);
    $outro = Processo::create(['user_id' => User::factory()->create()->id, 'numero_cnj' => '22345678920268260001',
        'polos' => ['autor' => 'Nome de outra conta'], 'monitorado' => true]);
    $outro->movimentacoes()->create(['data' => today(), 'texto' => 'Despacho externo', 'hash' => 'fora', 'detectada_em' => now()]);
    foreach (range(0, 102) as $i) {
        $linhas[] = ['processo_id' => $p->id, 'data' => today()->subDays($i),
            'texto' => $i === 102 ? '<b>Revisão</b> integral' : 'Aviso', 'hash' => "a-$i", 'detectada_em' => now()];
    }
    DB::table('processo_movimentacoes')->insert($linhas);
    $ref = 'm:'.$p->movimentacoes()->where('hash', 'a-102')->value('id');
    foreach (range(1, 22) as $i) {
        DB::table('processo_estudio_anotacoes')->insert(['processo_id' => $p->id, 'ato' => $i === 1 ? $ref : null,
            'texto' => "Anotação $i", 'created_at' => now(), 'updated_at' => now()]);
    }
    $url = ESTUDIO_PROCESSOS.'/atos';
    $this->postJson($url, ['q' => 'revisao integral', 'contexto' => true])->assertOk()
        ->assertJsonPath('items.0.ref', $ref)->assertJsonCount(1, 'cases')->assertJsonPath('total', 1);
    $this->postJson($url, ['q' => 'externo'])->assertOk()->assertJsonCount(0, 'items');
    $this->postJson($url, ['channel' => 'Tribunais', 'range' => 'Últimos 7 dias'])->assertOk()
        ->assertJsonPath('total', 7);
    $this->postJson($url, ['processo' => $p->id, 'antigos' => true])->assertOk()->assertJsonPath('items.0.ref', $ref);
    foreach ([['filtro' => 'notas'], ['q' => 'anotacao 1']] as $filtro) {
        $this->postJson($url, $filtro + ['processo' => $p->id, 'contexto' => true])->assertOk()
            ->assertJsonPath('items.0.ref', $ref)->assertJsonPath('notes.0.text', 'Anotação 1');
    }
    $base = ESTUDIO_PROCESSOS.'/'.$p->id;
    $recente = 'm:'.$p->movimentacoes()->where('hash', 'a-101')->value('id');
    $this->getJson($base.'/detalhes?ato='.$recente)->assertOk()->assertJsonPath('event.ref', $recente)
        ->assertJsonPath('previous.ref', $ref)->assertJsonCount(0, 'notes');
    $this->getJson($base.'/detalhes?ato='.$ref)->assertOk()->assertJsonPath('previous', null)
        ->assertJsonPath('notes.0.text', 'Anotação 1');
    $this->getJson($base.'/detalhes?notas=2')->assertOk()->assertJsonPath('noteTotal', 22)
        ->assertJsonCount(2, 'notes')->assertJsonPath('tasks.0.id', 'audiencia-'.$p->id.'-0')
        ->assertJsonPath('tasks.0.title', 'Audiência de Conciliação')->assertJsonPath('taskTotal', 1);
    $this->getJson($base.'/compromissos/audiencia-'.$p->id.'-0')->assertOk()->assertJsonPath('details', 'Marcada');

    $this->getJson(ESTUDIO_PROCESSOS.'/'.$outro->id.'/detalhes')->assertNotFound();
    $this->getJson(ESTUDIO_PROCESSOS.'/'.$outro->id.'/compromissos/1')->assertNotFound();
    $this->getJson($base.'/compromissos/audiencia-'.$outro->id.'-0')->assertNotFound();
    $this->postJson(ESTUDIO_PROCESSOS.'/carteira', ['pagina' => 0])->assertUnprocessable();
    $this->getJson(ESTUDIO_PROCESSOS.'/agenda?tamanho=101')->assertUnprocessable();
    $this->actingAs(User::factory()->create());
    foreach (['/resumo', '/fontes', '/filtros', '/agenda', '/'.$p->id.'/detalhes', '/'.$p->id.'/compromissos/1'] as $caminho) {
        $this->getJson(ESTUDIO_PROCESSOS.$caminho)->assertForbidden();
    }
    foreach (['/atos', '/carteira'] as $caminho) {
        $this->postJson(ESTUDIO_PROCESSOS.$caminho)->assertForbidden();
    }
    Http::assertNothingSent();
});

/** Processo sem cliente nem participante: a parte vem só de `pessoa_id`. */
function processoSoDaPessoa(int $conta, string $numero, string $documento = '52998224725', array $dados = []): Processo
{
    $pessoa = DB::table('pessoas')->where(['user_id' => $conta, 'documento' => $documento])->value('id')
        ?? DB::table('pessoas')->insertGetId(['user_id' => $conta, 'documento' => $documento, 'nome' => 'Marina Costa']);
    $id = DB::table('processos')->insertGetId($dados + [
        'user_id' => $conta, 'pessoa_id' => $pessoa, 'numero_cnj' => $numero,
        'polos' => json_encode(['autor' => 'Marina Costa', 'reu' => 'Outra parte']),
    ]);

    return Processo::findOrFail($id);
}

it('carteira mostra a parte de um processo ligado só pela pessoa', function () {
    $processo = processoSoDaPessoa($this->admin->id, '00000018920268260001');

    expect($processo->nomeDaParte())->toBe('Marina Costa')
        ->and(app(CarteiraEstudio::class)->identificar($processo)['hub'])->toBe('Marina Costa');
    $carteira = app(CarteiraEstudio::class)->pagina($this->admin->id, [$processo->id]);
    expect($carteira['cases'][0]['client'])->toBe('Marina Costa')
        ->and($carteira['cases'][0]['origins'])->toBe(['CPF']);
});

it('pastas e filtros incluem o processo ligado só pela pessoa', function () {
    $conta = $this->admin->id;
    $processo = processoSoDaPessoa($conta, '00000018920268260001');
    $pasta = ProcessoPasta::create(['user_id' => $conta, 'nome' => 'Pasta']);
    $pasta->processos()->attach($processo);

    $listas = app(ListasEstudio::class);
    expect($listas->pastas($conta)->sole()->total)->toBe(1)
        ->and($listas->opcoes($conta)['types'])->toContain('CPF')
        ->and($listas->opcoes($conta)['client'])->toContain('Marina Costa');
    $this->postJson(ESTUDIO_PROCESSOS.'/carteira', ['pasta' => $pasta->id])->assertOk()
        ->assertJsonPath('total', 1)->assertJsonPath('types', ['CPF', 'CNJ']);
});

it('carteira por pessoa conta o processo ligado só pela pessoa no cadastro da ficha', function () {
    $conta = $this->admin->id;
    $cliente = App\Models\Cliente::create(['user_id' => $conta, 'tipo_pessoa' => 'PF', 'nome' => 'Marina Costa', 'documento' => '52998224725']);
    $processo = processoSoDaPessoa($conta, '00000018920268260001');
    // Outra conta com o mesmo documento não entra.
    processoSoDaPessoa(User::factory()->create()->id, '00000028920268260001');
    // Ficha sem cadastro antigo não tem chave de filtro nesta etapa: segue em Sem Pessoa.
    processoSoDaPessoa($conta, '00000038920268260001', '11144477735');

    $dados = $this->postJson(ESTUDIO_PROCESSOS.'/carteira')->assertOk()->json();
    expect($dados['people'])->toHaveCount(1)
        ->and($dados['people'][0]['key'])->toBe('cliente:'.$cliente->id)
        ->and($dados['people'][0]['total'])->toBe(1)
        ->and($dados['portfolio']['unlinked'])->toBe(2);
    $this->postJson(ESTUDIO_PROCESSOS.'/carteira', ['pessoa' => 'cliente:'.$cliente->id, 'meta' => false])->assertOk()
        ->assertJsonPath('total', 1)->assertJsonPath('cases.0.key', $processo->id);
});

it('com cliente e participante de documentos diferentes vale a pessoa do participante', function () {
    $conta = $this->admin->id;
    $cliente = App\Models\Cliente::create(['user_id' => $conta, 'tipo_pessoa' => 'PF', 'nome' => 'Marina Costa', 'documento' => '52998224725']);
    $parte = App\Models\Participante::create(['user_id' => $conta, 'cliente_id' => $cliente->id,
        'documento' => '11222333000181', 'razao_social' => 'Vale Sul LTDA', 'tipo_documento' => 'PJ']);
    $processo = Processo::create([
        'user_id' => $conta, 'cliente_id' => $cliente->id, 'participante_id' => $parte->id,
        'numero_cnj' => '00000018920268260001', 'polos' => ['autor' => 'Vale Sul LTDA', 'reu' => 'Outra parte'],
    ]);
    $carteira = app(CarteiraEstudio::class);

    expect($processo->fresh()->pessoa->documento)->toBe('11222333000181')
        ->and($carteira->formatar($carteira->consulta($conta)->findOrFail($processo->id), $carteira->origens($conta))['doc'])->toBe('11222333000181')
        ->and($carteira->pagina($conta, [$processo->id])['cases'][0]['origins'])->toBe(['CNPJ']);
});

it('oferece a chave só onde ela resolve e mostra os ligados sem abrir processo de outra conta', function () {
    $url = ESTUDIO_PROCESSOS.'/'.$this->processo->id.'/detalhes';
    $meu = Processo::create(['user_id' => $this->admin->id, 'numero_cnj' => '62345678920268260001', 'monitorado' => true]);
    $alheio = Processo::create(['user_id' => User::factory()->create()->id, 'numero_cnj' => '72345678920268260001', 'monitorado' => true]);
    foreach ([$meu, $alheio] as $ligado) {
        $this->processo->vinculos()->create(['numero_cnj' => $ligado->numero_cnj, 'tipo' => 'apenso', 'processo_ligado_id' => $ligado->id]);
    }
    $res = $this->getJson($url)->assertOk()->assertJsonPath('chave', ['aceita' => false, 'tem' => true])
        ->assertJsonCount(2, 'ligados')->assertDontSee('segredo-eproc');
    $ids = array_column($res->json('ligados'), 'id');
    expect($ids)->toContain($meu->id, null)->not->toContain($alheio->id);

    $this->processo->forceFill(['fonte_chave' => 'tjsp_eproc_processos', 'extras' => ['janela_movimentacoes' => 10, 'eventos_janela' => ['total' => 40, 'visiveis' => 10]]])->save();
    $this->getJson($url)->assertJsonPath('chave.aceita', true);
    Http::assertNothingSent();
});
