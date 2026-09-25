<?php

// tests/Feature/Whatsapp/NovaConversaTelaTest.php
//
// A porta de entrada da feature. O backend pode estar inteiro e o inbox continuar sem caminho
// nenhum para começar conversa — que era exatamente o estado antes disto.
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->marketing = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);
});

it('o inbox oferece o botão de nova conversa', function () {
    $html = actingAs($this->marketing)->get('/app/whatsapp')->assertOk()->getContent();

    expect($html)->toContain('id="wa-nova-btn"');
    expect($html)->toContain('Nova conversa');
});

it('o modal traz busca, telefone, nome e mensagem', function () {
    // Os quatro campos são o fluxo inteiro: achar (ou digitar) o número, nomear o contato e
    // escrever a boas-vindas. Faltando um, o modal abre e não dá para concluir.
    $html = actingAs($this->marketing)->get('/app/whatsapp')->assertOk()->getContent();

    expect($html)->toContain('id="wa-modal-nova"');
    expect($html)->toContain('id="wa-nova-busca"');
    expect($html)->toContain('id="wa-nova-telefone"');
    expect($html)->toContain('id="wa-nova-apelido"');
    expect($html)->toContain('id="wa-nova-corpo"');
    expect($html)->toContain('id="wa-nova-enviar"');
});

it('a página entrega ao JS as duas rotas novas', function () {
    // `whatsapp.js` lê tudo de `data-*` do #wa-app. Sem os atributos o modal abre e a busca não
    // chama nada — falha silenciosa, que é a pior de depurar.
    $html = actingAs($this->marketing)->get('/app/whatsapp')->assertOk()->getContent();

    expect($html)->toContain('data-contatos-url="'.route('app.whatsapp.contatos').'"');
    expect($html)->toContain('data-iniciar-url="'.route('app.whatsapp.iniciar').'"');
});
