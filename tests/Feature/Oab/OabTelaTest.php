<?php

use App\Jobs\BackfillOabDjenJob;
use App\Jobs\BuscarCarteiraOabJob;
use App\Models\OabMonitorada;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

it('cadastra a OAB em qualquer grafia, marca a UF e dispara backfill e carteira', function () {
    Bus::fake();
    $u = User::factory()->create(['is_admin' => true]);

    $this->actingAs($u)->postJson('/app/oab', ['oab' => 'OAB/SP 117.177'])->assertOk()->assertJson(['ok' => true]);

    $o = OabMonitorada::first();
    expect($o->numero)->toBe('117177')->and($o->uf)->toBe('SP')->and($o->estados)->toBe(['SP']);
    Bus::assertDispatched(BackfillOabDjenJob::class);
    Bus::assertDispatched(BuscarCarteiraOabJob::class);
});

it('OAB inválida é 422 e não grava', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))->postJson('/app/oab', ['oab' => '117177'])->assertStatus(422);
    expect(OabMonitorada::count())->toBe(0);
});

it('a mesma OAB duas vezes não duplica', function () {
    Bus::fake();
    $u = User::factory()->create(['is_admin' => true]);
    $this->actingAs($u)->postJson('/app/oab', ['oab' => 'SP117177']);
    $this->actingAs($u)->postJson('/app/oab', ['oab' => '117177/SP'])->assertOk();
    expect(OabMonitorada::count())->toBe(1);
});

it('troca estados e rebusca a carteira', function () {
    Bus::fake();
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP', 'estados' => ['SP']]);

    $this->actingAs($u)->patchJson("/app/oab/{$o->id}/estados", ['estados' => ['SP', 'MG', 'XX']])->assertOk();

    expect($o->fresh()->estados)->toBe(['SP', 'MG']);
    Bus::assertDispatched(BuscarCarteiraOabJob::class);
});

it('OAB de outra conta é 404 para editar e apagar', function () {
    $o = OabMonitorada::create(['user_id' => User::factory()->create(['is_admin' => true])->id, 'numero' => '1', 'uf' => 'SP']);
    $intruso = User::factory()->create(['is_admin' => true]);

    $this->actingAs($intruso)->patchJson("/app/oab/{$o->id}/estados", ['estados' => ['SP']])->assertNotFound();
    $this->actingAs($intruso)->deleteJson("/app/oab/{$o->id}")->assertNotFound();
    expect(OabMonitorada::count())->toBe(1);
});

it('a tela abre com a OAB, o titular e a cobertura', function () {
    $u = User::factory()->create(['is_admin' => true]);
    OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP', 'titular_nome' => 'FULANO DE TAL', 'estados' => ['SP', 'BA']]);

    $this->actingAs($u)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('OAB SP 117.177')->assertSee('FULANO DE TAL')->assertSee('só intimações');
});

it('a página inteira (com layout e sidebar) abre e o menu aponta para ela', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/app/oab')->assertOk()->assertSee('href="/app/oab"', false);
});

it('cada OAB abre o modal de estados com os 27 TJs, logos, cobertura e processos por estado', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test']);
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP', 'estados' => ['SP'], 'estados_sugeridos' => ['SP', 'MG']]);
    $p = \App\Models\Processo::create(['user_id' => $u->id, 'numero_cnj' => '10000000020258130024', 'numero_formatado' => '1000000-00.2025.8.13.0024', 'tribunal' => '8.13', 'monitorado' => false]);
    $o->vincular($p->id, 'djen');

    $html = $this->actingAs($u)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();

    expect($html)->toContain('id="modal-estados-oab"')
        ->toContain('data-estados-oab="'.$o->id.'"')
        ->toContain('Estados e tribunais')
        // Logo oficial local, pelo componente `x-logo-tribunal` (TJSP tem a sua).
        ->toContain('data-logo-tribunal="TJSP"')
        // O DF é TJDFT, não "TJDF".
        ->toContain('TJDFT')
        ->toContain('carteira completa')
        ->toContain('só intimações');

    expect(substr_count($html, 'data-uf-card='))->toBe(27);

    // Processos da OAB por estado viajam no botão, para o modal dizer "1 processo" no card de MG.
    expect($html)->toMatch('/data-processos-por-uf="[^"]*MG[^"]*1/')
        // As 27 caixas soltas da versão anterior saíram da lista de OABs.
        ->not->toContain('class="oab-estado-');
});

it('o campo de adicionar carrega a máscara e o script da tela', function () {
    $html = $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->getContent();

    expect($html)->toContain('id="oab-nova"')->toContain('/js/oab.js')->toContain('data-spa-init="iniciarTelaOab"');
});

it('o botão diz se o histórico ainda carrega, e o modal tem o aviso', function () {
    $u = User::factory()->create(['is_admin' => true]);
    OabMonitorada::create(['user_id' => $u->id, 'numero' => '9223', 'uf' => 'MS']);

    $html = $this->actingAs($u)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->getContent();

    expect($html)->toContain('data-historico="carregando"')->toContain('id="aviso-historico-oab"');
});
