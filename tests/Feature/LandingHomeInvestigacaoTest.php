<?php

use App\Support\Landing\FichaFechamento;
use App\Support\Landing\ResumoFontesPublicas;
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

it('abre com investigação, duas saídas e a ficha de Maria no topo', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $xpath = homeInvestigacaoXpath($html);

    expect(homeInvestigacaoTexto($xpath->query('//section[@id="topo"]//h1')->item(0)))->toContain('Quem você quer investigar?');

    $comecar = $xpath->query('//section[@id="topo"]//a[contains(normalize-space(.), "Iniciar investigação")]')->item(0);
    $especialista = $xpath->query('//section[@id="topo"]//a[contains(normalize-space(.), "Falar com especialista")]')->item(0);
    expect($comecar?->getAttribute('href'))->toBe(route('signup'))
        ->and($especialista?->getAttribute('href'))->toBe(config('support.comercial_whatsapp_url'))
        ->and($especialista?->getAttribute('rel'))->toContain('noopener');

    $topo = $xpath->query('//section[@id="topo"]')->item(0);
    expect($comecar->getAttribute('aria-describedby'))->toBe('topo-nota')
        ->and(homeInvestigacaoTexto($xpath->query('.//*[@id="topo-nota"]', $topo)->item(0)))
        ->toContain('Conta grátis, sem cartão', 'preço antes de confirmar cada consulta');

    $rede = $xpath->query('.//figure[@data-rede]', $topo)->item(0);
    expect(homeInvestigacaoTexto($rede))
        ->toContain('Ficha de investigação', 'Dados fictícios', 'MS', 'Maria A. Souza', 'CPF 000.000.000-00', 'CPF regular', '10/12/2026, 14:32')
        ->not->toContain('Renda presumida', 'Telefone', 'Ver ficha de exemplo')
        ->and($xpath->query('//*[@id="fechamento" or @data-fechamento]')->length)->toBe(0)
        ->and($html)->not->toContain('#fechamento', 'Exemplo interativo', 'home-caso.css', 'ficha-lupa.webp', 'vinculos-maria.svg', 'maria-gravura.webp')
        ->not->toContain('data-home-orbita', '529.982.247-25', 'Banco Central', 'Valores a receber', 'R$ 312,00', 'bcb_valores_receber');

    $pdf = $xpath->query('.//figcaption//a[@aria-label="Ver em PDF"]', $rede)->item(0);
    expect($pdf?->getAttribute('href'))->toBe(FichaFechamento::exemploPdfUrl('home'))->not->toBeNull()
        ->and($pdf->getAttribute('target'))->toBe('_blank')
        ->and($pdf->getAttribute('rel'))->toContain('noopener')
        ->and($xpath->query('.//svg[@aria-hidden="true"]', $pdf)->length)->toBe(1);

    $contatos = $xpath->query('//a[@aria-label="Falar com especialista no WhatsApp"]');
    expect($contatos->length)->toBe(4);
    foreach ($contatos as $contato) {
        expect($contato->getAttribute('href'))->toBe(config('support.comercial_whatsapp_url'))
            ->and($contato->getAttribute('target'))->toBe('_blank')
            ->and($contato->getAttribute('rel'))->toContain('noopener')
            ->and($xpath->query('.//svg[@aria-hidden="true"]', $contato)->length)->toBeGreaterThan(0);
    }
});

it('liga os cinco botões da ficha aos detalhes fechados e ao PDF de exemplo', function () {
    config(['app.ficha_indicacao' => 'servicos']);
    $xpath = homeInvestigacaoXpath($this->get('/')->assertOk()->getContent());
    $rede = $xpath->query('//section[@id="topo"]//figure[@data-rede]')->item(0);
    $botoes = $xpath->query('.//button[@data-rede-card]', $rede);
    $pdf = FichaFechamento::exemploPdfUrl('home');
    $linhas = [
        [
            'empresas', ['Empresas', 'Sócia da Alfa Logística', 'Receita Federal', 'Ativa'],
            ['CNPJ' => '00.000.000/0001-00', 'Cargo' => 'Sócia-administradora', 'Participação' => '50% do capital', 'Desde' => 'Março de 2018'],
            'Comprovante de inscrição (PDF)',
        ],
        [
            'imoveis', ['Imóveis', 'e mais 1', 'Apartamento em Moema, SP', 'Registro de Imóveis', 'Sem ônus'],
            ['Matrícula' => '45.210', 'Cartório' => '14º RI de São Paulo', 'Área' => '82 m²', 'Outro imóvel' => 'Casa em Atibaia, SP'],
            'Visualização da matrícula (PDF)',
        ],
        [
            'juridico', ['Processos', 'e mais 2', 'Execução de R$ 38.200,00', 'TJSP e TRF3', 'Em andamento'],
            ['Ação' => 'Execução de título', 'Vara' => '2ª Vara Cível de SP', 'Papel de Maria' => 'Executada', 'Outras' => '2 ações cíveis no TRF3'],
            'Consulta processual (PDF)',
        ],
        [
            'dividas', ['Protestos', 'R$ 4.380,00 em 2 títulos', 'Cartórios de protesto', 'Em aberto'],
            ['Títulos' => '2 duplicatas', 'Cartório' => '3º Tabelião de SP', 'Primeiro protesto' => 'Março de 2025', 'Credor' => 'Fornecedora Beta'],
            'Certidão de protesto (PDF)',
        ],
        [
            null, ['Nada consta', 'Dívida ativa', 'Sanções', 'Óbito', 'PGFN, CGU e Receita Federal'],
            ['Dívida ativa' => 'Nada consta na PGFN', 'Sanções' => 'Nada consta no CEIS e no CNEP', 'Óbito' => 'Sem registro', 'Consultado em' => '10/12/2026, 14:32'],
            'Certidões negativas (PDF)',
        ],
    ];

    expect($botoes->length)->toBe(count($linhas))
        ->and($xpath->query('//*[@data-convite-ficha="caso"]')->length)->toBe(1);
    foreach ($botoes as $i => $botao) {
        [$icone, $resumo, $campos, $comprovante] = $linhas[$i];
        $id = $botao->getAttribute('aria-controls');
        expect(homeInvestigacaoTexto($botao))->toContain(...$resumo)
            ->and($botao->getAttribute('type'))->toBe('button')
            ->and($botao->getAttribute('aria-expanded'))->toBe('false')
            ->and($id)->not->toBeEmpty()
            ->and($xpath->query('//*[@id="'.$id.'"]')->length)->toBe(1);
        if ($icone !== null) {
            expect($xpath->query('.//use[@href="#od-cat-'.$icone.'"]', $botao)->length)->toBe(1);
        }

        $detalhe = $xpath->query('.//*[@id="'.$id.'"][@hidden]', $rede)->item(0);
        expect($detalhe)->not->toBeNull()
            ->and(array_map(homeInvestigacaoTexto(...), iterator_to_array($xpath->query('.//dl//dt', $detalhe))))->toBe(array_keys($campos))
            ->and(array_map(homeInvestigacaoTexto(...), iterator_to_array($xpath->query('.//dl//dd', $detalhe))))->toBe(array_values($campos))
            ->and($xpath->query('.//*[@data-convite-ficha="caso"]', $detalhe)->length)->toBe($icone === 'imoveis' ? 1 : 0);

        $link = $xpath->query('.//a[@href="'.$pdf.'"]', $detalhe)->item(0);
        expect(homeInvestigacaoTexto($link))->toBe($comprovante)
            ->and($link->getAttribute('target'))->toBe('_blank')
            ->and($link->getAttribute('rel'))->toContain('noopener');
    }
});

it('mostra a marca oficial e seis resultados fictícios em cada um dos seis assuntos', function () {
    // Seletor no estilo stories (Felipe, 09/12/2026): 6 abas; cada painel com 6 a 9 etiquetas
    // (duas linhas) e um resultado de exemplo. Sem JS os seis painéis aparecem em sequência.
    $html = $this->get('/')->assertOk()->getContent();
    $xpath = homeInvestigacaoXpath($html);

    expect(homeInvestigacaoTexto($xpath->query('//section[@id="descobre"]//h2')->item(0)))->toBe('O que você descobre')
        ->and(homeInvestigacaoTexto($xpath->query('//section[@id="descobre"]//h2/following-sibling::p')->item(0)))->toBe('Escolha um assunto para ver um exemplo e explorar as fontes disponíveis.');

    $abas = $xpath->query('//section[@id="descobre"]//*[@role="tablist"]//button[@role="tab"]');
    expect(array_map(homeInvestigacaoTexto(...), iterator_to_array($abas)))
        ->toBe(['Pessoas', 'Empresas', 'Imóveis', 'Jurídico', 'Dívidas e restrições', 'Veículos']);

    $ids = ['cat-pessoas', 'cat-empresas', 'cat-imoveis', 'cat-juridico', 'cat-dividas', 'cat-veiculos'];
    $achados = ['2 matrículas', '3 sócios', 'Alienação fiduciária', '3 ações cíveis', '2 títulos', 'Bloqueada'];
    $paineis = $xpath->query('//section[@id="descobre"]//*[@data-descobre-paineis]/*[@role="tabpanel"]');
    expect(array_map(fn ($painel) => $painel->getAttribute('id'), iterator_to_array($paineis)))->toBe($ids);
    foreach ($ids as $k => $id) {
        $aba = $abas->item($k);
        $painel = $xpath->query('//section[@id="descobre"]//*[@role="tabpanel"][@id="'.$id.'"]')->item(0);
        expect($xpath->query('//symbol[@id="od-'.$id.'"]')->length)->toBe(1)
            ->and($xpath->query('.//use', $aba)->item(0)?->getAttribute('href'))->toBe('#od-'.$id)
            ->and($xpath->query('.//use', $painel)->item(0)?->getAttribute('href'))->toBe('#od-'.$id);
        expect($painel)->not->toBeNull()
            ->and($aba->getAttribute('aria-controls'))->toBe($id)
            ->and($aba->getAttribute('aria-selected'))->toBe($k === 0 ? 'true' : 'false')
            ->and($painel->hasAttribute('data-inativo'))->toBe($k !== 0);
        $chips = $xpath->query('.//ul[contains(@class, "descobre__chips")]/li', $painel);
        expect($chips->length)->toBeGreaterThanOrEqual(6)->toBeLessThanOrEqual(9);
        $exemplo = $xpath->query('.//*[@data-descobre-exemplo]', $painel)->item(0);
        expect(homeInvestigacaoTexto($exemplo))->toContain('OficialData', 'Exemplo fictício', $achados[$k])
            ->and($xpath->query('.//div[@class="descobre__marca"]//img', $exemplo)->item(0)?->getAttribute('src'))->toBe(asset('binary_files/logo/oficialdata-symbol-white.png'))
            ->and($xpath->query('.//*[@data-descobre-linha and not(@hidden)]', $exemplo)->length)->toBe(6)
            ->and($xpath->query('.//*[@data-descobre-linha-extra]', $exemplo)->length)->toBe(0)
            ->and($xpath->query('.//button[@data-abrir="modal-catalogo"][@data-cat-abrir-assunto]', $painel)->length)->toBe(1);
    }

    $veiculo = homeInvestigacaoTexto($xpath->query('//*[@id="cat-veiculos"]')->item(0));
    expect($veiculo)->toContain('Proprietária', 'Último CRV', 'A consulta por placa exige liberação da conta.')
        ->not->toContain('Tabela FIPE', 'Gravame');

    $dividas = array_map(homeInvestigacaoTexto(...), iterator_to_array($xpath->query('//*[@id="cat-dividas"]//ul[contains(@class, "descobre__chips")]/li')));
    expect($dividas)->toContain('Protestos', 'Dívida ativa da União', 'CADIN', 'Sanções');
    expect($xpath->query('//*[@id="cat-imoveis"]//a[@href="'.route('solucoes.ferramenta', ['ferramenta' => 'imoveis']).'"]')->length)->toBe(1)
        ->and($xpath->query('//section[@id="descobre"]//button[@type="button"][@data-abrir="modal-catalogo"][@aria-controls="modal-catalogo"][@aria-haspopup="dialog"][not(@data-cat-abrir-assunto)][normalize-space(.)="Ver catálogo de consultas"]')->length)->toBe(1)
        ->and($html)->not->toContain('529.982.247-25');
});

it('esconde o item cuja fonte saiu do catálogo', function () {
    // O catálogo público é lido do cache (ResumoFontesPublicas::CACHE_KEY + '_cards'); semear o
    // cache sem `ceis` é o mesmo que a fonte sair do catálogo.
    $semCeis = array_values(array_filter(
        ResumoFontesPublicas::catalogoPublico(),
        fn (array $fonte) => $fonte['chave'] !== 'ceis',
    ));
    \Illuminate\Support\Facades\Cache::put('landing_resumo_fontes_v4_cards', $semCeis, 900);

    $xpath = homeInvestigacaoXpath($this->get('/')->assertOk()->getContent());
    $chips = $xpath->query('//*[@id="cat-dividas"]//ul[contains(@class, "descobre__chips")]/li');
    expect($chips->length)->toBe(7)
        ->and(array_map(homeInvestigacaoTexto(...), iterator_to_array($chips)))->not->toContain('Sanções');
});

it('leva a consulta grátis de CNPJ por um link no topo, sem faixa de busca', function () {
    // Felipe, 09/12/2026: a faixa "Faça uma consulta agora" saiu da home. O CNPJ grátis traz 44% dos
    // cadastros, mas pelo Google direto em /consulta/{cnpj}; na home basta o link.
    $xpath = homeInvestigacaoXpath($this->get('/')->assertOk()->getContent());

    expect($xpath->query('//section[@id="consulta-agora"]')->length)->toBe(0)
        ->and($xpath->query('//*[@data-home-live]//form[@data-busca]')->length)->toBe(0)
        ->and($xpath->query('//*[@data-exemplo]')->length)->toBe(0)
        ->and($xpath->query('//*[@id="ferramentas"]')->length)->toBe(0)
        ->and($xpath->query('//section[@id="topo"]//a[@href="'.route('consulta').'"][contains(normalize-space(.), "CNPJ grátis, sem cadastro")]')->length)->toBe(1);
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

    expect(homeInvestigacaoTexto($xpath->query('//section[@id="descobre"]')->item(0)))->not->toContain('com preço');
});

it('mantém o preço por consulta no catálogo das outras páginas', function () {
    $xpath = homeInvestigacaoXpath($this->get('/precos')->assertOk()->getContent());

    expect($xpath->query('//dialog[@id="modal-catalogo"]//*[contains(@class, "od-cat-card__preco")][contains(., "R$")]')->length)->toBeGreaterThan(0);
});

it('omite valores a receber só na vitrine e preserva a consulta no catálogo público', function () {
    expect(array_column(ResumoFontesPublicas::catalogoPublico(), 'chave'))->toContain('bcb_valores_receber')
        ->and(array_column(ResumoFontesPublicas::catalogoComDestaques(), 'chave'))->not->toContain('bcb_valores_receber');
});

it('distingue os produtos processuais e vincula cada opção a um exemplo fictício', function () {
    $xpath = homeInvestigacaoXpath($this->get('/')->assertOk()->getContent());
    $secao = $xpath->query('//section[@id="processos"]')->item(0);
    $opcoes = $xpath->query('.//input[@type="radio" and @name="produto-processual"]', $secao);
    $exemplos = [
        'busca' => ['Busca processual', 'Maria A. Souza', '3 ações cíveis'],
        'acompanhamento' => ['Acompanhamento', '1 novo ato', 'Intimação publicada'],
        'vigilancia' => ['Vigilância de partes', '1 nova ação', 'Alfa Logística'],
        'oab' => ['Publicações por OAB', 'OAB/SP', 'Diário de Justiça Eletrônico Nacional'],
        'agenda' => ['Agenda de prazos', 'Início de prazo', 'A data de início não indica o vencimento do prazo.'],
    ];
    expect($opcoes->length)->toBe(count($exemplos))
        ->and($xpath->query('.//a', $secao)->item(0)?->getAttribute('href'))->toBe(route('publico', ['publico' => 'advocacia']))
        ->and($xpath->query('.//form', $secao)->length)->toBe(0);
    foreach ($opcoes as $opcao) {
        $id = $opcao->getAttribute('value');
        [$nome, $achado, $detalhe] = $exemplos[$id];
        $painel = $xpath->query('.//*[@id="produto-'.$id.'"]', $secao)->item(0);
        expect($opcao->getAttribute('aria-label'))->toBe($nome)
            ->and($opcao->getAttribute('aria-controls'))->toBe('produto-'.$id)
            ->and($opcao->hasAttribute('checked'))->toBe($id === 'busca')
            ->and($xpath->query('.//ol/li', $painel)->length)->toBe(3)
            ->and(homeInvestigacaoTexto($painel))->toContain('OficialData', 'Dados fictícios', $achado, $detalhe);
    }
});

it('explica em três passos e fala com quatro públicos', function () {
    $xpath = homeInvestigacaoXpath($this->get('/')->assertOk()->getContent());

    $passos = array_map(homeInvestigacaoTexto(...), iterator_to_array($xpath->query('//section[@id="como-funciona"]//ol/li//h3')));
    expect($passos)->toBe(['Informe o documento', 'Escolha as consultas', 'Confira os achados']);

    $abas = $xpath->query('//section[@id="como-funciona"]//*[@role="tablist"]/*[@role="tab"]');
    expect(array_map(homeInvestigacaoTexto(...), iterator_to_array($abas)))->toBe(['1 Informe', '2 Escolha', '3 Confira']);
    $telas = $xpath->query('//section[@id="como-funciona"]//li/div[@role="group"]');
    expect($telas->length)->toBe(3)
        ->and(homeInvestigacaoTexto($telas->item(0)))->toContain('Maria A. Souza', 'CPF', '000.000.000-00')
        ->and(homeInvestigacaoTexto($telas->item(1)))->toContain('Empresas', 'Imóveis', 'Processos')
        ->not->toContain('de graça', 'R$ 0,00')
        ->and(homeInvestigacaoTexto($telas->item(2)))->toContain('Sócia da Alfa Logística', 'Receita Federal', '2 imóveis', 'Registro de Imóveis', '3 ações cíveis', 'TJSP e TRF3')
        ->and(homeInvestigacaoTexto($xpath->query('//section[@id="como-funciona"]')->item(0)))->toContain('preço antes de confirmar')
        ->and($xpath->query('//section[@id="como-funciona"]//a[@href="#topo"]')->length)->toBe(1)
        ->and(homeInvestigacaoTexto($xpath->query('//section[@id="como-funciona"]//a[@href="#topo"]')->item(0)))->toBe('Explorar a ficha de Maria ↑');
    foreach ($telas as $tela) {
        expect($tela->getAttribute('aria-label'))->not->toBeEmpty()
            ->and($xpath->query('.//*[contains(@class, "cf-marca")]//img', $tela)->item(0)?->getAttribute('src'))->toBe(asset('binary_files/logo/oficialdata-symbol-white.png'));
    }
    foreach ($abas as $aba) {
        $id = $aba->getAttribute('aria-controls');
        expect($xpath->query('//section[@id="como-funciona"]//ol/li[@id="'.$id.'"][not(@hidden)]')->length)->toBe(1);
    }

    // Depois dos exemplos, a faixa liga cada público à sua página.
    $descobre = $xpath->query('//section[@id="descobre"]')->item(0);
    $faixa = $xpath->query('//*[@id="para-quem"][@data-faixa-publicos]')->item(0);
    expect($faixa)->not->toBeNull()
        ->and($faixa->nodeName)->not->toBe('section')
        ->and($xpath->query('following-sibling::*[1][@id="para-quem"]', $descobre)->length)->toBe(1)
        ->and(homeInvestigacaoTexto($faixa))->toContain('Feita para quem precisa decidir');
    // Letreiro (09/12/2026): oito públicos, sem contabilidade (Felipe desvinculou o contador da vitrine).
    // A segunda cópia da lista existe só para o loop e fica fora do leitor de tela e do Tab.
    $links = $xpath->query('.//*[@data-faixa-lista][not(@aria-hidden)]//a[@data-publico]', $faixa);
    $home = route('home');
    $esperado = [
        ['Advocacia', route('publico', ['publico' => 'advocacia'])],
        ['Imobiliárias', route('publico', ['publico' => 'imobiliarias'])],
        ['Crédito e cobrança', route('publico', ['publico' => 'credito-e-cobranca'])],
        ['Bancos e fintechs', route('publico', ['publico' => 'credito-e-cobranca'])],
        ['Empresas e consultorias', route('publico', ['publico' => 'empresas'])],
        ['Mercado automotivo', $home.'#cat-veiculos'],
        ['Construtoras', route('publico', ['publico' => 'imobiliarias'])],
        ['Licitações', route('publico', ['publico' => 'empresas'])],
    ];
    expect(array_map(fn ($a) => [homeInvestigacaoTexto($xpath->query('.//*[@data-publico-rotulo-desktop]', $a)->item(0) ?? $a), $a->getAttribute('href')], iterator_to_array($links)))->toBe($esperado);
    foreach ($xpath->query('.//*[@data-faixa-lista][@aria-hidden="true"]//a', $faixa) as $copia) {
        expect($copia->getAttribute('tabindex'))->toBe('-1');
    }
    expect(homeInvestigacaoTexto($faixa))->not->toContain('contador', 'Contabilidade')
        ->and($xpath->query('.//a[contains(@href, "contadores")]', $faixa)->length)->toBe(0)
        ->and($xpath->query('//section[@id="para-quem"]')->length)->toBe(0)
        ->and($xpath->query('//li[@class="publico"]')->length)->toBe(0);
});

it('mantém os quatro públicos principais e exibe os logos oficiais logo após a abertura', function () {
    $xpath = homeInvestigacaoXpath($this->get('/')->assertOk()->getContent());
    $principais = $xpath->query('//*[@id="para-quem"]//li[@data-publico-principal]');
    expect(array_map(
        fn ($li) => homeInvestigacaoTexto($xpath->query('.//*[@data-publico-rotulo-celular]', $li)->item(0) ?? $li),
        iterator_to_array($principais),
    ))->toBe(['Advocacia', 'Imobiliárias', 'Crédito e cobrança', 'Empresas']);

    $faixa = $xpath->query('//*[@id="topo"]/following-sibling::*[1][@data-fontes-oficiais]')->item(0);
    expect($faixa)->not->toBeNull()
        ->and(homeInvestigacaoTexto($faixa))->toContain('Direto da fonte oficial')
        ->and($xpath->query('.//img[string-length(normalize-space(@alt)) > 0]', $faixa)->length)->toBeGreaterThanOrEqual(6);
});

it('mostra a API, ilustra as dúvidas e repete as ações do topo no fim da página', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $xpath = homeInvestigacaoXpath($html);

    $api = $xpath->query('//section[@id="api"]')->item(0);
    expect(homeInvestigacaoTexto($api))->toContain('Leve as consultas para o seu sistema.', 'cnd-estadual-sp')
        ->and($xpath->query('.//a[@href="'.route('apis').'"]', $api)->length)->toBe(1)
        ->and($xpath->query('.//a[@href="'.\App\Support\Marca::urlApi('/docs').'"][@target="_blank"][@rel="noopener"]', $api)->length)->toBe(1);
    $codigo = $xpath->query('.//*[@data-api-codigo]//code/span', $api);
    expect($codigo->length)->toBe(6);
    foreach ($codigo as $linha) {
        expect(mb_strlen($linha->textContent))->toBeLessThanOrEqual(34);
    }

    $perguntas = array_map(homeInvestigacaoTexto(...), iterator_to_array($xpath->query('//section[@id="duvidas"]//details/summary')));
    expect($perguntas)->toBe([
        'Preciso ser advogado para usar?',
        'Como eu pago?',
        'De onde vêm os dados?',
        'Posso consultar qualquer pessoa?',
        'Tem API?',
        'Posso testar o plano '.\App\Support\TrialOferta::plano().'?',
    ]);

    $duvidas = $xpath->query('//section[@id="duvidas"]')->item(0);
    expect($xpath->query('.//details[@open]', $duvidas)->length)->toBe(1)
        ->and($xpath->query('.//details[1][@open]//a', $duvidas)->length)->toBe(3)
        ->and($xpath->query('.//summary/svg[@aria-hidden="true"]', $duvidas)->length)->toBe(6)
        ->and($xpath->query('.//details//img', $duvidas)->length)->toBe(3)
        ->and($xpath->query('.//a[@href="#planos"]', $duvidas)->length)->toBe(1)
        ->and($xpath->query('.//a[@href="'.route('apis').'"]', $duvidas)->length)->toBe(1);

    expect($html)->not->toContain('O que ainda está em desenvolvimento?');

    $banner = $xpath->query('following-sibling::*[1][@data-cta-final]', $duvidas)->item(0);
    expect(homeInvestigacaoTexto($banner))->toContain('Conta grátis, sem cartão.', 'Veja o preço antes de consultar.')
        ->and($xpath->query('.//svg[@aria-hidden="true"]//image', $banner)->item(0)?->getAttribute('href'))->toBe(asset('binary_files/logo/oficialdata-symbol-white.png'));

    $convite = $xpath->query('.//a', $banner);
    expect(array_map(fn ($a) => [homeInvestigacaoTexto($a), $a->getAttribute('href')], iterator_to_array($convite)))->toBe([
        ['Iniciar investigação', route('signup')],
        ['Falar com especialista', config('support.comercial_whatsapp_url')],
    ]);
});

it('mantém o fechamento normal e o PDF de cada público', function (string $publico) {
    $xpath = homeInvestigacaoXpath($this->get('/'.$publico)->assertOk()->getContent());
    $fechos = $xpath->query('//section[@id="fechamento"][@data-fechamento][@tabindex="-1"]');
    expect($fechos->length)->toBe(1);
    $fecho = $fechos->item(0);
    $ficha = FichaFechamento::para($publico);
    expect(homeInvestigacaoTexto($xpath->query('.//*[@data-fecho-ficha]', $fecho)->item(0)))->toContain($ficha['nome'], $ficha['nada'])
        ->and($xpath->query('.//*[@data-fecho-linha]', $fecho)->length)->toBe(8)
        ->and($xpath->query('.//*[@data-rede-card]', $fecho)->length)->toBe(0)
        ->and(homeInvestigacaoTexto($xpath->query('.//*[contains(@class, "fecho__garantias")]', $fecho)->item(0)))
        ->toBe('Sem cartão Conta grátis Fonte indicada em cada resultado');

    $pdf = $xpath->query('.//a[normalize-space(.)="Ver exemplo do PDF"]', $fecho)->item(0);
    expect($pdf?->getAttribute('href'))->toBe($ficha['pdf'])->not->toBeNull()
        ->and($pdf->getAttribute('target'))->toBe('_blank')
        ->and($pdf->getAttribute('rel'))->toContain('noopener');
})->with(['advocacia', 'imobiliarias', 'credito-e-cobranca', 'empresas']);

it('anuncia investigação no título e no menu', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $xpath = homeInvestigacaoXpath($html);

    expect(homeInvestigacaoTexto($xpath->query('//title')->item(0)))->toContain('Investigação de pessoas, empresas e imóveis');

    // Menu "Para quem" (09/12/2026): as quatro páginas por público; as categorias ficam no seletor da home.
    $menu = $xpath->query('//details[@id="solutions-menu"]')->item(0);
    expect(homeInvestigacaoTexto($menu))->toContain('Para quem')->not->toContain('O que consultar', 'contadores');
    $publicos = array_map(
        fn ($a) => $a->getAttribute('href'),
        iterator_to_array($xpath->query('.//*[@data-menu-para-quem]//a', $menu)),
    );
    expect($publicos)->toBe(array_map(fn ($s) => route('publico', ['publico' => $s]), \App\Support\Landing\PaginasPublico::SLUGS));
});

it('para o card da categoria abaixo do cabeçalho fixo ao vir do menu', function () {
    // O menu leva a /#cat-*; sem margem de rolagem o título do card some sob o cabeçalho (72 px).
    $css = file_get_contents(public_path('css/home-topo.css'));
    expect($css)->toMatch('/\.descobre__painel\s*\{[^}]*scroll-margin-top:\s*(8[0-9]|9[0-9]|1[0-9]{2})px/');
});

it('filtra o catálogo por assunto e os botões do seletor abrem o catálogo já filtrado', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $xpath = homeInvestigacaoXpath($html);
    $contagens = \App\Support\Landing\AssuntosCatalogo::contagens(ResumoFontesPublicas::catalogoComDestaques());

    $modal = $xpath->query('//dialog[@id="modal-catalogo"]')->item(0);
    $pilulas = $xpath->query('.//button[@data-cat-assunto]', $modal);
    expect(array_map(fn ($b) => $b->getAttribute('data-cat-assunto'), iterator_to_array($pilulas)))
        ->toBe(['', 'pessoas', 'empresas', 'imoveis', 'veiculos', 'juridico', 'dividas'])
        ->and($xpath->query('.//*[@data-cat-filtro]', $modal)->length)->toBe(0);
    foreach ($pilulas as $pilula) {
        $assunto = $pilula->getAttribute('data-cat-assunto');
        if ($assunto !== '') {
            expect(homeInvestigacaoTexto($xpath->query('.//span', $pilula)->item(0)))->toBe((string) $contagens[$assunto]);
        }
    }

    $matricula = $xpath->query('.//a[contains(@class, "od-cat-card")][contains(@href, "fonte=registradores_matricula")]', $modal)->item(0);
    expect(explode(' ', $matricula->getAttribute('data-assunto')))->toContain('imoveis');

    $mapa = ['cat-pessoas' => 'pessoas', 'cat-empresas' => 'empresas', 'cat-imoveis' => 'imoveis', 'cat-veiculos' => 'veiculos', 'cat-juridico' => 'juridico', 'cat-dividas' => 'dividas'];
    foreach ($mapa as $painel => $assunto) {
        $botao = $xpath->query('//*[@id="'.$painel.'"]//button[@data-abrir="modal-catalogo"]')->item(0);
        expect($botao->getAttribute('data-cat-abrir-assunto'))->toBe($assunto)
            ->and(homeInvestigacaoTexto($botao))->toContain($contagens[$assunto] === 1 ? 'Ver 1 consulta' : 'Ver as '.$contagens[$assunto].' consultas');
    }
});

it('mostra o cartão do catálogo no padrão da plataforma', function () {
    $xpath = homeInvestigacaoXpath($this->get('/')->assertOk()->getContent());
    $card = $xpath->query('//dialog[@id="modal-catalogo"]//a[contains(@class, "od-cat-card")][contains(@href, "fonte=registradores_matricula")]')->item(0);

    expect($xpath->query('.//*[contains(@class, "od-cat-card__marca")]', $card)->length)->toBe(1)
        ->and(homeInvestigacaoTexto($xpath->query('.//*[contains(@class, "od-cat-card__categoria")]', $card)->item(0)))->toBe('Registro de imóveis')
        ->and($xpath->query('.//h3[contains(@class, "od-cat-card__nome")]', $card)->length)->toBe(1)
        ->and($xpath->query('.//p[contains(@class, "od-cat-card__desc")]', $card)->length)->toBe(1)
        ->and($xpath->query('.//*[contains(@class, "od-cat-card__docs")]', $card)->length)->toBe(1);
});

it('entrega a barra fixa oculta até o JavaScript verificar a rolagem', function () {
    $xpath = homeInvestigacaoXpath($this->get('/')->assertOk()->getContent());
    $barra = $xpath->query('//*[@data-barra-fixa][@hidden]')->item(0);

    expect($barra)->not->toBeNull()
        ->and($xpath->query('.//a[normalize-space(.)="Iniciar investigação"]', $barra)->item(0)?->getAttribute('href'))->toBe(route('signup'))
        ->and($xpath->query('.//a[@aria-label="Falar com especialista no WhatsApp"]', $barra)->item(0)?->getAttribute('href'))->toBe(config('support.comercial_whatsapp_url'));
});

it('não usa repeat() no atalho grid-template com áreas, que o navegador descarta inteiro', function () {
    // PR #356: `grid-template: "texto codigo" ... / repeat(2, ...)` era ignorado e a seção da API
    // empilhava os blocos uns sobre os outros a partir de 700 px.
    foreach (['home-topo', 'home-ao-vivo', 'home-planos', 'publico'] as $arquivo) {
        $css = file_get_contents(public_path("css/{$arquivo}.css"));
        preg_match_all('/grid-template\s*:[^;]*;/', $css, $declaracoes);
        foreach ($declaracoes[0] as $declaracao) {
            if (str_contains($declaracao, '"')) {
                expect($declaracao)->not->toContain('repeat(');
            }
        }
    }
});
