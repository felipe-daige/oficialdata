<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Processo;
use App\Models\ProcessoColagem;
use App\Models\ProcessoPasta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Pasta como filtro do acervo: faixa de pastas, recorte `?pasta=` e posse por conta.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
 */
beforeEach(function () {
    gratuitoPorVerificacao();
    Bus::fake([VarrerProcessosJob::class]);
    $this->user = User::factory()->create();
});

test('acervo oferece três visões e por pasta abre a pasta mantendo filtros', function () {
    $p = processoDaPastaAcervo($this->user, '10083157920198260019');
    $p->update(['classe' => 'Execução fiscal']);
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Carteira Aurora', null);
    $pasta->processos()->attach($p->id);
    $outra = \App\Models\User::factory()->create();
    ProcessoPasta::paraNome($outra->id, 'Pasta confidencial', null);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=pastas&busca=Execução')
        ->assertOk()->assertSee('Por pasta')->assertSee('Por cliente')->assertSee('Por processo')
        ->assertSee('Carteira Aurora')->assertSee('1 processo')->assertDontSee('Pasta confidencial')
        ->assertSee('pasta='.$pasta->id, false)->assertSee('modo=pastas', false);
    $this->get('/app/processos/acervo?modo=pastas&pasta='.$pasta->id)
        ->assertOk()->assertSee('Sair da pasta')->assertSee($p->numero_formatado)
        ->assertSee('data-pasta-cabecalho', false)->assertDontSee('Gaveta:');
});

test('por pasta inclui processos sem pasta e conserva o recorte ao filtrar e vincular', function () {
    $solto = processoDaPastaAcervo($this->user, '10083157920198260019');
    $guardado = processoDaPastaAcervo($this->user, '50012345620208130024');
    ProcessoPasta::paraNome($this->user->id, 'Guardados', null)->processos()->attach($guardado->id);
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=pastas')
        ->assertOk()->assertSee('Sem pasta')->assertSee('pasta=sem-pasta', false);
    $html = $this->get('/app/processos/acervo?modo=pastas&pasta=sem-pasta')
        ->assertOk()->assertSee($solto->numero_formatado)->assertDontSee($guardado->numero_formatado)
        // Por pasta é o default desta conta (tem pasta): o Filtrar não precisa carregar `modo`.
        ->assertDontSee('<input type="hidden" name="modo"', false)->getContent();
    expect(preg_match('/data-vincular-recorte="([^"]*)"/', $html, $m))->toBe(1);
    $recorte = json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
    expect($recorte['pasta'])->toBe('sem-pasta');
    $cliente = clienteDaPastaAcervo($this->user);
    $this->postJson('/app/processos/vincular-parte', ['recorte' => $recorte, 'cliente_id' => $cliente->id])
        ->assertOk()->assertJson(['vinculados' => 1]);
    expect($solto->fresh()->cliente_id)->toBe($cliente->id)->and($guardado->fresh()->cliente_id)->toBeNull();
});

test('links e rotas antigas continuam funcionando sem expor pasta de outra conta', function () {
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Antes da migração', null);
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&gaveta='.$pasta->id.'&busca=teste')
        ->assertRedirect(route('app.processos.acervo', ['modo' => 'lista', 'busca' => 'teste', 'pasta' => $pasta->id]));
    $this->patchJson('/app/processos/gavetas/'.$pasta->id, ['nome' => 'Nome novo'])
        ->assertOk()->assertJson(['nome' => 'Nome novo']);
    $outra = User::factory()->create();
    $pastaAlheia = ProcessoPasta::paraNome($outra->id, 'Segredo da outra conta', null);
    $this->patchJson('/app/processos/gavetas/'.$pastaAlheia->id, ['nome' => 'Tentativa'])->assertNotFound();
});

test('a paginação por pasta não perde o grupo sem pasta quando há 25 pastas', function () {
    processoDaPastaAcervo($this->user, '10083157920198260019');
    for ($i = 1; $i <= 25; $i++) {
        ProcessoPasta::paraNome($this->user->id, 'Pasta '.str_pad($i, 2, '0', STR_PAD_LEFT), null);
    }
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=pastas')
        ->assertOk()->assertViewHas('paginacao', fn ($p) => $p['total'] === 26 && $p['total_pages'] === 2)
        ->assertViewHas('mostrarSemPasta', false)->assertViewHas('pastasVisiveis', fn ($p) => $p->count() === 25);
    $this->get('/app/processos/acervo?modo=pastas&page=2')
        ->assertOk()->assertViewHas('mostrarSemPasta', true)
        ->assertViewHas('pastasVisiveis', fn ($p) => $p->isEmpty())
        ->assertSee('pasta=sem-pasta', false);
});

function processoDaPastaAcervo(User $user, string $numero): Processo
{
    return Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero),
        'monitorado' => false,
    ]);
}

test('pasta restringe a listagem aos processos dela', function () {
    $dentro = processoDaPastaAcervo($this->user, '10083157920198260019');
    $fora = processoDaPastaAcervo($this->user, '50012345620208130024');
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Carteira out/26', null);
    $pasta->processos()->attach($dentro->id);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&pasta='.$pasta->id)
        ->assertOk()
        ->assertSee($dentro->numero_formatado)
        ->assertDontSee($fora->numero_formatado)
        ->assertSee('data-pasta-nome="Carteira out/26"', false)
        ->assertSee('btn-renomear-pasta', false)
        ->assertSee('btn-excluir-pasta', false);
});

test('pasta de outra conta nao filtra nem vaza o nome', function () {
    $outro = User::factory()->create();
    $alheia = ProcessoPasta::paraNome($outro->id, 'Segredo do vizinho', null);
    $meu = processoDaPastaAcervo($this->user, '10083157920198260019');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&pasta='.$alheia->id)
        ->assertOk()
        ->assertSee($meu->numero_formatado)
        ->assertDontSee('Segredo do vizinho')
        ->assertDontSee('btn-renomear-pasta', false);
});

test('sem pastas a faixa nao aparece', function () {
    processoDaPastaAcervo($this->user, '10083157920198260019');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertDontSee('data-faixa-pastas', false)
        ->assertDontSee('name="pasta"', false);
});

test('a faixa lista cada pasta com nome e contagem', function () {
    $p = processoDaPastaAcervo($this->user, '10083157920198260019');
    $g = ProcessoPasta::paraNome($this->user->id, 'Zeta', null);
    $g->processos()->attach($p->id);
    ProcessoPasta::paraNome($this->user->id, 'Alfa', null);

    $html = $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('data-faixa-pastas', false)
        ->assertSee('name="pasta"', false)
        ->assertSee('pasta='.$g->id.'&amp;modo=lista', false)
        ->getContent();

    expect(strpos($html, 'Alfa'))->toBeLessThan(strpos($html, 'Zeta'));
});

test('a paginacao conserva a pasta', function () {
    $g = ProcessoPasta::paraNome($this->user->id, 'Grande', null);
    for ($i = 0; $i < 26; $i++) {
        $n = '1008315'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).'20198260019';
        $g->processos()->attach(processoDaPastaAcervo($this->user, $n)->id);
    }

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&pasta='.$g->id)
        ->assertOk()
        ->assertSee('pasta='.$g->id.'&amp;modo=lista&amp;page=2', false);
});

/**
 * Vincular o RECORTE de um grupo sem cliente com uma pasta ativa (revisão final de 2026-10-21): o
 * botão serializava os filtros sem `pasta`, e o servidor nem validava a chave. Com a pasta ativa
 * no modo por cliente, a tela mostrava 1 processo e o vínculo levava o grupo inteiro.
 */
function clienteDaPastaAcervo(User $user): \App\Models\Cliente
{
    return \App\Models\Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'nome' => 'ACME LTDA',
        'razao_social' => 'ACME LTDA', 'documento' => '11222333000181']);
}

test('vincular por recorte o grupo sem cliente com pasta ativa só move os processos da pasta', function () {
    $cliente = clienteDaPastaAcervo($this->user);
    $dentro = processoDaPastaAcervo($this->user, '10083157920198260019');
    $fora = processoDaPastaAcervo($this->user, '50012345620208130024');
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Carteira out/26', null);
    $pasta->processos()->attach([$dentro->id => ['created_at' => now()]]);

    // O botão que o grupo expandido renderiza, com a pasta ativa no modo por cliente.
    $html = $this->actingAs($this->user)->get('/app/processos/grupo?grupo=sem-vinculo&pasta='.$pasta->id)
        ->assertOk()->getContent();
    expect(preg_match('/data-vincular-recorte="([^"]*)"/', $html, $m))->toBe(1);
    $recorte = json_decode(html_entity_decode($m[1], ENT_QUOTES), true);

    expect((string) ($recorte['pasta'] ?? ''))->toBe((string) $pasta->id);

    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', ['recorte' => $recorte, 'cliente_id' => $cliente->id])
        ->assertOk()->assertJson(['ok' => true, 'vinculados' => 1]);

    expect($dentro->fresh()->cliente_id)->toBe($cliente->id)
        ->and($fora->fresh()->cliente_id)->toBeNull();
});

test('vincular por recorte o grupo de uma OAB com pasta só move os processos da pasta', function () {
    $cliente = clienteDaPastaAcervo($this->user);
    $oab = \App\Models\OabMonitorada::create(['user_id' => $this->user->id, 'numero' => '9117', 'uf' => 'MS']);
    $dentro = processoDaPastaAcervo($this->user, '10083157920198260019');
    $fora = processoDaPastaAcervo($this->user, '50012345620208130024');
    $oab->vincular($dentro->id, 'djen');
    $oab->vincular($fora->id, 'djen');
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Carteira OAB', null);
    $pasta->processos()->attach([$dentro->id => ['created_at' => now()]]);

    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', [
        'recorte' => ['grupo' => 'oab:'.$oab->id, 'pasta' => (string) $pasta->id],
        'cliente_id' => $cliente->id,
    ])->assertOk()->assertJson(['ok' => true, 'vinculados' => 1]);

    expect($dentro->fresh()->cliente_id)->toBe($cliente->id)
        ->and($fora->fresh()->cliente_id)->toBeNull();
});

// ── Volta à tela do acompanhamento pela pasta (24/10/2026) ──────────────────────────────────────
// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md

function colagemDaPastaAcervo(User $user, ProcessoPasta $pasta, string $quando): ProcessoColagem
{
    return ProcessoColagem::create(['user_id' => $user->id, 'pasta_id' => $pasta->id, 'pasta_nome' => $pasta->nome,
        'itens' => [], 'cobrado' => 0, 'confirmada_em' => $quando]);
}

test('pasta com colagem mostra o link do acompanhamento mais recente', function () {
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Carteira out/26', null);
    $pasta->processos()->attach(processoDaPastaAcervo($this->user, '10083157920198260019')->id);
    colagemDaPastaAcervo($this->user, $pasta, '2026-10-20 10:00:00');
    $nova = colagemDaPastaAcervo($this->user, $pasta, '2026-10-23 10:00:00');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&pasta='.$pasta->id)
        ->assertOk()
        ->assertSee('Ver última busca')
        ->assertSee('href="'.e(route('app.processos.colagens.show', $nova->id)).'"', false);
});

test('pasta sem colagem não mostra o link', function () {
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Carteira out/26', null);
    $pasta->processos()->attach(processoDaPastaAcervo($this->user, '10083157920198260019')->id);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&pasta='.$pasta->id)
        ->assertOk()->assertDontSee('Ver última busca');
});

test('colagem de outra conta com o mesmo pasta_id não aparece', function () {
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Carteira out/26', null);
    $pasta->processos()->attach(processoDaPastaAcervo($this->user, '10083157920198260019')->id);
    colagemDaPastaAcervo(User::factory()->create(), $pasta, '2026-10-23 10:00:00');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&pasta='.$pasta->id)
        ->assertOk()->assertDontSee('Ver última busca');
});

// O drawer "Colar vários" busca entre as pastas da conta e diz se o nome é novo ou já existe.
// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-conferencia.md (detalhe 3)
test('drawer de colar recebe as pastas da conta com a contagem, sem as de outra conta', function () {
    $p = processoDaPastaAcervo($this->user, '10083157920198260019');
    $minha = ProcessoPasta::paraNome($this->user->id, 'Carteira Aurora', null);
    $minha->processos()->attach($p->id);
    $outro = User::factory()->create();
    ProcessoPasta::paraNome($outro->id, 'Pasta alheia', null);
    $colagem = ProcessoColagem::create(['user_id' => $this->user->id, 'pasta_id' => $minha->id, 'pasta_nome' => $minha->nome, 'itens' => [], 'cobrado' => 0, 'confirmada_em' => now()]);

    foreach (['/app/processos', '/app/processos/acervo?modo=lista', '/app/processos/listas/'.$colagem->id] as $url) {
        $html = $this->actingAs($this->user)->get($url)->assertOk()->getContent();
        expect(preg_match('/data-pastas="([^"]*)"/', $html, $m))->toBe(1, $url);
        $pastas = json_decode(html_entity_decode($m[1]), true);
        expect($pastas)->toBe([['id' => $minha->id, 'nome' => 'Carteira Aurora', 'processos' => 1]], $url);
    }
});

test('por pasta: a pasta com o andamento mais recente vem primeiro, e a sem andamento por último', function () {
    $mov = fn (Processo $p, string $data) => \App\Models\ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => $data,
        'texto' => 'Juntada', 'hash' => \App\Models\ProcessoMovimentacao::hashDe($data, 'Juntada'.$p->id),
        'tier' => \App\Models\ProcessoMovimentacao::TIER_RELEVANTE]);
    $antigo = processoDaPastaAcervo($this->user, '10083157920198260019');
    $mov($antigo, '2026-03-01');
    $recente = processoDaPastaAcervo($this->user, '50012345620208130024');
    $mov($recente, '2026-10-20');
    $semAndamento = processoDaPastaAcervo($this->user, '15826225420218260090');
    // Nomes em ordem alfabética contrária à da recência.
    ProcessoPasta::paraNome($this->user->id, 'Alfa', null)->processos()->attach($semAndamento->id);
    ProcessoPasta::paraNome($this->user->id, 'Beta', null)->processos()->attach($antigo->id);
    ProcessoPasta::paraNome($this->user->id, 'Gama', null)->processos()->attach($recente->id);

    $html = $this->actingAs($this->user)->get('/app/processos/acervo?modo=pastas')->assertOk()->getContent();

    expect(strpos($html, '<strong>Gama</strong>'))->toBeLessThan(strpos($html, '<strong>Beta</strong>'))
        ->and(strpos($html, '<strong>Beta</strong>'))->toBeLessThan(strpos($html, '<strong>Alfa</strong>'));
});

// Topo enxuto (27/10/2026): a pasta aberta deixou de ter faixa própria ("Pasta aberta" + quatro
// botões). Ela é o chip ativo da fileira de pastas, com ⋯ (última busca, renomear, excluir) e ×.
function faixaDePastasAcervo(string $html): string
{
    $inicio = strpos($html, 'data-faixa-pastas');
    expect($inicio)->not->toBeFalse();

    return substr($html, $inicio, strpos($html, '</nav>', $inicio) - $inicio);
}

test('pasta aberta vive na propria fileira de pastas, sem faixa separada', function () {
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Carteira out/26', null);
    $pasta->processos()->attach(processoDaPastaAcervo($this->user, '10083157920198260019')->id);
    ProcessoPasta::paraNome($this->user->id, 'Outra pasta', null);
    colagemDaPastaAcervo($this->user, $pasta, '2026-10-23 10:00:00');

    $html = $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&pasta='.$pasta->id)
        ->assertOk()->getContent();
    $faixa = faixaDePastasAcervo($html);

    expect($faixa)->toContain('data-pasta-cabecalho')->toContain('data-pasta-nome="Carteira out/26"')
        ->toContain('id="btn-renomear-pasta"')->toContain('id="btn-excluir-pasta"')
        ->toContain('Ver última busca')->toContain('aria-label="Sair da pasta"')
        ->toContain('Outra pasta');
    expect(substr_count($html, 'data-pasta-cabecalho'))->toBe(1);
    expect($html)->not->toContain('acervo-pasta-atual__acoes');
});

test('sem pasta aparece como chip aberto na fileira, com saida', function () {
    ProcessoPasta::paraNome($this->user->id, 'Guardados', null)
        ->processos()->attach(processoDaPastaAcervo($this->user, '50012345620208130024')->id);
    processoDaPastaAcervo($this->user, '10083157920198260019');

    $faixa = faixaDePastasAcervo($this->actingAs($this->user)
        ->get('/app/processos/acervo?modo=lista&pasta=sem-pasta')->assertOk()->getContent());

    expect($faixa)->toContain('Sem pasta')->toContain('aria-label="Sair da pasta"')->toContain('Guardados')
        ->not->toContain('btn-renomear-pasta');
});

/**
 * Default por pasta (27/10/2026): sem `modo` na URL o acervo abre POR PASTA quando a conta tem
 * pasta. Sem pasta nenhuma, ou chegando com `?alvo=`, continua por cliente. Por cliente passa a
 * viajar explícito na URL (`modo=clientes`), senão recarregar a tela trocaria de visão.
 */
test('sem modo na URL o acervo abre por pasta quando a conta tem pasta', function () {
    $p = processoDaPastaAcervo($this->user, '10083157920198260019');
    ProcessoPasta::paraNome($this->user->id, 'Carteira Aurora', null)->processos()->attach($p->id);

    $resposta = $this->actingAs($this->user)->get('/app/processos/acervo')->assertOk()
        ->assertSee('data-pastas-lista', false)->assertSee('Carteira Aurora');
    expect($resposta->viewData('modo'))->toBe('pastas')
        ->and($resposta->viewData('listarPastas'))->toBeTrue();

    $html = $resposta->getContent();
    expect(preg_match('/href="([^"]*)"[^>]*>Por cliente</', $html, $porCliente))->toBe(1)
        ->and(html_entity_decode($porCliente[1]))->toContain('modo=clientes');
    // As visões levam `modo` explícito: o JS acrescenta `alvo` nelas, e com `alvo` o default muda.
    expect(preg_match('/href="([^"]*)"[^>]*>Por pasta</', $html, $porPasta))->toBe(1)
        ->and(html_entity_decode($porPasta[1]))->toContain('modo=pastas');

    // Por cliente continua alcançável e o Filtrar não volta para a visão por pasta.
    $this->get('/app/processos/acervo?modo=clientes')->assertOk()
        ->assertSee('name="modo" value="clientes"', false)
        ->assertDontSee('data-pastas-lista', false);
});

test('sem pasta nenhuma, ou com recorte por parte, o default continua por cliente', function () {
    processoDaPastaAcervo($this->user, '10083157920198260019');
    expect($this->actingAs($this->user)->get('/app/processos/acervo')->assertOk()->viewData('modo'))->toBe('clientes');

    ProcessoPasta::paraNome($this->user->id, 'Qualquer', null);
    $cliente = clienteDaPastaAcervo($this->user);
    $resposta = $this->get('/app/processos/acervo?alvo=cliente:'.$cliente->id)->assertOk();
    expect($resposta->viewData('modo'))->toBe('clientes')
        ->and($resposta->viewData('modoPadrao'))->toBe('clientes');
});

test('cada pasta da lista oferece renomear e excluir ali mesmo, e a sem pasta não', function () {
    $solto = processoDaPastaAcervo($this->user, '50012345620208130024');
    $p = processoDaPastaAcervo($this->user, '10083157920198260019');
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Carteira Aurora', null);
    $pasta->processos()->attach($p->id);

    $html = $this->actingAs($this->user)->get('/app/processos/acervo?modo=pastas')->assertOk()
        ->assertSee('data-url-pasta="'.route('app.processos.pastas.update', $pasta->id).'"', false)
        ->assertSee('aria-label="Renomear a pasta Carteira Aurora"', false)
        ->assertSee('aria-label="Excluir a pasta Carteira Aurora"', false)
        ->assertSee('Sem pasta')
        ->getContent();
    expect(substr_count($html, 'data-pasta-renomear'))->toBe(1)
        ->and(substr_count($html, 'data-pasta-excluir'))->toBe(1);
});
