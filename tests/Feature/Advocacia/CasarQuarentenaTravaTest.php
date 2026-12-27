<?php

use App\Models\CertidaoEmailQuarentena;
use App\Models\CertidaoPedido;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
});

function itemQuarentena(string $anexo = 'comprovantes/0/2026/09/q.pdf', array $over = []): CertidaoEmailQuarentena
{
    Storage::disk('local')->put($anexo, pdfComTexto(textoCertidaoCjf()));

    return CertidaoEmailQuarentena::create(array_merge([
        'message_id' => 'q-'.uniqid(), 'remetente' => 'nao-responda@cjf.jus.br',
        'assunto' => 'Certidão Unificada da Justiça Federal', 'resumo' => '',
        'anexo_path' => $anexo, 'motivo' => CertidaoEmailQuarentena::MOTIVO_SEM_MATCH,
        'recebido_em' => now(),
    ], $over));
}

function pedidoDeTipo(int $userId, string $tipo): CertidaoPedido
{
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($userId), 'user_id' => $userId,
        'documento' => '33000167000101', 'razao_social' => 'ALVO',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return CertidaoPedido::create([
        'user_id' => $userId, 'participante_id' => $pid, 'alvo_tipo' => 'participante',
        'alvo_documento' => '33000167000101', 'tipo' => $tipo,
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => [], 'solicitado_em' => now(),
    ]);
}

test('🔴 casar com pedido de OUTRO órgão é recusado: um PDF do CJF não fecha certidão florestal', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $alheio = pedidoDeTipo(User::factory()->create()->id, 'certidao_florestal_mg');
    $item = itemQuarentena();

    $this->actingAs($admin)
        ->post('/app/admin/certidoes-quarentena/'.$item->id.'/casar', [
            'pedido_id' => $alheio->id, 'status' => 'Negativa',
        ])
        ->assertSessionHasErrors('pedido_id');

    // Nada aconteceu: o pedido do outro órgão segue aberto e o item segue na fila.
    expect($alheio->refresh()->estado)->toBe(CertidaoPedido::SOLICITADA)
        ->and($item->refresh()->resolvido_em)->toBeNull();
    Notification::assertNothingSent();
});

test('a tela só oferece pedidos compatíveis com o PDF em mãos', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $compativel = pedidoDeTipo($admin->id, 'certidao_trf');
    $incompativel = pedidoDeTipo(User::factory()->create()->id, 'certidao_florestal_mg');
    itemQuarentena();

    $html = $this->actingAs($admin)->get(route('app.admin.index', ['fila' => 'certidoes-quarentena', 'detalhes' => 1]))->assertOk()->getContent();

    expect($html)->toContain('#'.$compativel->id)
        ->and($html)->not->toContain('#'.$incompativel->id);
});

test('casar com pedido do mesmo órgão continua funcionando', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $pedido = pedidoDeTipo($admin->id, 'certidao_trf');
    $item = itemQuarentena();

    $this->actingAs($admin)
        ->post('/app/admin/certidoes-quarentena/'.$item->id.'/casar', [
            'pedido_id' => $pedido->id, 'status' => 'Negativa',
        ])
        ->assertRedirect()
        ->assertSessionHas('ok');

    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($item->refresh()->resolvido_pedido_id)->toBe($pedido->id);
});
