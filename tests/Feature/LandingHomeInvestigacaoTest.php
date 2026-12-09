<?php

use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    (new SubscriptionPlanSeeder)->run();
});

function homeInvestigacaoXpath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

    return new DOMXPath($dom);
}

function homeInvestigacaoTexto(?DOMNode $no): string
{
    return trim(preg_replace('/\s+/u', ' ', $no?->textContent ?? ''));
}

it('abre com investigação, duas saídas e a rede de exemplo', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $xpath = homeInvestigacaoXpath($html);

    expect(homeInvestigacaoTexto($xpath->query('//section[@id="topo"]//h1')->item(0)))->toContain('Investigue antes de decidir.');

    $comecar = $xpath->query('//section[@id="topo"]//a[contains(normalize-space(.), "Começar grátis")]')->item(0);
    $especialista = $xpath->query('//section[@id="topo"]//a[contains(normalize-space(.), "Falar com especialista")]')->item(0);
    expect($comecar?->getAttribute('href'))->toBe(route('signup'))
        ->and($especialista?->getAttribute('href'))->toBe(config('support.comercial_whatsapp_url'))
        ->and($especialista?->getAttribute('rel'))->toContain('noopener');

    $tem = $xpath->query('//*[@data-rede-lado="tem"]//*[@data-rede-card]');
    $pesa = $xpath->query('//*[@data-rede-lado="pesa"]//*[@data-rede-card]');
    expect($tem->length)->toBe(4)->and($pesa->length)->toBe(4);

    $categorias = fn ($lista) => array_map(
        fn ($card) => homeInvestigacaoTexto($xpath->query('.//*[@data-rede-categoria]', $card)->item(0)),
        iterator_to_array($lista),
    );
    expect($categorias($tem))->toBe(['Imóveis', 'Empresas', 'Veículos', 'Valores a receber'])
        ->and($categorias($pesa))->toBe(['Processos', 'Protestos', 'Dívida ativa', 'Sanções']);

    expect($xpath->query('//*[@data-rede][@role="img"][@aria-label]')->length)->toBe(1)
        ->and($html)->toContain('000.000.000-00', 'Exemplo com dados fictícios', '12 achados', 'Viva')
        ->toContain('(11) 9••••-4821', 'São Paulo, SP', 'Renda presumida', 'R$ 4 a 6 mil')
        ->not->toContain('data-home-orbita', '529.982.247-25');
});

it('mostra as seis categorias na ordem', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $xpath = homeInvestigacaoXpath($html);

    expect(homeInvestigacaoTexto($xpath->query('//section[@id="descobre"]//h2')->item(0)))->toBe('O que você descobre');
    $titulos = array_map(homeInvestigacaoTexto(...), iterator_to_array($xpath->query('//section[@id="descobre"]//article//h3')));
    expect($titulos)->toBe(['Pessoas', 'Empresas', 'Imóveis', 'Veículos', 'Jurídico', 'Dívidas e restrições']);

    // Cards enxutos (Felipe, 09/12/2026: "muito texto"): título + até 4 palavras-chave, sem frase de uso.
    $dividas = array_map(homeInvestigacaoTexto(...), iterator_to_array($xpath->query('//*[@id="cat-dividas"]//ul[contains(@class, "consultas-home__chaves")]/li')));
    expect($dividas)->toBe(['Protestos', 'Dívida ativa', 'CADIN', 'Sanções'])
        ->and($xpath->query('//section[@id="descobre"]//*[contains(@class, "consultas-home__uso")]')->length)->toBe(0);
    foreach ($xpath->query('//section[@id="descobre"]//article') as $card) {
        $itens = $xpath->query('.//ul[contains(@class, "consultas-home__chaves")]/li', $card);
        expect($itens->length)->toBeGreaterThan(0)->toBeLessThanOrEqual(4);
        foreach ($itens as $item) {
            expect(mb_strlen(homeInvestigacaoTexto($item)))->toBeLessThanOrEqual(18);
        }
    }
    expect($xpath->query('//*[@id="cat-imoveis"]//a[@href="'.route('solucoes.ferramenta', ['ferramenta' => 'imoveis']).'"]')->length)->toBe(1)
        ->and($xpath->query('//section[@id="descobre"]//*[@data-abrir="modal-catalogo"][contains(normalize-space(.), "Ver o catálogo completo")]')->length)->toBe(1)
        ->and(substr_count($html, 'Mais de 300 fontes'))->toBe(1)
        ->and(homeInvestigacaoTexto($xpath->query('//section[@id="descobre"]//h2/following-sibling::p')->item(0)))->toBe('Mais de 300 fontes. Nos planos, as consultas do dia são de graça.');
});

it('esconde o item cuja fonte saiu do catálogo', function () {
    // O catálogo público é lido do cache (ResumoFontesPublicas::CACHE_KEY + '_cards'); semear o
    // cache sem `ceis` é o mesmo que a fonte sair do catálogo.
    $semCeis = array_values(array_filter(
        \App\Support\Landing\ResumoFontesPublicas::catalogoPublico(),
        fn (array $fonte) => $fonte['chave'] !== 'ceis',
    ));
    \Illuminate\Support\Facades\Cache::put('landing_resumo_fontes_v4_cards', $semCeis, 900);

    $xpath = homeInvestigacaoXpath($this->get('/')->assertOk()->getContent());
    $card = $xpath->query('//*[@id="cat-dividas"]')->item(0);
    expect($xpath->query('.//li', $card)->length)->toBe(3)
        ->and(homeInvestigacaoTexto($card))->not->toContain('Sanções');
});

it('tem uma consulta só, sem chips', function () {
    $xpath = homeInvestigacaoXpath($this->get('/')->assertOk()->getContent());

    expect($xpath->query('//form[@data-busca]')->length)->toBe(1)
        ->and($xpath->query('//section[@id="consulta-agora"]//form[@data-busca]//input[@name="cnpj"][@placeholder="CPF, CNPJ ou matrícula"]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-exemplo]')->length)->toBe(0)
        ->and($xpath->query('//*[@id="ferramentas"]')->length)->toBe(0)
        ->and($xpath->query('//*[@id="demo-consultar"]')->length)->toBe(0);
});

it('não mostra preço por consulta na home e diz que nos planos é de graça', function () {
    // Sócio, 09/12/2026: escritório se assusta ao ver fonte pública gratuita a R$ 5 avulso.
    $html = $this->get('/')->assertOk()->getContent();
    $xpath = homeInvestigacaoXpath($html);

    $modal = $xpath->query('//dialog[@id="modal-catalogo"]')->item(0);
    expect($modal)->not->toBeNull()
        ->and($xpath->query('.//*[contains(@class, "od-cat-card__preco")][contains(., "R$")]', $modal)->length)->toBe(0)
        ->and($xpath->query('.//*[contains(@class, "od-cat-card")]', $modal)->length)->toBeGreaterThan(0)
        ->and(homeInvestigacaoTexto($modal))->not->toContain('com preço por consulta', 'cobrado do saldo')
        ->toContain('as consultas do dia são de graça');

    expect(homeInvestigacaoTexto($xpath->query('//section[@id="topo"]')->item(0)))->toContain('Nos planos, as consultas do dia são de graça')
        ->and(homeInvestigacaoTexto($xpath->query('//section[@id="descobre"]')->item(0)))->toContain('as consultas do dia são de graça')
        ->and(homeInvestigacaoTexto($xpath->query('//section[@id="descobre"]')->item(0)))->not->toContain('com preço');
});

it('mantém o preço por consulta no catálogo das outras páginas', function () {
    $xpath = homeInvestigacaoXpath($this->get('/precos')->assertOk()->getContent());

    expect($xpath->query('//dialog[@id="modal-catalogo"]//*[contains(@class, "od-cat-card__preco")][contains(., "R$")]')->length)->toBeGreaterThan(0);
});

it('explica em três passos e fala com quatro públicos', function () {
    $xpath = homeInvestigacaoXpath($this->get('/')->assertOk()->getContent());

    $passos = array_map(homeInvestigacaoTexto(...), iterator_to_array($xpath->query('//section[@id="como-funciona"]//ol/li//h3')));
    expect($passos)->toBe(['Digite o documento', 'Escolha o que consultar', 'Receba com a origem']);

    expect(homeInvestigacaoTexto($xpath->query('//section[@id="para-quem"]//h2')->item(0)))->toBe('Para quem precisa decidir');
    $publicos = $xpath->query('//section[@id="para-quem"]//li[@class="publico"]');
    expect($publicos->length)->toBe(4);
    $esperado = [
        ['Advocacia', route('solucoes.vertical', ['vertical' => 'advogados']), 'advogados'],
        ['Imobiliárias', route('solucoes.vertical', ['vertical' => 'imobiliarias']), 'imoveis'],
        ['Crédito e cobrança', route('solucoes.ferramenta', ['ferramenta' => 'investigacao']), 'investigacao'],
        ['Empresas e consultorias', route('solucoes.ferramenta', ['ferramenta' => 'relatorios']), 'empresas'],
    ];
    foreach ($esperado as $i => [$titulo, $href, $imagem]) {
        $li = $publicos->item($i);
        expect(homeInvestigacaoTexto($xpath->query('.//h3', $li)->item(0)))->toBe($titulo)
            ->and($xpath->query('.//h3//a', $li)->item(0)->getAttribute('href'))->toBe($href)
            ->and($xpath->query('.//img', $li)->item(0)->getAttribute('src'))->toContain('/images/landing/home/para-quem/'.$imagem.'-640.webp');
    }
    expect($xpath->query('//section[@id="para-quem"]//a[@href="'.route('solucoes.vertical', ['vertical' => 'contadores']).'"][contains(., "Veja a área fiscal")]')->length)->toBe(1)
        ->and($xpath->query('//a[@data-termo-catalogo]')->length)->toBe(0);
});

it('fecha com API, seis perguntas e as duas saídas', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $xpath = homeInvestigacaoXpath($html);

    expect(homeInvestigacaoTexto($xpath->query('//section[@id="api"]')->item(0)))->toContain('Leve as consultas para o seu sistema.')
        ->and($xpath->query('//section[@id="api"]//a[@href="'.route('apis').'"]')->length)->toBe(1);

    $perguntas = array_map(homeInvestigacaoTexto(...), iterator_to_array($xpath->query('//section[@id="duvidas"]//details/summary')));
    expect($perguntas)->toBe([
        'Preciso ser advogado para usar?',
        'Como eu pago?',
        'De onde vêm os dados?',
        'Posso consultar qualquer pessoa?',
        'Tem API?',
        'Posso testar o plano '.\App\Support\TrialOferta::plano().'?',
    ]);

    $fecho = $xpath->query('//section[contains(@class, "od-fecho")]')->item(0);
    $links = array_map(fn ($a) => [homeInvestigacaoTexto($a), $a->getAttribute('href')], iterator_to_array($xpath->query('.//a', $fecho)));
    expect(homeInvestigacaoTexto($xpath->query('.//h2', $fecho)->item(0)))->toBe('Comece pela primeira consulta.')
        ->and($links)->toBe([['Começar grátis', route('signup')], ['Falar com especialista', config('support.comercial_whatsapp_url')]])
        ->and($html)->not->toContain('O que ainda está em desenvolvimento?');
});

it('anuncia investigação no título e no menu', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $xpath = homeInvestigacaoXpath($html);

    expect(homeInvestigacaoTexto($xpath->query('//title')->item(0)))->toContain('Investigação de pessoas, empresas e imóveis');

    $categorias = ['pessoas', 'empresas', 'imoveis', 'veiculos', 'juridico', 'dividas'];
    $menu = $xpath->query('//details[@id="solutions-menu"]')->item(0);
    expect(homeInvestigacaoTexto($menu))->toContain('O que consultar', 'Para quem');
    foreach ($categorias as $cat) {
        $href = route('home').'#cat-'.$cat;
        expect($xpath->query('.//a[@href="'.$href.'"]', $menu)->length)->toBe(1)
            ->and($xpath->query('//*[@id="mobile-menu"]//a[@href="'.$href.'"]')->length)->toBe(1);
    }
    $verticais = array_map(
        fn ($a) => $a->getAttribute('href'),
        iterator_to_array($xpath->query('.//*[@data-menu-para-quem]//a', $menu)),
    );
    expect($verticais)->toBe(['/solucoes/advogados', '/solucoes/imobiliarias', '/solucoes/contadores']);
});

it('para o card da categoria abaixo do cabeçalho fixo ao vir do menu', function () {
    // O menu leva a /#cat-*; sem margem de rolagem o título do card some sob o cabeçalho (72 px).
    $css = file_get_contents(public_path('css/home-topo.css'));
    expect($css)->toMatch('/\.consultas-home__card\s*\{[^}]*scroll-margin-top:\s*(9[0-9]|1[0-9]{2})px/');
});
