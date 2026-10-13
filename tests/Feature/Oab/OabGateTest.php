<?php

use App\Models\OabMonitorada;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

beforeEach(fn () => config()->set('monitoramento_oab.publico', false));

/**
 * Monitoramento por OAB em JANELA FECHADA (2026-09-30, decisão do Felipe): só admin entra; o resto
 * vê a vitrine "em breve", e o item da sidebar leva o selo. Gate único: `App\Support\MonitoramentoOab`.
 */
it('quem não é admin vê a vitrine em breve, não a tela', function () {
    $html = $this->actingAs(User::factory()->create())->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->getContent();

    expect($html)->toContain('Em breve')->not->toContain('id="modal-estados-oab"')->not->toContain('id="oab-nova"');
});

it('quem não é admin não cadastra, não edita e não apaga — a recusa é no servidor', function () {
    Bus::fake();
    $u = User::factory()->create();
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '9223', 'uf' => 'MS']);

    $this->actingAs($u)->postJson('/app/oab', ['oab' => 'MS 9.223'])->assertForbidden();
    $this->actingAs($u)->patchJson("/app/oab/{$o->id}/estados", ['estados' => ['MS']])->assertForbidden();
    $this->actingAs($u)->deleteJson("/app/oab/{$o->id}")->assertForbidden();

    expect(OabMonitorada::count())->toBe(1);
    Bus::assertNothingDispatched();
});

it('admin entra na tela de verdade', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('id="oab-nova"', false);
});

it('o item da sidebar leva o selo Breve para todos, admin incluído', function (bool $admin) {
    $html = $this->actingAs(User::factory()->create(['is_admin' => $admin]))->get('/app/oab')->getContent();

    $item = substr($html, strpos($html, 'href="/app/oab"'), 900);
    expect($item)->toContain('Breve');
})->with([false, true]);

it('o Buscar processos sabe se a OAB está liberada para quem opera', function (bool $admin) {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test']);

    $this->actingAs(User::factory()->create(['is_admin' => $admin]))->get('/app/processos')
        ->assertOk()->assertSee('data-oab-liberado="'.($admin ? '1' : '0').'"', false);
})->with([false, true]);
