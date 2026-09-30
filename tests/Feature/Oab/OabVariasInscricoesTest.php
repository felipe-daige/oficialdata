<?php

use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

/** Várias OABs na mesma conta — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §Revisão da tela. */
uses(RefreshDatabase::class);

$ajax = ['X-Requested-With' => 'XMLHttpRequest'];

$cenario = function () {
    $u = User::factory()->create(['is_admin' => true]);
    $ana = OabMonitorada::create(['user_id' => $u->id, 'numero' => '9117', 'uf' => 'MS', 'titular_nome' => 'ANA SOUZA', 'estados' => ['MS']]);
    $anaPr = OabMonitorada::create(['user_id' => $u->id, 'numero' => '5000', 'uf' => 'PR', 'titular_nome' => 'Ana Souza', 'estados' => ['PR']]);
    $joao = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP', 'titular_nome' => 'JOÃO LIMA', 'estados' => ['SP']]);

    $pub = fn ($oab, int $djenId, string $marca) => DjenComunicacao::create(['oab_monitorada_id' => $oab->id, 'djen_id' => $djenId,
        'status' => 'P', 'data_disponibilizacao' => '2026-09-2'.($djenId % 10), 'sigla_tribunal' => 'TJMS', 'texto' => $marca.' despacho.']);
    // A mesma publicação cita Ana e João: duas linhas no banco, uma na tela.
    $pub($ana, 101, 'MARCA-COMPARTILHADA');
    $pub($joao, 101, 'MARCA-COMPARTILHADA');
    $pub($ana, 102, 'MARCA-SO-ANA');
    $pub($joao, 103, 'MARCA-SO-JOAO');

    $proc = fn (string $n, string $marca) => Processo::create(['user_id' => $u->id, 'numero_cnj' => $n, 'numero_formatado' => $marca, 'tribunal' => '8.12', 'monitorado' => false]);
    $comum = $proc('08000000020258120001', 'MARCA-PROC-COMUM');
    $soJoao = $proc('08000000120258120001', 'MARCA-PROC-JOAO');
    $ana->vincular($comum->id, 'djen');
    $joao->vincular($comum->id, 'djen');
    $joao->vincular($soJoao->id, 'djen');

    return compact('u', 'ana', 'anaPr', 'joao');
};

it('publicação que cita duas OABs da conta aparece uma vez, com as duas no selo', function () use ($cenario, $ajax) {
    ['u' => $u] = $cenario();

    $html = $this->actingAs($u)->get('/app/oab', $ajax)->assertOk()->getContent();

    expect(substr_count($html, 'MARCA-COMPARTILHADA'))->toBe(1)
        ->and($html)->toMatch('/data-total-publicacoes="3"/')
        ->and($html)->toMatch('/data-oabs-publicacao="[^"]*MS 9\.117[^"]*SP 117\.177/');
});

it('processo da carteira diz de quais OABs ele é', function () use ($cenario, $ajax) {
    ['u' => $u] = $cenario();

    $html = $this->actingAs($u)->get('/app/oab', $ajax)->getContent();

    expect($html)->toMatch('/data-oabs-processo="[^"]*MS 9\.117[^"]*SP 117\.177/');
});

it('o seletor lista os titulares, juntando as inscrições do mesmo titular', function () use ($cenario, $ajax) {
    ['u' => $u] = $cenario();

    $html = $this->actingAs($u)->get('/app/oab', $ajax)->getContent();

    expect($html)->toContain('data-filtro-titular="todas"')
        ->toContain('href="/app/oab?t=ana-souza"')
        ->toContain('href="/app/oab?t=joao-lima"')
        ->and(substr_count($html, 'data-filtro-titular='))->toBe(3)
        // "Minhas OABs" agrupa: um cabeçalho por titular, as duas inscrições da Ana sob o mesmo.
        ->and(substr_count($html, 'data-grupo-titular='))->toBe(2)
        ->and($html)->toContain('data-grupo-titular="ana-souza"')->toContain('data-grupo-titular="joao-lima"')
        // A inscrição do PR é da Ana: fica ANTES do cabeçalho do João, não debaixo dele.
        ->and(strpos($html, 'OAB PR 5.000'))->toBeLessThan(strpos($html, 'data-grupo-titular="joao-lima"'))
        ->and(strpos($html, 'data-grupo-titular="joao-lima"'))->toBeLessThan(strpos($html, 'OAB SP 117.177'));
});

it('filtrar por titular recorta publicações, processos e resumo', function () use ($cenario, $ajax) {
    ['u' => $u] = $cenario();

    $html = $this->actingAs($u)->get('/app/oab?t=ana-souza', $ajax)->assertOk()->getContent();

    expect($html)->toContain('MARCA-SO-ANA')->toContain('MARCA-COMPARTILHADA')->not->toContain('MARCA-SO-JOAO')
        ->toContain('MARCA-PROC-COMUM')->not->toContain('MARCA-PROC-JOAO')
        ->toMatch('/data-total-publicacoes="2"/')
        ->toMatch('/data-filtro-titular="ana-souza"[^>]*aria-current="true"/');
    // Cobertura segue o filtro: estados de Ana (MS, PR), não o SP do João.
    expect($html)->toMatch('/MS · (carteira pelo tribunal|só intimações)/')->not->toMatch('/SP · (carteira pelo tribunal|só intimações)/');
});

it('paginação preserva o titular escolhido', function () use ($ajax) {
    $u = User::factory()->create(['is_admin' => true]);
    $a = OabMonitorada::create(['user_id' => $u->id, 'numero' => '1', 'uf' => 'SP', 'titular_nome' => 'ANA']);
    OabMonitorada::create(['user_id' => $u->id, 'numero' => '2', 'uf' => 'SP', 'titular_nome' => 'BIA']);
    foreach (range(1, 16) as $i) {
        DjenComunicacao::create(['oab_monitorada_id' => $a->id, 'djen_id' => $i, 'status' => 'P', 'data_disponibilizacao' => '2026-09-01']);
    }

    $this->actingAs($u)->get('/app/oab?t=ana', $ajax)->assertSee('href="/app/oab?t=ana&amp;pi=2" data-oab-pagina', false);
});

it('titular desconhecido na URL mostra todas', function () use ($cenario, $ajax) {
    ['u' => $u] = $cenario();

    $html = $this->actingAs($u)->get('/app/oab?t=nao-existe', $ajax)->assertOk()->getContent();

    expect($html)->toContain('MARCA-SO-JOAO')->toContain('MARCA-SO-ANA');
});

it('com um titular só não há seletor nem selo de OAB', function () use ($ajax) {
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '1', 'uf' => 'SP', 'titular_nome' => 'ANA']);
    DjenComunicacao::create(['oab_monitorada_id' => $o->id, 'djen_id' => 1, 'status' => 'P', 'data_disponibilizacao' => '2026-09-01']);

    $html = $this->actingAs($u)->get('/app/oab', $ajax)->getContent();

    expect($html)->not->toContain('data-filtro-titular=')->not->toContain('data-oabs-publicacao=');
});

it('o resumo mostra o total, não o tamanho da página', function () use ($ajax) {
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '1', 'uf' => 'SP']);
    foreach (range(1, 17) as $i) {
        DjenComunicacao::create(['oab_monitorada_id' => $o->id, 'djen_id' => $i, 'status' => 'P', 'data_disponibilizacao' => '2026-09-01']);
    }

    $html = $this->actingAs($u)->get('/app/oab', $ajax)->getContent();

    expect($html)->toContain('data-resumo-publicacoes="17"')->toContain('<strong>17</strong>')
        ->not->toContain('Até 100 publicações');
});

it('OAB sem titular com histórico carregado diz que o DJEN não tem publicação dela', function () use ($ajax) {
    $u = User::factory()->create(['is_admin' => true]);
    OabMonitorada::create(['user_id' => $u->id, 'numero' => '11555', 'uf' => 'SP', 'backfill_concluido_em' => now()]);

    $this->actingAs($u)->get('/app/oab', $ajax)
        ->assertSee('Nenhuma publicação no DJEN para esta inscrição')->assertDontSee('buscando o titular');
});

it('no celular o filtro é uma lista suspensa com o total de publicações de cada titular', function () use ($cenario, $ajax) {
    ['u' => $u] = $cenario();

    $html = $this->actingAs($u)->get('/app/oab?t=ana-souza', $ajax)->getContent();

    // Ana: 101 (compartilhada) + 102 = 2; João: 101 + 103 = 2; todas sem repetir = 3.
    expect($html)->toContain('id="oab-filtro-select"')
        ->toMatch('/<option value="\/app\/oab"\s*>Todas as OABs \(3\)<\/option>/')
        ->toMatch('/<option value="\/app\/oab\?t=ana-souza"\s+selected\s*>ANA SOUZA · 2 inscrições \(2\)<\/option>/')
        ->toMatch('/<option value="\/app\/oab\?t=joao-lima"\s*>JOÃO LIMA \(2\)<\/option>/')
        ->and(substr_count($html, '<option value="/app/oab'))->toBe(3);
});

it('com um titular só não há lista suspensa', function () use ($ajax) {
    $u = User::factory()->create(['is_admin' => true]);
    OabMonitorada::create(['user_id' => $u->id, 'numero' => '1', 'uf' => 'SP', 'titular_nome' => 'ANA']);

    expect($this->actingAs($u)->get('/app/oab', $ajax)->getContent())->not->toContain('id="oab-filtro-select"');
});
