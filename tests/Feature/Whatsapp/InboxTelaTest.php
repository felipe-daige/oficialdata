<?php

// tests/Feature/Whatsapp/InboxTelaTest.php
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappRespostaRapida;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('troca {nome} pelo primeiro nome de quem está atendendo', function () {
    $agente = User::factory()->create(['is_admin' => true, 'name' => 'Ana Paula', 'sobrenome' => 'Duarte']);

    WhatsappRespostaRapida::create([
        'user_id' => null,
        'atalho' => 'Saudação',
        'corpo' => 'Oi, tudo bem? Aqui é {nome}, da equipe OficialData. Como posso ajudar?',
        'ordem' => 1,
    ]);

    $html = actingAs($agente)->get('/app/whatsapp')->assertOk()->getContent();

    preg_match('#<script type="application/json" id="wa-respostas-rapidas-data">(.*?)</script>#s', $html, $partes);
    $itens = json_decode($partes[1] ?? '[]', true);

    expect($itens[0]['corpo'])->toBe('Oi, tudo bem? Aqui é Ana, da equipe OficialData. Como posso ajudar?');
    expect($itens[0]['corpo'])->not->toContain('{nome}');
});

it('sem nome no cadastro o placeholder não vaza para o cliente', function () {
    $agente = User::factory()->create(['is_admin' => true, 'name' => '']);

    WhatsappRespostaRapida::create([
        'user_id' => null,
        'atalho' => 'Saudação',
        'corpo' => 'Aqui é {nome}, da equipe OficialData.',
        'ordem' => 1,
    ]);

    $html = actingAs($agente)->get('/app/whatsapp')->assertOk()->getContent();

    preg_match('#<script type="application/json" id="wa-respostas-rapidas-data">(.*?)</script>#s', $html, $partes);
    $itens = json_decode($partes[1] ?? '[]', true);

    expect($itens[0]['corpo'])->toBe('Aqui é a equipe, da equipe OficialData.');
});

it('conta cada aba com o mesmo recorte que a aba abre', function () {
    $outroAgente = User::factory()->create(['is_admin' => true]);

    $base = ['instance' => 'Instancia Teste', 'canal' => 'comercial'];

    // 2 minhas abertas, 1 sem dono, 1 de outro agente, 1 minha JÁ RESOLVIDA.
    WhatsappConversa::create($base + ['remote_jid' => 'a@s.whatsapp.net', 'status' => 'aberta', 'atribuido_a' => $this->admin->id]);
    WhatsappConversa::create($base + ['remote_jid' => 'b@s.whatsapp.net', 'status' => 'aguardando', 'atribuido_a' => $this->admin->id]);
    WhatsappConversa::create($base + ['remote_jid' => 'c@s.whatsapp.net', 'status' => 'aberta', 'atribuido_a' => null]);
    WhatsappConversa::create($base + ['remote_jid' => 'd@s.whatsapp.net', 'status' => 'aberta', 'atribuido_a' => $outroAgente->id]);
    WhatsappConversa::create($base + ['remote_jid' => 'e@s.whatsapp.net', 'status' => 'resolvida', 'atribuido_a' => $this->admin->id]);

    $contagens = actingAs($this->admin)->getJson('/app/whatsapp/lista')->assertOk()->json('contagens');

    expect($contagens)->toBe([
        'todas' => 4,       // tudo que não está resolvido
        'minhas' => 2,      // resolvida NÃO entra: é fila de trabalho, não histórico
        'sem_dono' => 1,
        'resolvidas' => 1,
    ]);

    // O número da aba tem de bater com o que a aba realmente abre.
    foreach (['todas' => 4, 'minhas' => 2, 'sem_dono' => 1, 'resolvidas' => 1] as $filtro => $esperado) {
        $html = actingAs($this->admin)->getJson("/app/whatsapp/lista?filtro={$filtro}")->json('html');
        expect(substr_count($html, 'data-wa-abrir'))->toBe($esperado, "filtro {$filtro}");
    }
});

it('entrega as respostas rápidas num data-island legível por textContent', function () {
    WhatsappRespostaRapida::create(['user_id' => null, 'atalho' => 'Saudação', 'corpo' => 'Olá!', 'ordem' => 1]);
    WhatsappRespostaRapida::create(['user_id' => null, 'atalho' => 'Encerramento', 'corpo' => 'Até logo!', 'ordem' => 2]);

    $html = actingAs($this->admin)->get('/app/whatsapp')->assertOk()->getContent();

    // 🔴 `<template>` NÃO serve: o parser move o conteúdo para `.content` e `textContent` do
    // elemento volta vazio — foi assim que o dropdown nasceu sem opções com os registros no banco.
    expect($html)->not->toContain('<template id="wa-respostas-rapidas-data">');
    expect($html)->toContain('<script type="application/json" id="wa-respostas-rapidas-data">');

    preg_match('#<script type="application/json" id="wa-respostas-rapidas-data">(.*?)</script>#s', $html, $partes);

    expect($partes[1] ?? '')->not->toBe('');

    $itens = json_decode($partes[1], true);

    expect($itens)->toBeArray()->toHaveCount(2);
    expect(array_column($itens, 'atalho'))->toBe(['Saudação', 'Encerramento']);
    expect($itens[0]['corpo'])->toBe('Olá!');
});
