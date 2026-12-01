<?php

use App\Support\Ficha\ProdutosFicha;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const FICHA_HOST = 'https://fichadoimovel.com.br';

it('início mostra a marca e os seis produtos', function () {
    $r = $this->get(FICHA_HOST.'/')->assertOk()
        ->assertSee('Ficha do Imóvel')->assertSee('Um produto OficialData')
        ->assertSee('<link rel="canonical" href="https://fichadoimovel.com.br/">', false)
        ->assertSee('<meta name="robots" content="noindex,nofollow">', false)
        ->assertDontSeeText('Clearance')->assertDontSeeText('EFD')->assertDontSee('Aivra');

    foreach (ProdutosFicha::todos() as $p) {
        $r->assertSee($p['nome']);
    }

    expect($r->getContent())->not->toContain('—');
});

it('cada produto tem página e slug desconhecido dá 404', function () {
    foreach (ProdutosFicha::todos() as $p) {
        $r = $this->get(FICHA_HOST.'/produtos/'.$p['slug'])->assertOk()
            ->assertSee($p['pergunta'])
            ->assertSee('<link rel="canonical" href="https://fichadoimovel.com.br/produtos/'.$p['slug'].'">', false);
        expect($r->getContent())->not->toContain('—');
    }

    $this->get(FICHA_HOST.'/produtos/leilao')->assertNotFound();
});

it('certidões avulsas abrem', function () {
    $this->get(FICHA_HOST.'/certidoes')->assertOk()
        ->assertSee('Certidão de inteiro teor')->assertSee('Quem foi dono antes');
});

it('produto que o motor ainda não entrega aparece como em breve', function () {
    $this->get(FICHA_HOST.'/produtos/vigia-ate-a-escritura')->assertOk()->assertSee('Em breve');
    $this->get(FICHA_HOST.'/produtos/posso-comprar')->assertOk()->assertDontSee('Em breve');
});

it('indexa quando o lançamento liga', function () {
    config(['app.ficha_indexar' => true]);

    $this->get(FICHA_HOST.'/')->assertSee('<meta name="robots" content="index,follow">', false);
});

it('a home da OficialData segue igual', function () {
    $this->get('https://oficialdata.com.br/')->assertOk()->assertDontSee('Ficha do Imóvel');
});
