<?php

// tests/Feature/Marketing/FilaSplitTest.php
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

it('sem ?lead a lista abre com o primeiro da fila no painel', function () {
    actingAs($this->marketing)
        ->get('/app/marketing')
        ->assertOk()
        ->assertSee('Joana')
        ->assertSee('Atualizar a situação');
});

it('?lead seleciona aquele lead no painel', function () {
    actingAs($this->marketing)
        ->get("/app/marketing?lead={$this->lead->id}")
        ->assertOk()
        ->assertSee('Contabilidade Prado')
        // Nome prova aparência; o `action` prova onde o registro cai. Foi a asserção que faltava
        // quando o painel da thread ficava preso no lead anterior.
        ->assertSee("/app/marketing/ficha/{$this->lead->id}/contatos", false);
});

it('?lead invisível ao marketing responde 404', function () {
    $operador = User::factory()->create(['is_admin' => true]);

    actingAs($this->marketing)->get("/app/marketing?lead={$operador->id}")->assertNotFound();
});

it('o split não expõe saldo', function () {
    // "250,00" era um valor fraco: `credits` é `float` no cast do model, e um vazamento cru
    // imprimiria "250" sem vírgula/centavos, passando pela asserção mesmo vazando. "4242" aparece
    // igual em qualquer forma (`4242.42`, `4242,42`, `R$ 4.242,42`).
    actingAs($this->marketing)->get('/app/marketing')->assertOk()->assertDontSee('4242');
});

it('selecionar um contato da segunda página preserva a fila e seus filtros', function () {
    User::factory()->count(38)->create([
        'is_admin' => false, 'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Joana', 'sobrenome' => 'Prado',
    ]);

    $resposta = actingAs($this->marketing)->get('/app/marketing?q=Joana&dias=0&page=2');
    $resposta->assertOk();
    $html = $resposta->getContent();
    preg_match_all('/href="([^"]+)"\s+data-link data-mkt-lead="(\d+)"/', $html, $links);
    expect($links[1])->toHaveCount(19);
    foreach ($links[1] as $href) {
        parse_str(parse_url(html_entity_decode($href), PHP_URL_QUERY), $query);
        expect($query)->toMatchArray(['q' => 'Joana', 'dias' => '0', 'page' => '2']);
    }
});

it('o botão de WhatsApp da fila aponta para o painel interno', function () {
    $resposta = actingAs($this->marketing)->get('/app/marketing');

    $resposta->assertOk()->assertSee("/app/whatsapp?lead={$this->lead->id}", false);

    // Só o link de ABORDAGEM deste lead. `wa.me` solto não serve de asserção: o layout
    // autenticado carrega o WhatsApp de SUPORTE e o COMERCIAL da OficialData
    // (`config('support.whatsapp_url')` e `support.comercial_whatsapp_url`, este último no modal
    // do Tour guiado) em toda página, e os dois continuam valendo.
    expect($resposta->getContent())->not->toContain('wa.me/5511987654321');
});

it('o formulário do painel carrega a página atual da fila, para o registro voltar nela', function () {
    // `$manter` (usado nos links de filtro/chip) exclui `page` de propósito — mudar de filtro tem
    // de cair na página 1. Mas o formulário oculto que devolve o POST é outra história: sem o
    // `page` ali, registrar um contato na página 3 da fila voltava sempre para a página 1.
    $resposta = actingAs($this->marketing)->get("/app/marketing?page=3&lead={$this->lead->id}");

    $resposta->assertOk();
    expect($resposta->getContent())->toContain('name="page" value="3"');
});

it('registro feito no split volta para o split, com o mesmo lead e o mesmo filtro', function () {
    actingAs($this->marketing)
        ->post("/app/marketing/ficha/{$this->lead->id}/contatos", [
            'origem' => 'marketing',
            'situacao' => 'sem_contato',
            'canal' => 'whatsapp',
            'resultado' => 'respondeu',
            'retorno_dias' => 0,
        ])
        ->assertRedirect(route('app.marketing.index', [
            'situacao' => 'sem_contato',
            'lead' => $this->lead->id,
        ]));
});

it('fila lista vazia não quebra o painel', function () {
    actingAs($this->marketing)
        ->get('/app/marketing?situacao=convertido')
        ->assertOk()
        ->assertSee('Nenhum cliente neste filtro');
});

it('sem ?lead a fila é que aparece no mobile, não a ficha', function () {
    // `$selecionado` cai no primeiro da lista por conveniência do desktop. No celular, abrir a
    // ficha daquela pessoa esconderia a fila que se veio consultar.
    $html = actingAs($this->marketing)->get('/app/marketing')->assertOk()->getContent();

    // `class` vem antes do `id` nesta view. O `[^>]*` não atravessa `>`, então a asserção
    // continua presa à MESMA tag — não casa com um `max-lg:hidden` de outro elemento.
    expect($html)->toMatch('/max-lg:hidden[^>]*id="mkt-painel"/');
    expect($html)->not->toMatch('/max-lg:hidden[^>]*id="mkt-fila"/');
});

it('com ?lead explícito a ficha é que aparece no mobile', function () {
    $html = actingAs($this->marketing)
        ->get("/app/marketing?lead={$this->lead->id}")
        ->assertOk()
        ->getContent();

    expect($html)->toMatch('/max-lg:hidden[^>]*id="mkt-fila"/');
    expect($html)->not->toMatch('/max-lg:hidden[^>]*id="mkt-painel"/');
});

it('a ficha tem volta para a fila', function () {
    // Sem isso o mobile vira beco: a ficha ocupa a tela e esconde a fila.
    actingAs($this->marketing)
        ->get("/app/marketing?lead={$this->lead->id}")
        ->assertOk()
        ->assertSee('data-mkt-voltar', false);
});

it('filtros avançados não nascem abertos no HTML, nem com filtro fora do padrão', function () {
    // `<details open>` é ESTADO e não responde a media query — no mobile abrir sozinho empurrava
    // a lista para fora da tela. Quem abre é o JS, só em lg+. O `data-mkt-filtros=ativo` é o que
    // ele lê, e o ponto no rótulo é o que avisa que há filtro valendo.
    $html = actingAs($this->marketing)
        ->get('/app/marketing?dias=0&situacao=atrasado')
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-mkt-filtros="ativo"');
    expect($html)->not->toMatch('/<details[^>]*\sopen/');
});
