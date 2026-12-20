<?php

use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\ProcessoPasta;
use App\Models\User;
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
    $dados = $res->viewData('dados');
    expect($dados['cases'])->toHaveCount(1)
        ->and($dados['latest']->first()['title'])->toBe('Ato inicial')
        ->and($dados['feed']['items'])->toBeEmpty();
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

    $logos = $this->get(ESTUDIO_PROCESSOS)->assertOk()->viewData('dados')['courtLogos'];

    expect($logos)->toHaveCount(2)
        ->and($logos['TJSP']['logo'])->toBe('/images/orgaos/tjsp.png')
        ->and($logos['TJPR'])->toBe(['logo' => '/images/orgaos/mini/tjpr.webp', 'fundo' => '#193a60', 'simbolo_largura' => 20]);
    Http::assertNothingSent();
});

it('inclui os demais nomes dos dois polos no quadro sem expor procuradores nem alterar os dados originais', function () {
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

    $res = $this->get(ESTUDIO_PROCESSOS)->assertOk()
        ->assertDontSee('Advogada reservada')->assertDontSee('Nome reservado')->assertDontSee('Terceiro reservado');
    $caso = $res->viewData('dados')['cases']->first();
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

it('mantém o CNJ como chave do quadro quando não há partes identificadas', function () {
    $this->processo->update(['polos' => ['autor' => 'Advogado: Apenas representante', 'testemunha' => 'Outra pessoa']]);

    $res = $this->get(ESTUDIO_PROCESSOS)->assertOk()
        ->assertDontSee('Apenas representante')->assertDontSee('Outra pessoa');
    $caso = $res->viewData('dados')['cases']->first();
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
    $dados = $res->viewData('dados');
    expect($dados['cases'])->toHaveCount(1)
        ->and($dados['cases'][0]['origins'])->toHaveCount(2)
        ->and(array_column($dados['sources'], 'states'))->toBe([['SP'], ['MG']])
        ->and($dados['cases'][0]['unread'])->toBe(2)
        ->and($dados['cases'][0]['court'])->toBe('TJSP')
        ->and($dados['feed']['items']->pluck('source')->all())->toBe(['DJEN', 'TJSP']);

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
    $dados = $this->get(ESTUDIO_PROCESSOS)->assertOk()->assertDontSee($texto, false)->viewData('dados');
    expect($dados['cases'][0]['star'])->toBeTrue()
        ->and($dados['tasks'])->toHaveCount(2)
        ->and($dados['tasks'][0])->toMatchArray(['done' => true, 'ref' => $ref, 'date' => today()->addDays(3)->toDateString(), 'time' => '14:35'])
        ->and($dados['tasks'][1])->toMatchArray(['auto' => true, 'title' => 'Prazo começa a correr', 'date' => today()->addDay()->toDateString()])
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
        App\Models\VigilanciaParte::create([
            'user_id' => $this->admin->id, 'cliente_id' => $cliente->id, 'tribunal' => '8.26',
            'grau' => $grau, 'status' => 'ativa',
        ]);
    }

    $dados = $this->get(ESTUDIO_PROCESSOS)->assertOk()->viewData('dados');
    expect($dados['cases'][0]['origins'])->toBe([0, 1, 'Nome'])
        ->and($dados['cases'][0]['linked'])->toBe([1])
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
    expect($dados['feed']['more'])->toBeTrue()
        ->and($dados['feed']['items'])->toHaveCount(100)
        ->and($dados['unread']->first()['title'])->toBe('Ato 100')
        ->and($dados['cases'][0]['unread'])->toBe(1);
    $this->getJson(ESTUDIO_PROCESSOS.'/atos?pagina=2')->assertOk()->assertJsonCount(1, 'items')
        ->assertJsonPath('pages', 2)->assertJsonPath('items.0.title', 'Ato 100')->assertJsonPath('more', false);
    $this->getJson(ESTUDIO_PROCESSOS.'/atos?pagina=0')->assertUnprocessable();
});

it('preserva os dados ao reaplicar o delta do Estúdio e só oferece a entrada no contexto elegível', function () {
    $this->get(ESTUDIO_PROCESSOS)->assertOk();
    expect(collect(App\Support\PaletteRegistry::build($this->admin))->pluck('href'))->toContain(ESTUDIO_PROCESSOS);
    $this->postJson(ESTUDIO_PROCESSOS.'/'.$this->processo->id.'/anotacoes', [
        'texto' => 'Preservar', 'fixada' => true,
    ])->assertOk();

    $migration = require database_path('migrations/2026_07_31_000003_create_processos_tables.php');
    $migration->prepararEstudioProcessos();
    $migration->prepararEstudioProcessos();
    $this->assertDatabaseHas('processo_estudio_anotacoes', ['processo_id' => $this->processo->id, 'texto' => 'Preservar']);
    $usuario = User::factory()->create();
    $this->actingAs($usuario)->get('/app/processos')->assertOk()->assertDontSee('Abrir Estúdio');
    expect(collect(App\Support\PaletteRegistry::build($usuario))->pluck('href'))->not->toContain(ESTUDIO_PROCESSOS);
});

it('grava a origem verificada pelo documento separada da vigilância por associação', function () {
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
    $dados = $this->get(ESTUDIO_PROCESSOS)->assertOk()->viewData('dados');
    expect($dados['cases'][0]['origins'])->toBe([0])
        ->and($dados['cases'][0]['linked'])->toBe([])
        ->and($dados['sources'][0]['type'])->toBe('CPF')
        ->and($dados['sources'][0]['docSuffix'])->toBe('247-25');
});
