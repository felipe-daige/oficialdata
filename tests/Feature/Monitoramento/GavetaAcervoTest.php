<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Processo;
use App\Models\ProcessoColagem;
use App\Models\ProcessoGaveta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Gaveta como filtro do acervo: faixa de gavetas, recorte `?gaveta=` e posse por conta.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
 */
beforeEach(function () {
    gratuitoPorVerificacao();
    Bus::fake([VarrerProcessosJob::class]);
    $this->user = User::factory()->create();
});

function processoDaGavetaAcervo(User $user, string $numero): Processo
{
    return Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero),
        'monitorado' => false,
    ]);
}

test('gaveta restringe a listagem aos processos dela', function () {
    $dentro = processoDaGavetaAcervo($this->user, '10083157920198260019');
    $fora = processoDaGavetaAcervo($this->user, '50012345620208130024');
    $gaveta = ProcessoGaveta::paraNome($this->user->id, 'Carteira out/26', null);
    $gaveta->processos()->attach($dentro->id);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&gaveta='.$gaveta->id)
        ->assertOk()
        ->assertSee($dentro->numero_formatado)
        ->assertDontSee($fora->numero_formatado)
        ->assertSee('Gaveta: Carteira out/26', false)
        ->assertSee('btn-renomear-gaveta', false)
        ->assertSee('btn-excluir-gaveta', false);
});

test('gaveta de outra conta nao filtra nem vaza o nome', function () {
    $outro = User::factory()->create();
    $alheia = ProcessoGaveta::paraNome($outro->id, 'Segredo do vizinho', null);
    $meu = processoDaGavetaAcervo($this->user, '10083157920198260019');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&gaveta='.$alheia->id)
        ->assertOk()
        ->assertSee($meu->numero_formatado)
        ->assertDontSee('Segredo do vizinho')
        ->assertDontSee('btn-renomear-gaveta', false);
});

test('sem gavetas a faixa nao aparece', function () {
    processoDaGavetaAcervo($this->user, '10083157920198260019');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertDontSee('data-faixa-gavetas', false)
        ->assertDontSee('name="gaveta"', false);
});

test('a faixa lista cada gaveta com nome e contagem', function () {
    $p = processoDaGavetaAcervo($this->user, '10083157920198260019');
    $g = ProcessoGaveta::paraNome($this->user->id, 'Zeta', null);
    $g->processos()->attach($p->id);
    ProcessoGaveta::paraNome($this->user->id, 'Alfa', null);

    $html = $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('data-faixa-gavetas', false)
        ->assertSee('name="gaveta"', false)
        ->assertSee('gaveta='.$g->id.'&amp;modo=lista', false)
        ->getContent();

    expect(strpos($html, 'Alfa'))->toBeLessThan(strpos($html, 'Zeta'));
});

test('a paginacao conserva a gaveta', function () {
    $g = ProcessoGaveta::paraNome($this->user->id, 'Grande', null);
    for ($i = 0; $i < 26; $i++) {
        $n = '1008315'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).'20198260019';
        $g->processos()->attach(processoDaGavetaAcervo($this->user, $n)->id);
    }

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&gaveta='.$g->id)
        ->assertOk()
        ->assertSee('gaveta='.$g->id.'&amp;modo=lista&amp;page=2', false);
});

/**
 * Vincular o RECORTE de um grupo sem cliente com uma gaveta ativa (revisão final de 2026-10-21): o
 * botão serializava os filtros sem `gaveta`, e o servidor nem validava a chave. Com a gaveta ativa
 * no modo por cliente, a tela mostrava 1 processo e o vínculo levava o grupo inteiro.
 */
function clienteDaGavetaAcervo(User $user): \App\Models\Cliente
{
    return \App\Models\Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'nome' => 'ACME LTDA',
        'razao_social' => 'ACME LTDA', 'documento' => '11222333000181']);
}

test('vincular por recorte o grupo sem cliente com gaveta ativa só move os processos da gaveta', function () {
    $cliente = clienteDaGavetaAcervo($this->user);
    $dentro = processoDaGavetaAcervo($this->user, '10083157920198260019');
    $fora = processoDaGavetaAcervo($this->user, '50012345620208130024');
    $gaveta = ProcessoGaveta::paraNome($this->user->id, 'Carteira out/26', null);
    $gaveta->processos()->attach([$dentro->id => ['created_at' => now()]]);

    // O botão que o grupo expandido renderiza, com a gaveta ativa no modo por cliente.
    $html = $this->actingAs($this->user)->get('/app/processos/grupo?grupo=sem-vinculo&gaveta='.$gaveta->id)
        ->assertOk()->getContent();
    expect(preg_match('/data-vincular-recorte="([^"]*)"/', $html, $m))->toBe(1);
    $recorte = json_decode(html_entity_decode($m[1], ENT_QUOTES), true);

    expect((string) ($recorte['gaveta'] ?? ''))->toBe((string) $gaveta->id);

    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', ['recorte' => $recorte, 'cliente_id' => $cliente->id])
        ->assertOk()->assertJson(['ok' => true, 'vinculados' => 1]);

    expect($dentro->fresh()->cliente_id)->toBe($cliente->id)
        ->and($fora->fresh()->cliente_id)->toBeNull();
});

test('vincular por recorte o grupo de uma OAB com gaveta só move os processos da gaveta', function () {
    $cliente = clienteDaGavetaAcervo($this->user);
    $oab = \App\Models\OabMonitorada::create(['user_id' => $this->user->id, 'numero' => '9117', 'uf' => 'MS']);
    $dentro = processoDaGavetaAcervo($this->user, '10083157920198260019');
    $fora = processoDaGavetaAcervo($this->user, '50012345620208130024');
    $oab->vincular($dentro->id, 'djen');
    $oab->vincular($fora->id, 'djen');
    $gaveta = ProcessoGaveta::paraNome($this->user->id, 'Carteira OAB', null);
    $gaveta->processos()->attach([$dentro->id => ['created_at' => now()]]);

    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', [
        'recorte' => ['grupo' => 'oab:'.$oab->id, 'gaveta' => (string) $gaveta->id],
        'cliente_id' => $cliente->id,
    ])->assertOk()->assertJson(['ok' => true, 'vinculados' => 1]);

    expect($dentro->fresh()->cliente_id)->toBe($cliente->id)
        ->and($fora->fresh()->cliente_id)->toBeNull();
});

// ── Volta à tela do acompanhamento pela gaveta (24/10/2026) ──────────────────────────────────────
// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md

function colagemDaGavetaAcervo(User $user, ProcessoGaveta $gaveta, string $quando): ProcessoColagem
{
    return ProcessoColagem::create(['user_id' => $user->id, 'gaveta_id' => $gaveta->id, 'gaveta_nome' => $gaveta->nome,
        'itens' => [], 'cobrado' => 0, 'confirmada_em' => $quando]);
}

test('gaveta com colagem mostra o link do acompanhamento mais recente', function () {
    $gaveta = ProcessoGaveta::paraNome($this->user->id, 'Carteira out/26', null);
    $gaveta->processos()->attach(processoDaGavetaAcervo($this->user, '10083157920198260019')->id);
    colagemDaGavetaAcervo($this->user, $gaveta, '2026-10-20 10:00:00');
    $nova = colagemDaGavetaAcervo($this->user, $gaveta, '2026-10-23 10:00:00');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&gaveta='.$gaveta->id)
        ->assertOk()
        ->assertSee('Ver a busca desta lista')
        ->assertSee('href="'.e(route('app.processos.colagens.show', $nova->id)).'"', false);
});

test('gaveta sem colagem não mostra o link', function () {
    $gaveta = ProcessoGaveta::paraNome($this->user->id, 'Carteira out/26', null);
    $gaveta->processos()->attach(processoDaGavetaAcervo($this->user, '10083157920198260019')->id);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&gaveta='.$gaveta->id)
        ->assertOk()->assertDontSee('Ver a busca desta lista');
});

test('colagem de outra conta com o mesmo gaveta_id não aparece', function () {
    $gaveta = ProcessoGaveta::paraNome($this->user->id, 'Carteira out/26', null);
    $gaveta->processos()->attach(processoDaGavetaAcervo($this->user, '10083157920198260019')->id);
    colagemDaGavetaAcervo(User::factory()->create(), $gaveta, '2026-10-23 10:00:00');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&gaveta='.$gaveta->id)
        ->assertOk()->assertDontSee('Ver a busca desta lista');
});

// O drawer "Colar vários" busca entre as gavetas da conta e diz se o nome é novo ou já existe.
// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-conferencia.md (detalhe 3)
test('drawer de colar recebe as gavetas da conta com a contagem, sem as de outra conta', function () {
    $p = processoDaGavetaAcervo($this->user, '10083157920198260019');
    $minha = ProcessoGaveta::paraNome($this->user->id, 'Carteira Aurora', null);
    $minha->processos()->attach($p->id);
    $outro = User::factory()->create();
    ProcessoGaveta::paraNome($outro->id, 'Gaveta alheia', null);
    $colagem = ProcessoColagem::create(['user_id' => $this->user->id, 'gaveta_id' => $minha->id, 'gaveta_nome' => $minha->nome, 'itens' => [], 'cobrado' => 0, 'confirmada_em' => now()]);

    foreach (['/app/processos', '/app/processos/acervo?modo=lista', '/app/processos/listas/'.$colagem->id] as $url) {
        $html = $this->actingAs($this->user)->get($url)->assertOk()->getContent();
        expect(preg_match('/data-gavetas="([^"]*)"/', $html, $m))->toBe(1, $url);
        $gavetas = json_decode(html_entity_decode($m[1]), true);
        expect($gavetas)->toBe([['id' => $minha->id, 'nome' => 'Carteira Aurora', 'processos' => 1]], $url);
    }
});
