<?php

// tests/Feature/Whatsapp/PainelLeadNaThreadTest.php
use App\Models\User;
use App\Models\WhatsappAgente;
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
        'telefone' => '67999844366',
        'empresa' => 'Contabilidade Prado',
        'credits' => 250,
    ]);

    $this->conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5567999844366@s.whatsapp.net',
        'telefone_e164' => '67999844366',
        'lead_user_id' => $this->lead->id,
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);
});

it('mostra a ficha do lead ao lado da conversa', function () {
    actingAs($this->marketing)
        ->get("/app/whatsapp?conversa={$this->conversa->id}")
        ->assertOk()
        ->assertSee('Contabilidade Prado')
        ->assertSee('Atualizar a situação');
});

it('agente sem perfil de marketing vê a conversa mas não a ficha do lead', function () {
    // `EnsureWhatsappAcesso` cobre override por `whatsapp_agentes`; a ficha tem gate próprio.
    $agente = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);
    WhatsappAgente::create(['user_id' => $agente->id, 'ativo' => true]);

    actingAs($agente)
        ->get("/app/whatsapp?conversa={$this->conversa->id}")
        ->assertOk()
        ->assertDontSee('Contabilidade Prado')
        ->assertDontSee('Atualizar a situação');
});

it('a thread não expõe saldo do lead', function () {
    actingAs($this->marketing)
        ->get("/app/whatsapp?conversa={$this->conversa->id}")
        ->assertOk()
        ->assertDontSee('250,00');
});

it('registro feito na thread volta para a conversa', function () {
    actingAs($this->marketing)
        ->post("/app/marketing/ficha/{$this->lead->id}/contatos", [
            'origem' => 'whatsapp',
            'conversa_id' => $this->conversa->id,
            'canal' => 'whatsapp',
            'resultado' => 'agendado',
            'retorno_dias' => 3,
        ])
        ->assertRedirect(route('app.whatsapp.index', ['conversa' => $this->conversa->id]));
});

it('conversa sem lead vinculado não mostra painel nenhum', function () {
    $solta = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '33286130807031@lid',
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);

    actingAs($this->marketing)
        ->get("/app/whatsapp?conversa={$solta->id}")
        ->assertOk()
        ->assertDontSee('Atualizar a situação');
});
