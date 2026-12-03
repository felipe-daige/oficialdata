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

it('com a venda ligada, o início mostra os quatro planos e cada um abre a assinatura dele', function () {
    config(['app.ficha_compra' => true]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $this->get(FICHA_HOST.'/')->assertOk()
        ->assertSee('id="planos"', false)
        ->assertSeeInOrder(['>Entrada<', 'R$ 99', 'R$ 129', '10% de desconto', '1 usuário',
            '>Corretor<', 'R$ 149', 'R$ 199', '>Imobiliária<', 'R$ 349', 'R$ 499', '3 usuários',
            '>Rede<', 'R$ 799', 'R$ 1.199', '20% de desconto', '10 usuários'], false)
        ->assertSee('href="'.FICHA_HOST.'/planos?plano=ficha_corretor"', false)
        ->assertSee('A taxa do cartório é sempre à parte');

    config(['app.ficha_compra' => false]);
    $this->get(FICHA_HOST.'/')->assertOk()->assertDontSee('id="planos"', false)->assertDontSee('R$ 799')
        ->assertSee('Conta profissional, em breve');
});

it('documentos avulsos abrem, com um nome só no menu, no caminho, no título e na aba', function () {
    $r = $this->get(FICHA_HOST.'/certidoes')->assertOk()
        ->assertSee('Certidão de inteiro teor')->assertSee('Quem foi dono antes')
        ->assertSee('<h1>Documentos avulsos</h1>', false)->assertSee('<title>Documentos avulsos | Ficha do Imóvel</title>', false)
        ->assertSee('/ Documentos avulsos</p>', false);
    expect($r->getContent())->not->toContain('Certidões avulsas')->not->toContain('Certidões do imóvel');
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

it('carrega CSS, fonte e tema do próprio host, mesmo com ASSET_URL da OficialData', function () {
    config(['app.asset_url' => 'https://oficialdata.com.br']);
    app()->forgetInstance('url');

    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();

    expect($html)->toContain('href="https://fichadoimovel.com.br/css/ficha.css?v=')
        ->toContain('href="https://fichadoimovel.com.br/css/fonts/Manrope-latin.woff2"')
        ->not->toContain('oficialdata.com.br/css/')
        ->not->toContain('oficialdata.com.br/js/');
});

it('usa ícone próprio, e não o favicon da OficialData', function () {
    $this->get(FICHA_HOST.'/')->assertSee('<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,', false);
});

it('o campo do topo leva à ficha escolhida, sem JavaScript, e ignora o que não existe', function () {
    $this->get(FICHA_HOST.'/')->assertSee('name="ficha"', false)->assertSee('value="pronto-para-anunciar"', false)
        ->assertDontSee('value="vigia-ate-a-escritura"', false);

    $this->get(FICHA_HOST.'/?ficha=pronto-para-anunciar')->assertRedirect(FICHA_HOST.'/produtos/pronto-para-anunciar');
    $this->get(FICHA_HOST.'/?ficha=https://exemplo.com')->assertOk();
    $this->get(FICHA_HOST.'/?ficha[]=x')->assertOk();
});

it('com a venda desligada, nenhum link leva a página que não abre, e o texto avisa', function () {
    config(['app.ficha_compra' => false]);
    $html = $this->get(FICHA_HOST.'/')->assertOk()->assertSee('Os pedidos ainda não estão abertos')->getContent();
    expect($html)->not->toContain('/planos"')->not->toContain('/entrar"')->not->toContain('/conta/');

    config(['app.ficha_compra' => true]);
    $html = $this->get(FICHA_HOST.'/')->assertOk()->assertDontSee('Os pedidos ainda não estão abertos')->getContent();
    expect($html)->toContain(FICHA_HOST.'/planos"')->toContain(FICHA_HOST.'/entrar"');
});
