<?php

use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.evolution.instance' => 'teste-nomes', 'services.evolution.webhook_secret' => 'teste-nomes', 'services.evolution.dono_telefone_email' => null]);
    Http::preventStrayRequests();
});

it('resposta do nosso agente não substitui nome e apelido do contato', function () {
    $conversa = WhatsappConversa::create(['instance' => 'teste-nomes', 'remote_jid' => '5511999999999@s.whatsapp.net', 'nome_perfil' => 'Maria Contato', 'apelido' => 'Maria — Escritório', 'nao_lidas' => 0]);
    $this->postJson('/api/whatsapp/webhook/teste-nomes', ['event' => 'messages.upsert', 'instance' => 'teste-nomes', 'data' => [
        'key' => ['id' => 'envio-1', 'remoteJid' => $conversa->remote_jid, 'fromMe' => true],
        'pushName' => 'Operador OficialData', 'message' => ['conversation' => 'Resposta sintética'],
    ]])->assertOk();
    expect($conversa->fresh()->nome_perfil)->toBe('Maria Contato')->and($conversa->fresh()->rotulo())->toBe('Maria — Escritório');
});

it('mensagem recebida atualiza só o nome de perfil e mantém o apelido salvo', function () {
    $conversa = WhatsappConversa::create(['instance' => 'teste-nomes', 'remote_jid' => '5511999999999@s.whatsapp.net', 'nome_perfil' => 'Maria Antiga', 'apelido' => 'Nome salvo', 'nao_lidas' => 0]);
    $this->postJson('/api/whatsapp/webhook/teste-nomes', ['event' => 'messages.upsert', 'instance' => 'teste-nomes', 'data' => [
        'key' => ['id' => 'entrada-1', 'remoteJid' => $conversa->remote_jid, 'fromMe' => false],
        'pushName' => 'Maria Perfil', 'message' => ['conversation' => 'Oi'],
    ]])->assertOk();
    expect($conversa->fresh()->nome_perfil)->toBe('Maria Perfil')->and($conversa->fresh()->rotulo())->toBe('Nome salvo');
});

it('conversa iniciada por nós busca o perfil do destinatário ignorando pushName do agente', function () {
    Http::fake(['*/chat/fetchProfile/*' => Http::response(['name' => 'Perfil do destinatário'])]);
    $this->postJson('/api/whatsapp/webhook/teste-nomes', ['event' => 'messages.upsert', 'instance' => 'teste-nomes', 'data' => [
        'key' => ['id' => 'nova-1', 'remoteJid' => '5511999999999@s.whatsapp.net', 'fromMe' => true],
        'pushName' => 'Operador', 'message' => ['conversation' => 'Oi'],
    ]])->assertOk();
    expect(WhatsappConversa::first()->nome_perfil)->toBe('Perfil do destinatário');
});

it('repara nomes pela agenda sem mensagens novas e preserva apelidos', function () {
    $conversa = WhatsappConversa::create(['instance' => 'teste-nomes', 'remote_jid' => '5511999999999@s.whatsapp.net', 'nome_perfil' => 'Operador', 'apelido' => 'Nome salvo']);
    $this->mock(EvolutionWhatsappService::class)->shouldReceive('buscarContatos')->twice()->andReturn([$conversa->remote_jid => 'Maria da agenda']);
    $this->artisan('whatsapp:importar-historico --somente-nomes')->assertSuccessful();
    expect($conversa->fresh()->nome_perfil)->toBe('Operador');
    $this->artisan('whatsapp:importar-historico --somente-nomes --aplicar')->assertSuccessful();
    expect($conversa->fresh()->nome_perfil)->toBe('Maria da agenda')->and($conversa->fresh()->rotulo())->toBe('Nome salvo');
    expect(WhatsappMensagem::count())->toBe(0);
});
