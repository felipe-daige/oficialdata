<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('caminhos da OficialData dão 404 da Ficha', function () {
    foreach (['/app/dashboard', '/cadastro', '/login', '/v1/token', '/docs', '/precos', '/produtos/leilao'] as $caminho) {
        $r = $this->get('https://fichadoimovel.com.br'.$caminho)->assertNotFound()
            ->assertSee('Ficha do Imóvel')->assertSee('Página não encontrada')
            ->assertSee('href="https://fichadoimovel.com.br/"', false);
        expect($r->getContent())->not->toContain('—');
    }
});

it('www redireciona para o domínio sem www, com caminho e query', function () {
    $this->get('https://www.fichadoimovel.com.br/produtos/posso-comprar?x=1')
        ->assertStatus(301)
        ->assertRedirect('https://fichadoimovel.com.br/produtos/posso-comprar?x=1');
});

it('healthcheck responde no host da Ficha', function () {
    $this->get('https://fichadoimovel.com.br/up')->assertOk();
});

it('a OficialData segue com cadastro e 404 próprios', function () {
    $this->get('https://oficialdata.com.br/cadastro')->assertOk();
    $this->get('https://oficialdata.com.br/nao-existe')->assertNotFound()->assertDontSee('Ficha do Imóvel');
});

it('sem FICHA_URL o middleware não interfere', function () {
    config(['app.ficha_url' => '']);

    $this->get('https://fichadoimovel.com.br/cadastro')->assertOk();
});
