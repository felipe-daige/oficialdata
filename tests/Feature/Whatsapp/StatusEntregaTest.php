<?php

use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/*
 * A Evolution entrega os acks de `messages.update` fora de ordem: o SERVER_ACK de uma mensagem
 * chegava DEPOIS do DELIVERY_ACK/READ e a bolha voltava para um tique (27/10/2026: 91 de 92
 * mensagens em `server_ack` tinham `entregue_em` gravado). O status só anda para frente.
 */

beforeEach(function () {
    config(['services.evolution.instance' => 'teste-status', 'services.evolution.webhook_secret' => 'teste-status']);
    Http::preventStrayRequests();
});

function statusEntregaMensagem(string $status = 'enviada'): WhatsappMensagem
{
    $conversa = WhatsappConversa::create(['instance' => 'teste-status', 'remote_jid' => '5511999999999@s.whatsapp.net', 'nao_lidas' => 0]);

    return WhatsappMensagem::create([
        'whatsapp_conversa_id' => $conversa->id,
        'remote_message_id' => 'msg-status-1',
        'direcao' => 'enviada',
        'from_me' => true,
        'tipo' => 'text',
        'corpo' => 'Oi',
        'status_entrega' => $status,
    ]);
}

function statusEntregaAck(string $status): void
{
    test()->postJson('/api/whatsapp/webhook/teste-status', [
        'event' => 'messages.update',
        'instance' => 'teste-status',
        'data' => ['keyId' => 'msg-status-1', 'status' => $status],
    ])->assertOk();
}

it('server_ack atrasado não apaga a entrega já confirmada', function () {
    $mensagem = statusEntregaMensagem();

    statusEntregaAck('DELIVERY_ACK');
    statusEntregaAck('SERVER_ACK');

    expect($mensagem->fresh()->status_entrega)->toBe('delivery_ack')
        ->and($mensagem->fresh()->entregue_em)->not->toBeNull();
});

it('delivery_ack atrasado não apaga a leitura', function () {
    $mensagem = statusEntregaMensagem();

    statusEntregaAck('READ');
    statusEntregaAck('DELIVERY_ACK');

    expect($mensagem->fresh()->status_entrega)->toBe('read')
        ->and($mensagem->fresh()->lida_em)->not->toBeNull();
});

it('acks em ordem avançam até played', function () {
    $mensagem = statusEntregaMensagem();

    foreach (['SERVER_ACK' => 'server_ack', 'DELIVERY_ACK' => 'delivery_ack', 'READ' => 'read', 'PLAYED' => 'played'] as $ack => $esperado) {
        statusEntregaAck($ack);
        expect($mensagem->fresh()->status_entrega)->toBe($esperado);
    }
});
