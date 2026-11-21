<?php

// tests/Feature/Marketing/DisparoTelaTest.php
//
// As portas de entrada do mutirão na tela. O backend pode estar inteiro e a fila continuar sem
// jeito de marcar ninguém — que era o estado antes disto.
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
        'telefone' => '(67) 99123-4567',
    ]);
});

it('a fila nao oferece mais o mutirao de boas-vindas', function () {
    // 18/11/2026: a boas-vindas sai sozinha no cadastro; o envio em lote saiu da tela.
    $html = actingAs($this->marketing)->get('/app/marketing')->assertOk()->getContent();

    expect($html)->not->toContain('data-mkt-disparo-lead')
        ->not->toContain('data-mkt-disparo-barra')
        ->not->toContain('data-mkt-disparo-todos')
        ->not->toContain('id="mkt-modal-disparo"');
});

it('a ficha de quem nunca foi abordado traz o envio rápido, com o texto pronto', function () {
    $html = actingAs($this->marketing)
        ->get('/app/marketing?lead='.$this->lead->id)
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-mkt-envio-rapido');
    expect($html)->toContain('data-mkt-envio-botao');
    // O texto do modelo já vem dentro do campo — é o que elimina a ida à aba do WhatsApp.
    expect($html)->toContain('Joana');
});

it('o envio da ficha diz para QUEM vai', function () {
    // 🔴 Os dois botões diziam "Enviar boas-vindas", no mesmo verde. Em 2026-10-13 a operadora
    // marcou Juliana e Jaqueline, clicou o da FICHA achando que era o do lote, e só a Juliana
    // recebeu — o log tem um único POST em `/app/whatsapp/lead/624/iniciar` e nenhum em
    // `/app/marketing/disparo`.
    $html = actingAs($this->marketing)
        ->get('/app/marketing?lead='.$this->lead->id)
        ->assertOk()
        ->getContent();

    $ficha = \Illuminate\Support\Str::after($html, 'data-mkt-envio-rapido');
    expect($ficha)->toContain('Enviar só para Joana');

    expect($html)->not->toMatch('/data-mkt-envio-botao[^>]*>\s*Enviar boas-vindas\s*</');
});

it('quem já foi abordado não vê o envio rápido', function () {
    // Depois da abordagem a operação certa é a thread, não um novo primeiro contato. Oferecer o
    // botão de novo é o convite ao duplicado que já aconteceu em produção em 2026-09-24.
    ContatoMarketing::create([
        'user_id' => $this->lead->id,
        'autor_id' => $this->marketing->id,
        'canal' => 'whatsapp',
        'resultado' => 'pendente',
        'contatado_em' => now(),
    ]);

    $html = actingAs($this->marketing)
        ->get('/app/marketing?lead='.$this->lead->id)
        ->assertOk()
        ->getContent();

    expect($html)->not->toContain('data-mkt-envio-rapido');
    // O caminho manual continua existindo.
    expect($html)->toContain('Abrir WhatsApp');
});

it('lead sem telefone não ganha botão de envio nenhum', function () {
    $sem = User::factory()->create([
        'is_admin' => false, 'perfil' => User::PERFIL_CLIENTE, 'telefone' => '',
    ]);

    $html = actingAs($this->marketing)
        ->get('/app/marketing?lead='.$sem->id)
        ->assertOk()
        ->getContent();

    expect($html)->not->toContain('data-mkt-envio-rapido');
    expect($html)->toContain('Sem telefone cadastrado');
});
