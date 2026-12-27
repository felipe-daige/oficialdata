<?php

use App\Models\CertidaoEmailQuarentena;
use App\Models\CertidaoPedido;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

function quarentena(array $over = []): CertidaoEmailQuarentena
{
    return CertidaoEmailQuarentena::create(array_merge([
        'message_id' => 'm-'.uniqid(),
        'remetente' => 'sistema@cjf.jus.br',
        'assunto' => 'Certidão',
        'resumo' => 'CNPJ 19131243000197',
        'motivo' => CertidaoEmailQuarentena::MOTIVO_AMBIGUO,
        'recebido_em' => now(),
    ], $over));
}

it('bloqueia não-admin (403) e lista para admin', function () {
    $item = quarentena();

    actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/admin/certidoes-quarentena')->assertForbidden();

    actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.index', ['fila' => 'certidoes-quarentena', 'detalhes' => 1]))->assertOk()->assertSee('quarentena');
});

it('casar finaliza o pedido pelo caminho comum (certidoes + notifica) e resolve o item', function () {
    Storage::fake('local');
    Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    $dono = User::factory()->create();
    $pid = \DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($dono->id),
        'user_id' => $dono->id, 'documento' => '19131243000197', 'razao_social' => 'ACME',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $pedido = CertidaoPedido::create([
        'user_id' => $dono->id, 'participante_id' => $pid, 'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197', 'tipo' => 'certidao_trf',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'slug_obter' => null,
        'estado' => CertidaoPedido::SOLICITADA, 'correlacao' => ['tribunal' => 'trf'], 'solicitado_em' => now(),
    ]);
    Storage::disk('local')->put('comprovantes/0/2026/07/q__x.pdf', '%PDF-1.7 z');
    $item = quarentena(['anexo_path' => 'comprovantes/0/2026/07/q__x.pdf']);

    actingAs($admin)->post("/app/admin/certidoes-quarentena/{$item->id}/casar", [
        'pedido_id' => $pedido->id, 'status' => 'Negativa',
    ])->assertRedirect();

    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->status_certidao)->toBe('Negativa')
        ->and($item->refresh()->resolvido_em)->not->toBeNull()
        ->and($item->resolvido_pedido_id)->toBe($pedido->id);
    Notification::assertSentTo($dono, \App\Notifications\CertidaoProntaNotification::class);
});

it('descartar resolve sem casar; item já resolvido não reprocessa (422)', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $item = quarentena();

    actingAs($admin)
        ->followingRedirects()
        ->post(route('app.admin.certidoes-quarentena.descartar', $item), ['_admin_tela' => 'hoje', 'detalhes' => '1'])
        ->assertOk()
        ->assertSee('E-mail descartado da quarentena.')
        ->assertSee('id="detalhes-fila"', false);
    expect($item->refresh()->resolvido_em)->not->toBeNull()
        ->and($item->resolvido_pedido_id)->toBeNull();

    // Já resolvido: descartar/casar de novo é barrado.
    actingAs($admin)->post("/app/admin/certidoes-quarentena/{$item->id}/descartar")->assertStatus(422);
});
