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
    $u = User::factory()->create();

    $this->actingAs($u)->postJson('/app/oab', ['oab' => 'OAB/SP 117.177'])->assertOk()->assertJson(['ok' => true]);

    $o = OabMonitorada::first();
    expect($o->numero)->toBe('117177')->and($o->uf)->toBe('SP')->and($o->estados)->toBe(['SP']);
    Bus::assertDispatched(BackfillOabDjenJob::class);
    Bus::assertDispatched(BuscarCarteiraOabJob::class);
});

it('OAB inválida é 422 e não grava', function () {
    $this->actingAs(User::factory()->create())->postJson('/app/oab', ['oab' => '117177'])->assertStatus(422);
    expect(OabMonitorada::count())->toBe(0);
});

it('a mesma OAB duas vezes não duplica', function () {
    Bus::fake();
    $u = User::factory()->create();
    $this->actingAs($u)->postJson('/app/oab', ['oab' => 'SP117177']);
    $this->actingAs($u)->postJson('/app/oab', ['oab' => '117177/SP'])->assertOk();
    expect(OabMonitorada::count())->toBe(1);
});

it('troca estados e rebusca a carteira', function () {
    Bus::fake();
    $u = User::factory()->create();
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP', 'estados' => ['SP']]);

    $this->actingAs($u)->patchJson("/app/oab/{$o->id}/estados", ['estados' => ['SP', 'MG', 'XX']])->assertOk();

    expect($o->fresh()->estados)->toBe(['SP', 'MG']);
    Bus::assertDispatched(BuscarCarteiraOabJob::class);
});

it('OAB de outra conta é 404 para editar e apagar', function () {
    $o = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '1', 'uf' => 'SP']);
    $intruso = User::factory()->create();

    $this->actingAs($intruso)->patchJson("/app/oab/{$o->id}/estados", ['estados' => ['SP']])->assertNotFound();
    $this->actingAs($intruso)->deleteJson("/app/oab/{$o->id}")->assertNotFound();
    expect(OabMonitorada::count())->toBe(1);
});

it('a tela abre com a OAB, o titular e a cobertura', function () {
    $u = User::factory()->create();
    OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP', 'titular_nome' => 'FULANO DE TAL', 'estados' => ['SP', 'BA']]);

    $this->actingAs($u)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('SP 117177')->assertSee('FULANO DE TAL')->assertSee('só intimações');
});

it('a página inteira (com layout e sidebar) abre e o menu aponta para ela', function () {
    $this->actingAs(User::factory()->create())->get('/app/oab')->assertOk()->assertSee('href="/app/oab"', false);
});
