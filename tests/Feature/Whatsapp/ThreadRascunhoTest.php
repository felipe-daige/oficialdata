<?php

// tests/Feature/Whatsapp/ThreadRascunhoTest.php
use App\Models\User;
use App\Models\WhatsappConversa;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->marketing = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);

    $this->lead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Joana',
        'sobrenome' => 'Prado',
        'telefone' => '(67) 99984-4366',
    ]);
});

it('abre o rascunho quando o lead ainda não tem conversa', function () {
    actingAs($this->marketing)
        ->get("/app/whatsapp?lead={$this->lead->id}")
        ->assertOk()
        ->assertSee('Joana Prado')
        ->assertSee("/app/whatsapp/lead/{$this->lead->id}/iniciar");

    // Rascunho não escreve nada: desistir não pode deixar conversa vazia no inbox.
    expect(WhatsappConversa::count())->toBe(0);
});

it('manda para a conversa existente em vez de abrir rascunho', function () {
    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5567999844366@s.whatsapp.net',
        'telefone_e164' => '67999844366',
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);

    actingAs($this->marketing)
        ->get("/app/whatsapp?lead={$this->lead->id}")
        ->assertRedirect(route('app.whatsapp.index', ['conversa' => $conversa->id]));

    // Achou por telefone e carimbou o vínculo de passagem.
    expect($conversa->refresh()->lead_user_id)->toBe($this->lead->id);
});

it('lead invisível ao marketing responde 404', function () {
    $operador = User::factory()->create(['is_admin' => true]);

    actingAs($this->marketing)->get("/app/whatsapp?lead={$operador->id}")->assertNotFound();
});

it('agente sem perfil de marketing não abre rascunho de lead', function () {
    $agente = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);
    \App\Models\WhatsappAgente::create(['user_id' => $agente->id, 'ativo' => true]);

    actingAs($agente)->get("/app/whatsapp?lead={$this->lead->id}")->assertForbidden();
});
