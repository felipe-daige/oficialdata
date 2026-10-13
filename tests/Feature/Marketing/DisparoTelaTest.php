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

it('a fila deixa marcar lead e tem a barra do mutirão', function () {
    $html = actingAs($this->marketing)->get('/app/marketing')->assertOk()->getContent();

    expect($html)->toContain('data-mkt-disparo-lead="'.$this->lead->id.'"');
    expect($html)->toContain('data-mkt-disparo-barra');
    expect($html)->toContain('data-mkt-disparo-todos');
});

it('a confirmação do mutirão existe fora da fila', function () {
    // 🔴 Fora de `#mkt-fila`: a fila é reinjetada por AJAX a cada troca de lead, e um modal lá
    // dentro seria recriado no meio da leitura.
    $html = actingAs($this->marketing)->get('/app/marketing')->assertOk()->getContent();

    expect($html)->toContain('id="mkt-modal-disparo"');
    expect($html)->toContain('id="mkt-disparo-enviaveis"');
    expect($html)->toContain('id="mkt-disparo-pulados"');

    $filaHtml = \Illuminate\Support\Str::between($html, 'id="mkt-fila"', 'id="mkt-painel"');
    expect($filaHtml)->not->toContain('mkt-modal-disparo');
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
