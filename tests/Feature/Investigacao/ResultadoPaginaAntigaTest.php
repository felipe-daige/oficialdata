<?php

use App\Models\ConsultaLote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function loteDaPaginaAntiga(bool $admin): array
{
    $usuario = User::factory()->create(['is_admin' => $admin]);
    $lote = ConsultaLote::create([
        'user_id' => $usuario->id,
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1,
        'fontes_selecionadas' => ['protestos'],
    ]);

    return [$usuario, '/app/consulta/lote/'.$lote->id, '/app/investigacao/estudio#consulta/'.$lote->id];
}

it('leva o admin para o resultado da gaveta e preserva a fonte pedida', function () {
    [$usuario, $antiga, $estudio] = loteDaPaginaAntiga(true);

    $this->actingAs($usuario)->get($antiga)->assertRedirect($estudio);
    $this->get($antiga.'?fonte=protestos')->assertRedirect($estudio.'/protestos');
    $this->get($antiga.'?fonte=cnd_estadual%3AMG')->assertRedirect($estudio.'/cnd_estadual:MG');
    $this->get($antiga.'?antiga=1')->assertOk();
    $this->get($antiga.'?visao=completa')->assertOk();
});

it('entrega o endereço com fragmento ao SPA', function () {
    [$usuario, $antiga, $estudio] = loteDaPaginaAntiga(true);

    $this->actingAs($usuario)->getJson($antiga, ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertExactJson(['redirect' => url($estudio)]);
});

it('mantém a página antiga disponível para quem não tem Estúdio', function () {
    [$usuario, $antiga] = loteDaPaginaAntiga(false);

    $this->actingAs($usuario)->get($antiga)->assertOk();
});

it('não redireciona um lote de outra conta', function () {
    [, $antiga] = loteDaPaginaAntiga(true);

    $this->actingAs(User::factory()->create(['is_admin' => true]))->get($antiga)->assertNotFound();
});
