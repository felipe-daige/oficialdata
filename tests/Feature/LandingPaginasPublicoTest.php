<?php

use App\Support\Landing\AssuntosCatalogo;
use App\Support\Landing\PaginasPublico;
use App\Support\Landing\ResumoFontesPublicas;
use App\Support\Marca;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    (new SubscriptionPlanSeeder)->run();
});

function paginaPublicoXpath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

    return new DOMXPath($dom);
}

function paginaPublicoTexto(?DOMNode $no): string
{
    return trim(preg_replace('/\s+/u', ' ', $no?->textContent ?? ''));
}

dataset('paginasPublico', [
    'advocacia' => ['/advocacia', 'Ache os bens e os processos da parte contrária.', 'Para advocacia', 'Antes de entrar com a ação, investigue.'],
    'imobiliárias' => ['/imobiliarias', 'Saiba quem está vendendo antes da escritura.', 'Para imobiliárias', 'Antes da escritura, investigue.'],
    'crédito e cobrança' => ['/credito-e-cobranca', 'Encontre o devedor e o que ele tem.', 'Para crédito e cobrança', 'Antes de conceder crédito, investigue.'],
    'empresas' => ['/empresas', 'Conheça quem entra no seu negócio.', 'Para empresas e consultorias', 'Antes de contratar, investigue.'],
]);

it('abre cada público com título, duas saídas, a ficha de exemplo e as fontes', function (string $url, string $titulo, string $olho) {
    $html = $this->get($url)->assertOk()->getContent();
    $xpath = paginaPublicoXpath($html);

    expect(paginaPublicoTexto($xpath->query('//section[@id="topo"]//h1')->item(0)))->toBe($titulo)
        ->and(paginaPublicoTexto($xpath->query('//*[@data-publico-olho]')->item(0)))->toBe($olho)
        ->and($xpath->query('//link[@rel="canonical"]')->item(0)?->getAttribute('href'))->toBe(Marca::url($url));

    $comecar = $xpath->query('//section[@id="topo"]//a[normalize-space(.)="Iniciar investigação"]')->item(0);
    $especialista = $xpath->query('//section[@id="topo"]//a[contains(normalize-space(.), "Falar com especialista")]')->item(0);
    expect($html)->not->toContain('Banco Central', 'Valores a receber', 'bcb_valores_receber')
        ->and($comecar?->getAttribute('href'))->toStartWith(route('signup'))
        ->and($especialista?->getAttribute('href'))->toBe(config('support.comercial_whatsapp_url'))
        ->and($especialista?->getAttribute('rel'))->toContain('noopener');

    // A ficha é exemplo: documento zerado e o aviso de dados fictícios.
    $ficha = $xpath->query('//*[@data-publico-ficha]')->item(0);
    expect($xpath->query('.//*[@data-ficha-linha]', $ficha)->length)->toBe(7)
        ->and(paginaPublicoTexto($ficha))->toMatch('/000\.000\.000-00|00\.000\.000\/0001-00/')
        ->toContain('dados fictícios');

    expect($xpath->query('//*[@data-publico-fontes]//li')->length)->toBe(6);
})->with('paginasPublico');

it('conta as três fases do caso com pergunta e três respostas cada', function (string $url) {
    $xpath = paginaPublicoXpath($this->get($url)->assertOk()->getContent());

    $fases = $xpath->query('//section[@id="fases"]//article[@data-fase]');
    expect($fases->length)->toBe(3);
    foreach ($fases as $fase) {
        expect(paginaPublicoTexto($xpath->query('.//h3', $fase)->item(0)))->toMatch('/^“.+\?”$/u')
            ->and($xpath->query('.//*[@data-fase-linha]', $fase)->length)->toBe(3);
    }
})->with('paginasPublico');

it('abre o catálogo filtrado pelos blocos, com os números e os logos do catálogo de hoje', function (string $url) {
    $html = $this->get($url)->assertOk()->getContent();
    $xpath = paginaPublicoXpath($html);
    $catalogo = ResumoFontesPublicas::catalogoComDestaques();
    $porGrupo = collect($catalogo)->countBy(fn ($f) => $f['grupo'] ?? '');
    $porAssunto = AssuntosCatalogo::contagens($catalogo);

    $secao = $xpath->query('//section[@id="catalogo"]')->item(0);
    $blocos = $xpath->query('.//button[@data-abrir="modal-catalogo"][@data-cat-abrir-assunto]', $secao);
    expect($blocos->length)->toBe(5)
        ->and($xpath->query('.//*[@data-bloco-grande]', $secao)->length)->toBe(1);

    // Número mostrado = contagem viva do catálogo, nunca número escrito à mão.
    foreach ($xpath->query('.//*[@data-contagem]', $secao) as $numero) {
        [$tipo, $chave] = explode(':', $numero->getAttribute('data-contagem'), 2);
        $esperado = $tipo === 'grupo' ? (int) ($porGrupo[$chave] ?? 0) : (int) ($porAssunto[$chave] ?? 0);
        expect((int) paginaPublicoTexto($numero))->toBe($esperado)->and($esperado)->toBeGreaterThan(0);
    }

    expect(paginaPublicoTexto($xpath->query('.//*[@data-catalogo-todas]', $secao)->item(0)))
        ->toBe('Ver as '.count($catalogo).' consultas →');
    expect($xpath->query('.//img[contains(@src, "/images/orgaos/")]', $secao)->length)->toBeGreaterThan(10);

    // O modal da página abre sem preço por consulta, como na home.
    $modal = $xpath->query('//dialog[@id="modal-catalogo"]')->item(0);
    expect($modal)->not->toBeNull()
        ->and($xpath->query('.//*[contains(@class, "od-cat-card__preco")]', $modal)->length)->toBe(0);
})->with('paginasPublico');

it('explica como funciona em três telas e fecha com perguntas do público', function (string $url, string $titulo, string $olho, string $fecho) {
    $xpath = paginaPublicoXpath($this->get($url)->assertOk()->getContent());

    $telas = array_map(paginaPublicoTexto(...), iterator_to_array($xpath->query('//section[@id="como-funciona"]//li[@data-tela]//h3')));
    expect($telas)->toBe(['Digite o documento', 'Marque o que quer saber', 'Receba com a origem']);

    // Três perguntas do público e a do teste do plano, a mesma oferta da home.
    expect($xpath->query('//section[@id="duvidas"]//details')->length)->toBe(4)
        ->and($xpath->query('//section[@id="planos"]')->length)->toBe(1)
        ->and(paginaPublicoTexto($xpath->query('//*[@id="fecho-titulo"]')->item(0)))->toBe($fecho)
        ->and($xpath->query('//section[@data-fechamento]//*[@data-fecho-linha]')->length)->toBe(8)
        ->and($xpath->query('//section[@data-fechamento]//a[normalize-space(.)="Iniciar investigação"]')->item(0)?->getAttribute('href'))
        ->toBe($xpath->query('//section[@id="topo"]//a[normalize-space(.)="Iniciar investigação"]')->item(0)?->getAttribute('href'));
})->with('paginasPublico');

it('cadastra já no perfil do público quando ele existe', function () {
    $xpath = paginaPublicoXpath($this->get('/advocacia')->getContent());
    expect($xpath->query('//section[@id="topo"]//a[normalize-space(.)="Iniciar investigação"]')->item(0)?->getAttribute('href'))
        ->toBe(route('signup', ['persona' => 'advogado']));

    $xpath = paginaPublicoXpath($this->get('/imobiliarias')->getContent());
    expect($xpath->query('//section[@id="topo"]//a[normalize-space(.)="Iniciar investigação"]')->item(0)?->getAttribute('href'))
        ->toBe(route('signup', ['persona' => 'imobiliaria']));
});

it('mostra em imobiliárias as frentes do cartório, cada uma levando ao detalhe', function () {
    $html = $this->get('/imobiliarias')->assertOk()->getContent();
    $xpath = paginaPublicoXpath($html);
    $secoes = \App\Support\Landing\ImoveisPublicos::secoes();
    $vitrine = route('solucoes.ferramenta', ['ferramenta' => 'imoveis']);
    $frentes = $xpath->query('//section[@id="cartorio"]//a[@data-frente]');

    expect(count($secoes))->toBeGreaterThan(3)
        ->and($frentes->length)->toBe(count($secoes));
    foreach ($secoes as $i => $secao) {
        $frente = $frentes->item($i);
        $total = count($secao['itens']);
        $linha = $xpath->query('.//*[@data-frente-linha]', $frente)->item(0);
        // Enxuto (10/12/2026): ícone, nome, uma frase curta e a quantidade; sem lista de pedidos.
        expect($frente->getAttribute('href'))->toBe($vitrine.'#'.$secao['ancora'])
            ->and($xpath->query('.//svg', $frente)->length)->toBeGreaterThan(0)
            ->and(paginaPublicoTexto($xpath->query('.//h3', $frente)->item(0)))->toBe($secao['rotulo'])
            ->and(mb_strlen(paginaPublicoTexto($linha)))->toBeGreaterThan(10)->toBeLessThan(60)
            ->and(paginaPublicoTexto($xpath->query('.//*[@data-frente-total]', $frente)->item(0)))->toBe($total.' '.($total === 1 ? 'pedido' : 'pedidos'))
            ->and($xpath->query('.//li', $frente)->length)->toBe(0);
    }

    $secao = $xpath->query('//section[@id="cartorio"]')->item(0);
    // A página por público não mostra preço avulso; o preço por estado fica no detalhe.
    expect(paginaPublicoTexto($secao))->not->toContain('R$')
        ->and($xpath->query('.//a[@href="'.$vitrine.'"]', $secao)->length)->toBe(1)
        ->and($html)->not->toContain('pub-cat__extra');

    // O bloco "Imóveis" do catálogo não repete os pedidos em chips: a seção do cartório já os mostra.
    $grande = $xpath->query('//section[@id="catalogo"]//*[@data-bloco-grande]')->item(0);
    expect(paginaPublicoTexto($xpath->query('.//*[contains(@class, "pub-bloco__nome")]', $grande)->item(0)))->toBe('Imóveis')
        ->and($xpath->query('.//*[contains(@class, "pub-itens")]', $grande)->length)->toBe(0)
        ->and(paginaPublicoTexto($grande))->not->toContain('Vintenária')
        // No lugar dos chips, a parede com os órgãos de onde vêm as consultas de imóveis.
        ->and($xpath->query('.//*[contains(@class, "pub-parede")]//img', $grande)->length)->toBeGreaterThanOrEqual(6)
        ->and($xpath->query('.//*[contains(@class, "pub-parede")]//img[contains(@src, "onr")]', $grande)->length)->toBe(1);
});

it('mostra as frentes do cartório só em imobiliárias', function (string $url) {
    $this->get($url)->assertOk()->assertDontSee('id="cartorio"', false);
})->with(['/advocacia', '/credito-e-cobranca', '/empresas']);

it('responde 404 fora dos quatro públicos', function () {
    expect(PaginasPublico::SLUGS)->toBe(['advocacia', 'imobiliarias', 'credito-e-cobranca', 'empresas']);
    $this->get('/contabilidade')->assertNotFound();
});

it('leva as páginas antigas de advogados e imobiliárias às novas', function () {
    $this->get('/solucoes/advogados')->assertStatus(301)->assertRedirect('/advocacia');
    $this->get('/solucoes/imobiliarias')->assertStatus(301)->assertRedirect('/imobiliarias');
    // A página de contadores saiu com a área fiscal (10/12/2026).
    $this->get('/solucoes/contadores')->assertStatus(301)->assertRedirect('/');
});

it('leva o menu, o rodapé e a faixa da home às quatro páginas', function () {
    $xpath = paginaPublicoXpath($this->get('/')->assertOk()->getContent());
    $urls = array_map(fn ($s) => route('publico', ['publico' => $s]), PaginasPublico::SLUGS);

    $menu = $xpath->query('//details[@id="solutions-menu"]')->item(0);
    expect(paginaPublicoTexto($xpath->query('./summary', $menu)->item(0)))->toBe('Para quem')
        ->and(array_map(fn ($a) => $a->getAttribute('href'), iterator_to_array($xpath->query('.//*[@data-menu-para-quem]//a', $menu))))->toBe($urls);
    foreach ($urls as $u) {
        expect($xpath->query('//*[@id="mobile-menu"]//a[@href="'.$u.'"]')->length)->toBe(1)
            ->and($xpath->query('//footer//a[@href="'.$u.'"]')->length)->toBe(1);
    }
    expect($xpath->query('//header//a[normalize-space(.)="Conteúdos"]')->length)->toBe(0)
        ->and($xpath->query('//header//a[@href="'.route('apis').'"]')->length)->toBeGreaterThan(0);
});

it('publica as quatro páginas no sitemap no lugar das antigas', function () {
    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
    foreach (PaginasPublico::SLUGS as $slug) {
        expect($xml)->toContain('<loc>'.Marca::url('/'.$slug).'</loc>');
    }
    expect($xml)->not->toContain('/solucoes/advogados</loc>')
        ->not->toContain('/solucoes/imobiliarias</loc>')
        ->not->toContain('/solucoes/contadores</loc>');
});

it('mantém a persona do cadastro na barra fixa oculta em advocacia', function () {
    $xpath = paginaPublicoXpath($this->get('/advocacia')->assertOk()->getContent());
    $link = $xpath->query('//*[@data-barra-fixa][@hidden]//a[normalize-space(.)="Iniciar investigação"]')->item(0);

    expect($link?->getAttribute('href'))->toBe(route('signup', ['persona' => 'advogado']));
});
