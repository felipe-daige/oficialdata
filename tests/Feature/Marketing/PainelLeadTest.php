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
        'credits' => 4242.42,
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

it('mostra o botão de remover só para o autor do registro (ou admin)', function () {
    // Regressão: `MarketingContatoController::destroy()` ficou sem produtor nenhum quando o
    // painel unificado (`<x-marketing.painel-lead>`) parou de desenhar o controle de remoção que
    // `marketing/cliente.blade.php` tinha antes. Sem UI, o registro que
    // `WhatsappController::iniciarComLead()` grava sozinho (sem humano no meio) ficava sem forma
    // de desfazer um clique no lead errado.
    $meuRegistro = ContatoMarketing::create([
        'user_id' => $this->lead->id,
        'autor_id' => $this->marketing->id,
        'canal' => 'whatsapp',
        'resultado' => 'pendente',
        'contatado_em' => now(),
    ]);

    $outroAutor = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);
    $registroAlheio = ContatoMarketing::create([
        'user_id' => $this->lead->id,
        'autor_id' => $outroAutor->id,
        'canal' => 'email',
        'resultado' => 'pendente',
        'contatado_em' => now(),
    ]);

    actingAs($this->marketing)
        ->get("/app/marketing/ficha/{$this->lead->id}")
        ->assertOk()
        ->assertSee(route('app.marketing.clientes.contatos.destroy', [$this->lead->id, $meuRegistro->id]), false)
        ->assertDontSee(route('app.marketing.clientes.contatos.destroy', [$this->lead->id, $registroAlheio->id]), false);
});

it('a ficha não expõe saldo do lead', function () {
    // O saldo do lead é R$ 4.242,42 e está fora da projeção fechada do marketing. `250,00` era um
    // valor fraco: `credits` é `float` no cast do model, e um vazamento cru imprimiria "250" (sem
    // vírgula), passando pela asserção mesmo vazando. "4242" aparece igual em qualquer forma.
    actingAs($this->marketing)
        ->get("/app/marketing/ficha/{$this->lead->id}")
        ->assertOk()
        ->assertDontSee('4242');
});

it('oferece o perfil completo ao administrador na ficha', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    actingAs($admin)
        ->get("/app/marketing/ficha/{$this->lead->id}")
        ->assertOk()
        ->assertSee('Perfil completo')
        ->assertSee(route('app.admin.usuarios.show', $this->lead->id), false)
        ->assertSee('marketing-console.css', false);
});

it('preserva a fronteira administrativa para o operador de marketing', function () {
    actingAs($this->marketing)
        ->get("/app/marketing/ficha/{$this->lead->id}")
        ->assertOk()
        ->assertDontSee('Perfil completo')
        ->assertDontSee(route('app.admin.usuarios.show', $this->lead->id), false);

    actingAs($this->marketing)
        ->get(route('app.admin.usuarios.show', $this->lead->id))
        ->assertForbidden();
});
