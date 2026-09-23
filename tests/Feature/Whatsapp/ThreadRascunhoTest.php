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

it('avisa em vez de trocar silenciosamente quando o número já pertence a outro lead', function () {
    // WhatsApp é 1 thread por número — a conversa não pode ser "corrigida" para o lead novo sem
    // roubar quem já está carimbado nela. O que dá para fazer é parar de ser silencioso.
    $outroLead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'telefone' => '67988887777',
    ]);

    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5567999844366@s.whatsapp.net',
        'telefone_e164' => '67999844366',
        'lead_user_id' => $outroLead->id,
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);

    actingAs($this->marketing)
        ->get("/app/whatsapp?lead={$this->lead->id}")
        ->assertRedirect(route('app.whatsapp.index', ['conversa' => $conversa->id]))
        ->assertSessionHas('aviso');

    // O vínculo já carimbado não é sobrescrito pelo clique no lead errado.
    expect($conversa->fresh()->lead_user_id)->toBe($outroLead->id);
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

it('rascunho não deixa a lista escolher a conversa de outra pessoa por baixo', function () {
    // Telefone deliberadamente diferente do lead: se casasse, `conversaDoLead()` acharia esta
    // conversa por telefone e o teste redirecionaria em vez de abrir rascunho — passaria, mas
    // pelo motivo errado.
    WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5511988887777@s.whatsapp.net',
        'telefone_e164' => '11988887777',
        'nome_perfil' => 'Contato De Outra Pessoa',
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);

    $html = actingAs($this->marketing)
        ->get("/app/whatsapp?lead={$this->lead->id}")
        ->assertOk()
        ->assertSee('Joana Prado')
        ->assertSee("/app/whatsapp/lead/{$this->lead->id}/iniciar")
        ->getContent();

    // A outra conversa aparece na LISTA lateral de qualquer jeito — nenhum guard filtra
    // `listaConversas()`, e a MOLDURA da thread também não é prova: `index.blade.php` já decide
    // entre rascunho e `partials.thread` só pelo `$rascunho`, então a moldura mostra o rascunho
    // mesmo sem o guard do controller (confirmado manualmente antes de escrever este teste —
    // `assertDontSee`/checar `id="wa-thread-nome"` não pegam a regressão).
    //
    // O que o guard `&& $rascunho === null` realmente decide é se `$conversaSelecionada` aponta
    // pra essa conversa por baixo — e isso vaza em dois lugares concretos do HTML:
    // `data-conversa-atual` no `#wa-app` (o id que o JS trata como "conversa aberta") e a classe
    // `bg-gray-100` que marca o item da lista como ativo. Sem o guard, os dois apontariam para a
    // conversa errada mesmo com o rascunho visível na moldura.
    expect($html)->toContain('Contato De Outra Pessoa');
    expect($html)->toContain('data-conversa-atual=""');
    expect($html)->not->toMatch('/data-wa-abrir="\d+"[^>]*bg-gray-100/');
});
