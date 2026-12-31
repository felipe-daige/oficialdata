<?php

use App\Models\CartorioDocumentoPedido;
use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O gate de venda (`FonteVendaBloqueada`) recusa antes de debitar, mas fazia isso de forma
 * invisível: quando o cliente ligava dizendo "não consigo pedir a matrícula X", o suporte só tinha
 * `tinker` no container. Esta tela é o console — e o botão existe porque a janela de vigência é
 * ESTIMADA (7 dias, acompanhando o link do PDF), então só um humano decide que o cartório liberou.
 */
beforeEach(function () {
    config()->set('consultas.registradores.janela_bloqueio_dias', 7);
});

function bloqueioVigente(array $extra = []): CartorioDocumentoPedido
{
    return CartorioDocumentoPedido::create(array_merge([
        'documento' => 'registradores_matricula',
        'user_id' => User::factory()->create()->id,
        'uf' => 'SP',
        'municipio' => 'Taquaritinga',
        'municipio_slug' => 'taquaritinga',
        'cartorio' => 1,
        'matricula' => '21916',
        'origem' => CartorioDocumentoPedido::ORIGEM_PROTOCOLO,
        'numero_pedido' => 'VM030132758',
        'observado_em' => now()->subDay(),
    ], $extra));
}

it('exige admin', function () {
    bloqueioVigente();

    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/admin/bloqueios-cartorio')
        ->assertForbidden();
});

it('lista o que bloqueia agora, com prazo e protocolo', function () {
    bloqueioVigente();

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.index', ['fila' => 'cartorio', 'detalhes' => 1]))
        ->assertOk()
        ->assertSee('Matrícula 21916')
        ->assertSee('1º RI de Taquaritinga/SP')
        ->assertSee('VM030132758')
        // O prazo é o que o suporte repassa ao cliente — e vem com o aviso de que é estimativa,
        // não regra publicada pelo ONR.
        ->assertSee(now()->subDay()->addDays(7)->format('d/m/Y'))
        ->assertSee('estimativa', false);
});

/** Bloqueio vencido não impede venda; fica só como histórico de "por que ontem não dava". */
it('separa o que já venceu do que ainda bloqueia', function () {
    bloqueioVigente(['matricula' => '111', 'observado_em' => now()->subDays(30)]);

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.index', ['fila' => 'cartorio', 'detalhes' => 1]))
        ->assertOk()
        ->assertSee('Bloqueando Agora (0)')
        ->assertSee('Já Liberados pelo Tempo');
});

it('libera o bloqueio e devolve a matrícula para venda', function () {
    $b = bloqueioVigente();
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->post("/app/admin/bloqueios-cartorio/{$b->id}/liberar", ['motivo' => 'Cartório confirmou por telefone'])
        ->assertRedirect();

    expect(CartorioDocumentoPedido::find($b->id))->toBeNull();

    $fonte = new \App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
    expect($fonte->motivoVendaBloqueada([
        'imovel_matricula' => '21916', 'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP',
    ]))->toBeNull();
});

/**
 * Liberar à mão pode gerar uma recusa FATURADA na próxima venda. Sem motivo registrado, a auditoria
 * dessa cobrança não tem a quem perguntar.
 */
it('não libera sem motivo', function () {
    $b = bloqueioVigente();

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->from('/app/admin/bloqueios-cartorio')
        ->post("/app/admin/bloqueios-cartorio/{$b->id}/liberar", ['motivo' => ''])
        ->assertSessionHasErrors('motivo');

    expect(CartorioDocumentoPedido::find($b->id))->not->toBeNull();
});
