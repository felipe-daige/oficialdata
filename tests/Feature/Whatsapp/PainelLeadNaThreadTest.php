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
        'telefone' => '67991234567',
        'empresa' => 'Contabilidade Prado',
        'credits' => 4242.42,
    ]);

    $this->conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5567991234567@s.whatsapp.net',
        'telefone_e164' => '67991234567',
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
    // "250,00" era um valor fraco: `credits` é `float` no cast do model, e um vazamento cru
    // imprimiria "250" sem vírgula/centavos, passando pela asserção mesmo vazando. "4242" aparece
    // igual em qualquer forma (`4242.42`, `4242,42`, `R$ 4.242,42`).
    actingAs($this->marketing)
        ->get("/app/whatsapp?conversa={$this->conversa->id}")
        ->assertOk()
        ->assertDontSee('4242');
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

// Fix round 1: a troca de conversa é 100% AJAX (`abrirConversa()` em whatsapp.js só troca
// `#wa-mensagens` e o cabeçalho) — sem `painel_html` em `mensagens()`, o `<aside>` renderizado no
// full load ficava com o card e o `action` do formulário da conversa ANTERIOR, e registrar um
// contato gravava no lead errado enquanto a thread na tela já era de outra pessoa.

it('mensagens() devolve a ficha do lead DA CONVERSA pedida, nunca de uma conversa anterior', function () {
    $outroLead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Marcos',
        'sobrenome' => 'Vieira',
        'telefone' => '67988776655',
        'empresa' => 'Vieira Assessoria',
    ]);

    $outraConversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5567988776655@s.whatsapp.net',
        'telefone_e164' => '67988776655',
        'lead_user_id' => $outroLead->id,
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);

    $resposta = actingAs($this->marketing)
        ->getJson("/app/whatsapp/{$outraConversa->id}/mensagens")
        ->assertOk()
        ->json();

    // A prova que realmente impede a atribuição errada: o `action` do formulário embutido no
    // HTML carrega o id do lead CERTO (o da conversa pedida), não só o nome aparecendo em algum
    // canto da página.
    expect($resposta['painel_html'])->toContain('Vieira Assessoria');
    expect($resposta['painel_html'])->toContain("/app/marketing/ficha/{$outroLead->id}/contatos");
    expect($resposta['painel_html'])->not->toContain("/app/marketing/ficha/{$this->lead->id}/contatos");
});

it('painel_html vem vazio quando a conversa não tem lead vinculado', function () {
    $solta = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '33286130807051@lid',
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);

    actingAs($this->marketing)
        ->getJson("/app/whatsapp/{$solta->id}/mensagens")
        ->assertOk()
        ->assertJson(['painel_html' => '']);
});

it('painel_html vem vazio para agente com acesso ao inbox mas sem perfil de marketing', function () {
    // O mesmo override de `whatsapp_agentes` já coberto para `index()` — o gate de
    // `painelLead()` é reusado por `mensagens()`, e tem de valer igual nos dois.
    $agente = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);
    WhatsappAgente::create(['user_id' => $agente->id, 'ativo' => true]);

    actingAs($agente)
        ->getJson("/app/whatsapp/{$this->conversa->id}/mensagens")
        ->assertOk()
        ->assertJson(['painel_html' => '']);
});
