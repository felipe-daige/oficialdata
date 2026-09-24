<?php

// tests/Feature/Whatsapp/InboxMobileTest.php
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
        'telefone' => '11987654321',
        'empresa' => 'Contabilidade Prado',
    ]);

    $this->comLead = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5511987654321@s.whatsapp.net',
        'telefone_e164' => '11987654321',
        'lead_user_id' => $this->lead->id,
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
        'ultima_mensagem_em' => now(),
    ]);
});

it('sem ?conversa a lista é que aparece no mobile, não a thread', function () {
    // `$conversaSelecionada` é preenchida com a primeira da lista por conveniência do desktop.
    // No celular, abrir direto naquela thread poria a pessoa dentro de uma conversa que ela não
    // escolheu — então quem nasce visível é a lista, e a thread é que leva `max-lg:hidden`.
    $html = actingAs($this->marketing)->get('/app/whatsapp')->assertOk()->getContent();

    expect($html)->toContain('id="wa-pane-thread"');
    expect($html)->toMatch('/id="wa-pane-thread"[^>]*max-lg:hidden/');
    expect($html)->not->toMatch('/id="wa-pane-lista"[^>]*max-lg:hidden/');
});

it('com ?conversa explícito a thread é que aparece no mobile', function () {
    $html = actingAs($this->marketing)
        ->get("/app/whatsapp?conversa={$this->comLead->id}")
        ->assertOk()
        ->getContent();

    expect($html)->toMatch('/id="wa-pane-lista"[^>]*max-lg:hidden/');
    expect($html)->not->toMatch('/id="wa-pane-thread"[^>]*max-lg:hidden/');
});

it('a thread tem volta para a lista e a ficha tem volta para a thread', function () {
    // Sem estes botões o mobile vira beco: o painel aberto ocupa a tela e esconde os outros dois.
    $html = actingAs($this->marketing)
        ->get("/app/whatsapp?conversa={$this->comLead->id}")
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-wa-voltar="lista"');
    expect($html)->toContain('data-wa-voltar="thread"');
    expect($html)->toContain('data-wa-ir="ficha"');
});

it('conversa sem lead não oferece o botão de ficha', function () {
    // O botão abriria um painel vazio — a ficha só existe quando há lead vinculado.
    $semLead = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5511900000000@s.whatsapp.net',
        'telefone_e164' => '11900000000',
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
        'ultima_mensagem_em' => now(),
    ]);

    $html = actingAs($this->marketing)
        ->get("/app/whatsapp?conversa={$semLead->id}")
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-wa-voltar="lista"');
    expect($html)->not->toContain('data-wa-ir="ficha"');
});
