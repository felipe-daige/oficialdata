<?php

namespace Tests\Feature\Marketing;

use App\Models\ContatoMarketing;
use App\Models\User;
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
        'telefone' => '11987654321',
        'empresa' => 'Contabilidade Prado',
        'credits' => 250,
    ]);
});

it('a ficha mostra identidade, cadastro e histórico', function () {
    ContatoMarketing::create([
        'user_id' => $this->lead->id,
        'autor_id' => $this->marketing->id,
        'canal' => 'whatsapp',
        'resultado' => 'pendente',
        'anotacao' => 'Pediu proposta.',
        'contatado_em' => now()->subDay(),
    ]);

    actingAs($this->marketing)
        ->get("/app/marketing/ficha/{$this->lead->id}")
        ->assertOk()
        ->assertSee('Joana Prado')
        ->assertSee('Contabilidade Prado')
        ->assertSee('Pediu proposta.');
});

it('a ficha leva para o painel de WhatsApp, não para o wa.me', function () {
    $resposta = actingAs($this->marketing)->get("/app/marketing/ficha/{$this->lead->id}");

    $resposta->assertOk()->assertSee("/app/whatsapp?lead={$this->lead->id}", false);

    // Só o link de ABORDAGEM deste lead. `wa.me` solto não serve de asserção: o layout
    // autenticado carrega o WhatsApp de SUPORTE da OficialData
    // (`config('support.whatsapp_url')`) em toda página, e ele continua valendo.
    expect($resposta->getContent())->not->toContain('wa.me/5511987654321');
});

it('a ficha não expõe saldo do lead', function () {
    // O saldo do lead é R$ 250,00 e está fora da projeção fechada do marketing.
    actingAs($this->marketing)
        ->get("/app/marketing/ficha/{$this->lead->id}")
        ->assertOk()
        ->assertDontSee('250,00');
});
