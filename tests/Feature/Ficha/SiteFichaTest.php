<?php

use App\Models\User;
use App\Services\Consultas\Cartorio\EmolumentosOnr;
use App\Services\Relatorios\ComposicaoBens;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\DocumentosFichaPagina;
use App\Support\Ficha\EscolhaFicha;
use App\Support\Ficha\MarcaFicha;
use App\Support\Ficha\OrgaosFicha;
use App\Support\Ficha\PaginaFicha;
use App\Support\Ficha\PrecosVitrine;
use App\Support\Ficha\ProdutosFicha;
use App\Support\Ficha\TopoFicha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const FICHA_HOST = 'https://fichadoimovel.com.br';

/** As consultas de pessoa à venda nos 27 estados: no ambiente de teste a API não publica preço para elas. */
function fichaPessoaTodasAVenda(): void
{
    config(['app.ficha_endereco_recente' => 'todos']);
    $ufs = array_fill_keys(array_keys(App\Support\Ficha\CoberturaFicha::GRADE), ['PF' => 4.9, 'PJ' => 4.9]);
    app()->instance('ficha.consultas_pessoa', array_fill_keys(DocumentosFichaPagina::GRUPOS['Consultas da pessoa'], $ufs));
}

/** O que o visitante vê: as de localizar pessoa só aparecem para conta liberada (LocalizarPessoaFichaTest). */
function fichaAbertas(): array
{
    return array_values(array_filter(DocumentosFicha::todos(), fn (array $d) => ! App\Services\Api\DocumentosPessoaApi::exigeLiberacao($d['slug'])));
}

it('início: marca, topo, escolha de ficha, consultas, como funciona, diferenciais, planos e dúvidas', function () {
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'todos']);
    $r = $this->get(FICHA_HOST.'/')->assertOk()
        ->assertSeeTextInOrder(['Antes de captar, vender ou alugar,', 'puxe a ficha', 'Puxar uma ficha', 'Ver como funciona',
            'Feito para', 'Quem fecha negócio de imóvel.',
            'O que você vai fazer?', 'Vou comprar ou vender', 'Vou captar um imóvel', 'Vou alugar',
            'Precisa só de um documento?', 'Da matrícula ao PDF, em 3 passos.', 'Em breve: peça pela foto no WhatsApp',
            'Imóvel e pessoas no mesmo pedido.', 'Perguntas frequentes', 'Antes da chave,', 'Conta grátis'])
        ->assertSee('Ficha do Imóvel')->assertSee('Um produto OficialData')
        ->assertSee('href="'.FICHA_HOST.'/criar-conta"', false)
        ->assertSee('href="#fichas">Puxar uma ficha', false)->assertDontSeeText('Começar grátis')
        ->assertSee('<link rel="canonical" href="https://fichadoimovel.com.br/">', false)
        ->assertSee('<meta name="robots" content="noindex,nofollow">', false)
        ->assertDontSeeText('Clearance')->assertDontSeeText('EFD')->assertDontSee('Aivra');
    foreach (ProdutosFicha::todos() as $p) {
        $r->assertSee($p['nome']);
    }
    $html = $r->getContent();
    expect(Str::between($html, '<header class="fi-topo">', '</header>'))->not->toContain('Um produto OficialData');
    expect($html)->not->toContain('—')->not->toContain('score')->not->toContain('fichas grátis')
        ->and(substr_count($html, 'class="rl-card"'))->toBe(count(ProdutosFicha::todos()))
        ->and($html)->toContain('js/ficha-miniaturas.js', 'class="rl-card__confere"', 'class="rl-card__orgaos"')->not->toContain('data-relatorio ')
        ->and(preg_replace('#<section[^>]*id="planos".*?</section>#s', '', $html))->not->toContain('R$');
});

it('o nome da página é o do controlador, não o de um laço da view', function () {
    // Laço com `$titulo` na view vazava para o layout: o início virou "Protestos" e cada ficha, o último passo do exemplo.
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'todos', 'app.ficha_kit_escritura' => 'todos', 'app.ficha_vigia' => 'todos']);
    fichaPessoaTodasAVenda();
    $esperado = ['/' => MarcaFicha::NOME.': o imóvel e quem assina, conferidos antes do negócio'];
    foreach (ProdutosFicha::todos() as $p) {
        $esperado['/produtos/'.$p['slug']] = $p['nome'].' | '.MarcaFicha::NOME;
    }
    foreach (array_merge(...array_values(DocumentosFichaPagina::GRUPOS)) as $slug) {
        if (($d = DocumentosFicha::buscar($slug)) && in_array($d, fichaAbertas(), true)) {
            $esperado['/documentos/'.$slug] = $d['nome'].' | '.MarcaFicha::NOME;
        }
    }
    foreach ($esperado as $url => $titulo) {
        $this->get(FICHA_HOST.$url)->assertOk()
            ->assertSee('<title>'.e($titulo).'</title>', false)
            ->assertSee('<meta property="og:title" content="'.e($titulo).'">', false)
            ->assertSee('<meta property="og:image:alt" content="'.e(MarcaFicha::NOME.': '.MarcaFicha::CHAMADA).'">', false);
    }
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
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'admin']);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $this->get(FICHA_HOST.'/')->assertOk()
        ->assertSeeTextInOrder(['Antes de captar, vender ou alugar,', 'O que você vai fazer?', 'Precisa só de um documento?', 'Pesquisa qualificada', 'Certidão de IPTU', 'Da matrícula ao PDF', 'Receba mais crédito do que paga.'])
        ->assertDontSee('@include', false)
        ->assertSee('id="planos"', false)
        ->assertSeeInOrder(['>Essencial<', 'R$ 99', 'R$ 129', '10% de desconto', '1 usuário',
            '>Corretor<', 'R$ 149', 'Crédito mensal total', 'R$ 199', '15% de desconto', '>Imobiliária<', 'R$ 349', 'R$ 499', '20% de desconto', '3 usuários',
            '>Empresarial<', 'R$ 799', 'R$ 1.199', '25% de desconto', '10 usuários'], false)
        ->assertSee('href="'.FICHA_HOST.'/planos?plano=ficha_corretor"', false)
        ->assertSeeTextInOrder(['Receba mais crédito do que paga.', 'Sem fidelidade', 'O que sobrar vale até o fim do próximo ciclo.', 'Emolumentos do cartório à parte.']);

    config(['app.ficha_compra' => false]);
    $this->get(FICHA_HOST.'/')->assertOk()->assertDontSee('id="planos"', false)->assertDontSee('R$ 799')
        ->assertSee('Os pedidos ainda não estão abertos')
        ->assertDontSeeText('Puxar uma ficha');
});

it('o menu leva às seções do início, em qualquer página, sem as páginas de planos e de consultas', function () {
    config(['app.ficha_compra' => true]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    foreach (['/', '/produtos/posso-comprar', '/documentos/matricula'] as $url) {
        $html = $this->get(FICHA_HOST.$url)->assertOk()
            ->assertSeeInOrder(['href="'.FICHA_HOST.'/#fichas"', 'href="'.FICHA_HOST.'/#documentos"', 'href="'.FICHA_HOST.'/#como"', 'href="'.FICHA_HOST.'/#planos"'], false)
            ->getContent();
        expect($html)->not->toContain('href="'.FICHA_HOST.'/certidoes"')->not->toContain('href="'.FICHA_HOST.'/planos"');
    }
    $this->get(FICHA_HOST.'/')->assertSee('id="fichas"', false)->assertSee('id="como"', false)->assertSee('id="planos"', false)->assertSee('id="documentos"', false);
});

it('as antigas páginas de consultas e de planos levam à seção do início', function () {
    config(['app.ficha_compra' => true]);
    $this->get(FICHA_HOST.'/certidoes')->assertRedirect(FICHA_HOST.'/#documentos')->assertStatus(301);
    $this->get(FICHA_HOST.'/planos')->assertRedirect(FICHA_HOST.'/#planos');
    // O passo de assinar (botão "Assinar") continua.
    $this->get(FICHA_HOST.'/planos?plano=ficha_corretor')->assertOk();
});

it('consultas avulsas no início: 4 grupos, cada uma leva à sua página, sem preço', function () {
    config(['app.ficha_compra' => true]);
    fichaPessoaTodasAVenda();
    $r = $this->get(FICHA_HOST.'/')->assertOk()
        ->assertSeeTextInOrder(['Matrícula e certidões', 'Pesquisas de imóveis', 'Registro, monitor e IPTU', 'Consultas da pessoa']);
    foreach (fichaAbertas() as $d) {
        $r->assertSee('href="'.FICHA_HOST.'/documentos/'.$d['slug'].'"', false);
    }
    foreach (App\Services\Api\DocumentosPessoaApi::COM_LIBERACAO as $slug) {
        $r->assertDontSee('/documentos/'.$slug.'"', false);
    }
});

it('produto que o motor ainda não entrega aparece como em breve', function () {
    $this->get(FICHA_HOST.'/produtos/vigia-ate-a-escritura')->assertOk()->assertSee('Esta ficha ainda não pode ser pedida');
    $this->get(FICHA_HOST.'/produtos/posso-comprar')->assertOk()->assertDontSee('Esta ficha ainda não pode ser pedida');
});

it('indexa quando o lançamento liga', function () {
    config(['app.ficha_indexar' => true]);

    $this->get(FICHA_HOST.'/')->assertSee('<meta name="robots" content="index,follow">', false);
});

it('a home da OficialData segue igual', function () {
    // Desde 20/12/2026 ela convida para a Ficha (`x-convite-ficha`), mas não serve o site da Ficha.
    $this->get('https://oficialdata.com.br/')->assertOk()
        ->assertDontSee('id="fichas"', false)->assertDontSee('id="documentos"', false);
});

it('carrega CSS, fonte e tema do próprio host, mesmo com ASSET_URL da OficialData', function () {
    config(['app.asset_url' => 'https://oficialdata.com.br']);
    app()->forgetInstance('url');

    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();

    expect($html)->toContain('href="https://fichadoimovel.com.br/css/ficha.css?v=')
        ->toContain('href="https://fichadoimovel.com.br/css/fonts/Manrope-latin.woff2?v=1"')
        ->not->toContain('oficialdata.com.br/css/')
        ->not->toContain('oficialdata.com.br/js/');
});

it('as telas de conta mostram a ficha desenhada no lado escuro, sem imagem', function () {
    config(['app.ficha_compra' => true]);
    $folha = TopoFicha::folhaSemTrava();

    foreach (['/entrar', '/criar-conta'] as $tela) {
        $html = $this->get(FICHA_HOST.$tela)->assertOk()
            ->assertSee('Seus pedidos e suas fichas, num lugar só.')
            ->assertDontSee('Exemplo da lista de pedidos')
            ->getContent();
        preg_match('#<aside class="fi-tela__lado">.*?</aside>#s', $html, $lado);
        expect($lado[0])->toContain('class="fi-pilha" aria-hidden="true"')
            ->toContain($folha['titulo'])->toContain($folha['meta'])->toContain('Sem trava')->toContain('PDF pronto')
            ->not->toContain('<img');
    }
});

it('as imagens do início levam a versão do arquivo no endereço, porque o servidor guarda imagem por 1 ano', function () {
    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();

    foreach (array_column(TopoFicha::publicos(), 'imagem') as $imagem) {
        $arquivo = 'images/ficha/publicos/'.$imagem.'.webp';
        expect($html)->toContain('src="'.FICHA_HOST.'/'.$arquivo.'?v='.filemtime(public_path($arquivo)).'"');
    }
});

it('usa ícone próprio, e não o favicon da OficialData', function () {
    // O símbolo do logo: "fi" com o telhado no quadrado limão.
    $this->get(FICHA_HOST.'/')->assertSee('<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,', false)
        ->assertSee("fill='%23E2EC6E'", false);
});

it('a marca é o logo em vetor no topo, no rodapé e nas telas de conta, com o slogan no rodapé', function () {
    config(['app.ficha_compra' => true]);
    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();

    expect(substr_count($html, '<svg class="fi-logo"'))->toBe(2)
        ->and($html)->toContain('aria-label="Ficha do Imóvel"')->toContain(App\Support\Ficha\MarcaFicha::LEMA)
        ->not->toContain('fi-marca__nome');

    foreach (['/entrar', '/criar-conta', '/senha'] as $url) {
        // Lado escuro (computador) e topo do celular.
        expect(substr_count($this->get(FICHA_HOST.$url)->assertOk()->getContent(), '<svg class="fi-logo"'))->toBe(2);
    }
});

it('o link compartilhado no WhatsApp e no X mostra o banner da Ficha', function () {
    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();

    expect($html)->toContain('<meta property="og:image" content="https://fichadoimovel.com.br/images/ficha/compartilhar.png?v=')
        ->toContain('<meta property="og:image:width" content="1200">')
        ->toContain('<meta property="og:image:height" content="630">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">');

    $arquivo = public_path('images/ficha/compartilhar.png');
    [$largura, $altura] = getimagesize($arquivo);
    // Acima de ~300 KB o WhatsApp pode deixar de mostrar a prévia.
    expect([$largura, $altura])->toBe([1200, 630])->and(filesize($arquivo))->toBeLessThan(300 * 1024);
});

it('link antigo com ?ficha= leva à ficha escolhida e ignora o que não existe', function () {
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
    expect($html)->toContain(FICHA_HOST.'/#planos"')->toContain(FICHA_HOST.'/entrar"');
});

it('com a venda ligada, escolher a ficha e o estado no início leva direto ao pedido', function () {
    config(['app.ficha_compra' => true]);
    $this->get(FICHA_HOST.'/?ficha=posso-comprar&uf=MS')->assertRedirect(FICHA_HOST.'/produtos/posso-comprar/pedir?uf=MS');
    $this->get(FICHA_HOST.'/?ficha=posso-comprar&uf=XX')->assertRedirect(FICHA_HOST.'/produtos/posso-comprar');
    $this->get(FICHA_HOST.'/?ficha=posso-comprar&uf[]=MS')->assertRedirect(FICHA_HOST.'/produtos/posso-comprar');

    config(['app.ficha_compra' => false]);
    $this->get(FICHA_HOST.'/?ficha=posso-comprar&uf=MS')->assertRedirect(FICHA_HOST.'/produtos/posso-comprar');
});

it('o pedido abre com o estado da vitrine marcado, e ignora o que não é estado', function () {
    config(['app.ficha_compra' => true]);
    $this->get(FICHA_HOST.'/produtos/posso-comprar/pedir?uf=MS')->assertOk()->assertSee('<option selected>MS</option>', false);
    $this->get(FICHA_HOST.'/produtos/posso-comprar/pedir?uf[a][b]=MS&uf[c]=SP')->assertOk()->assertDontSee('<option selected>', false);
    $html = $this->get(FICHA_HOST.'/produtos/imoveis-da-pessoa/pedir?ufs[]=SP&ufs[]=MG&ufs[]=XX')->assertOk()->getContent();
    expect(preg_match_all('/name="ufs\[\]" value="(\w+)"\s+checked/', $html, $m))->toBe(2)->and($m[1])->toEqualCanonicalizing(['SP', 'MG']);
});

it('a vitrine usa a maior taxa de matrícula medida em cada estado e o preço da própria ficha', function () {
    $precos = PrecosVitrine::todos();
    expect($precos['posso-comprar']['base'])->toBe((float) config('relatorios.imovel.precos.base'))
        ->and($precos['pronto-para-anunciar']['base'])->toBe((float) config('relatorios.imovel.precos.anunciar'))
        ->and($precos['imoveis-da-pessoa']['base'])->toBe((float) config('relatorios.bens.precos.base'))
        ->and($precos['posso-comprar']['ufs'])->toHaveCount(27);

    foreach (EmolumentosOnr::ufs() as $uf => $dados) {
        foreach ($dados['municipios'] as $valores) {
            expect((float) ($valores['visualizacao'] ?? 0))->toBeLessThanOrEqual($precos['posso-comprar']['ufs'][$uf]['taxa'] + 0.005);
        }
    }
});

it('o preço por estado da busca na vitrine soma o mesmo que o do pedido', function () {
    // A pesquisa prévia só entra no pedido com os robôs ligados (`rpa.ativo`, do `.env` de produção).
    config(['rpa.ativo' => true]);
    $pedido = app(ComposicaoBens::class)->precosPorUf(new User);
    $vitrine = PrecosVitrine::todos()['imoveis-da-pessoa']['ufs'];

    expect($pedido)->not->toBeEmpty()->and(array_keys($vitrine))->toEqualCanonicalizing(array_keys($pedido));
    foreach ($vitrine as $uf => $v) {
        expect(round($v['taxa'] + $v['busca'], 2))->toBe(round((float) $pedido[$uf], 2));
    }
});

it('o preço não aparece na página da ficha, com a venda ligada ou desligada', function () {
    foreach ([false, true] as $venda) {
        config(['app.ficha_compra' => $venda]);
        foreach (['/produtos/posso-comprar', '/produtos/imoveis-da-pessoa'] as $url) {
            $html = $this->get(FICHA_HOST.$url)->assertOk()->getContent();
            expect($html)->not->toContain('id="ficha-precos"')->not->toContain('A partir de')->not->toContain('R$ 129')->not->toContain('R$ 49');
            $venda ? expect($html)->toContain($url.'/pedir') : expect($html)->not->toContain('/pedir');
        }
    }
});

it('página da ficha: o que vem, tenha em mãos e prazo, sem preço e sem travessão', function () {
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'todos']);
    foreach (ProdutosFicha::todos() as $p) {
        $html = $this->get(FICHA_HOST.'/produtos/'.$p['slug'])->assertOk()
            ->assertSeeTextInOrder(['O que vem na ficha', 'Tenha em mãos', 'Prazo'])->getContent();
        // R$ só aparece nos exemplos ilustrativos (valor de protesto), nunca como preço da ficha.
        foreach (['A partir de', 'R$ 129', 'R$ 59', 'R$ 29 ', 'R$ 49', 'R$ 99', '+ cartório', '+ emolumento'] as $preco) {
            expect($html)->not->toContain($preco);
        }
        expect($html)->not->toContain('—');
    }
});

it('página da ficha: o que conferimos no CPF ou CNPJ, por pessoa, com a nota, mesmo com o portão fechado', function () {
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'admin', 'app.ficha_kit_escritura' => 'admin']);
    $this->get(FICHA_HOST.'/produtos/posso-comprar')->assertOk()
        ->assertSeeTextInOrder(['O que vem na ficha', 'No CPF ou CNPJ, conferimos', 'O vendedor', 'Dívida com a União e CADIN',
            'Donos dos últimos 5 anos, até 2', \App\Support\Ficha\ConsultasPessoaFicha::NOTA]);
    $this->get(FICHA_HOST.'/produtos/kit-da-escritura')->assertOk()
        ->assertSeeText('No CPF ou CNPJ, conferimos')->assertSeeText('Débitos com a Receita Federal, se for empresa');
    $this->get(FICHA_HOST.'/produtos/posso-alugar')->assertOk()->assertSeeText('O fiador, se houver');
});

it('cartões do início: o que conferimos no CPF/CNPJ fica recolhido em cada relatório', function () {
    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();
    expect(substr_count($html, '<details class="fi-cpf"'))->toBe(count(ProdutosFicha::todos()))
        ->and($html)->toContain(\App\Support\Ficha\ConsultasPessoaFicha::RESUMO)->toContain('Dívida com a União e CADIN');
});

it('a página não promete o que o pedido da Ficha não entrega', function () {
    config(['app.ficha_compra' => true]);
    foreach (ProdutosFicha::todos() as $p) {
        // Um vendedor por pedido, sem SQL de São Paulo, e certidão avulsa ainda não se compra aqui.
        $this->get(FICHA_HOST.'/produtos/'.$p['slug'])->assertOk()
            ->assertDontSeeText('ombamento')->assertDontSeeText('esapropriação')->assertDontSeeText('vendedor a mais')
            ->assertDontSeeText('em Documentos avulsos');
    }
    expect(PaginaFicha::documento('<b>a</b> [[trecho & cia]]'))->toBe('&lt;b&gt;a&lt;/b&gt; <mark>trecho &amp; cia</mark>');
});

it('as telas de conta ocupam a janela toda, sem o topo do site', function () {
    config(['app.ficha_compra' => true]);
    foreach (['/entrar', '/criar-conta', '/senha'] as $url) {
        $this->get(FICHA_HOST.$url)->assertOk()->assertSee('class="fi-tela"', false)->assertDontSee('class="fi-topo"', false)
            ->assertDontSee('class="fi-rodape"', false)->assertSeeText('Voltar ao site')->assertSee('noindex,nofollow', false);
    }
});

it('toda página tem UM botão de tema, no topo e não no menu, inclusive as telas de conta', function () {
    config(['app.ficha_compra' => true]);
    foreach (['/', '/produtos/posso-comprar', '/documentos/matricula', '/entrar', '/criar-conta', '/senha'] as $url) {
        $html = $this->get(FICHA_HOST.$url)->assertOk()->getContent();
        expect(substr_count($html, 'data-theme-toggle hidden'))->toBe(1)
            ->and($html)->toContain('src="'.FICHA_HOST.'/js/theme.js?v=', "localStorage.getItem('oficialdata-theme')");
    }
});

it('topo: tema, Entrar e Criar conta para quem não entrou; no menu do celular, Criar conta vem primeiro', function () {
    config(['app.ficha_compra' => true]);
    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();
    $acoes = Str::between($html, 'class="fi-topo__acoes"', '<details class="fi-menu">');
    $menu = Str::between($html, '<details class="fi-menu">', '</details>');

    expect($acoes)->toContain('data-theme-toggle', 'href="'.FICHA_HOST.'/entrar">Entrar</a>', 'class="fi-botao fi-botao--topo fi-topo__criar" href="'.FICHA_HOST.'/criar-conta">Criar conta</a>')
        ->and(strpos($acoes, 'data-theme-toggle'))->toBeLessThan(strpos($acoes, '>Entrar</a>'))
        ->and($menu)->not->toContain('data-theme-toggle')
        ->and(strpos($menu, 'href="'.FICHA_HOST.'/criar-conta">Criar conta grátis</a>'))->toBeLessThan(strpos($menu, '#fichas'));

    // Logado só vê a área (`FichaLogadoSoNaArea`, 13/12/2026): o início e os planos do site levam para dentro dela.
    $cliente = User::factory()->create(['origem_cadastro' => 'ficha', 'email_verified_at' => now()]);
    $this->actingAs($cliente)->get(FICHA_HOST.'/')->assertRedirect(FICHA_HOST.'/app');
    $this->actingAs($cliente)->get(FICHA_HOST.'/planos')->assertRedirect(FICHA_HOST.'/app/planos');
    $logado = $this->actingAs($cliente)->get(FICHA_HOST.'/app/planos')->assertOk()->getContent();
    expect($logado)->toContain('class="a a-app"')->not->toContain('fi-topo')->not->toContain('fi-rodape');
});

it('o pedido de documento: formulário do imóvel ou da pessoa, e o em breve não existe', function () {
    config(['app.ficha_compra' => true]);
    $this->get(FICHA_HOST.'/documentos/matricula/pedir')->assertOk()
        ->assertSee('name="imovel[matricula]"', false)->assertSee('Matrícula do imóvel')->assertDontSee('name="vendedor[nome]"', false)
        ->assertSee('data-cotar="'.FICHA_HOST.'/documentos/matricula/cotar"', false);
    $this->get(FICHA_HOST.'/documentos/pesquisa-previa/pedir')->assertOk()
        ->assertSee('name="pessoa[documento]"', false)->assertSee('name="pessoa[finalidade]"', false)->assertSee('name="uf"', false)
        ->assertDontSee('name="imovel[matricula]"', false);
    // A certidão de IPTU é da prefeitura: cidade da lista e inscrição, sem matrícula.
    $this->get(FICHA_HOST.'/documentos/certidao-iptu/pedir')->assertOk()->assertSee('name="iptu[inscricao]"', false)->assertDontSee('name="imovel[matricula]"', false);
    $this->get(FICHA_HOST.'/documentos/qualquer/pedir')->assertNotFound();

    config(['app.ficha_compra' => false]);
    $this->get(FICHA_HOST.'/documentos/matricula/pedir')->assertNotFound();
});

it('certidão por tipo: o formulário pede cartório, forma de pedir e finalidade, com o catálogo de campos', function () {
    // A trava por produto é toggle de `.env` e o `.env` da OficialData (montado no app-test) abre tudo;
    // a Ficha roda com o padrão, que fecha estas três. O teste fixa o padrão em vez de herdar o ambiente.
    $fechadas = ['registradores_certidao_quesitos', 'registradores_certidao_negativa_penhor', 'registradores_certidao_usucapiao'];
    config(['app.ficha_compra' => true, 'consultas.registradores.certidoes_tipo.fechadas' => $fechadas]);
    $this->get(FICHA_HOST.'/documentos/certidao-onus/pedir')->assertOk()
        ->assertSee('name="certidao[uf]"', false)->assertSee('name="certidao[municipio]"', false)->assertSee('name="certidao[cartorio]"', false)
        ->assertSee('name="certidao[pedido_por]"', false)->assertSee('name="certidao[finalidade]"', false)->assertSee('name="cotacao"', false)
        ->assertSee('<input type="hidden" name="certidao[chave]" value="registradores_certidao_onus">', false)
        ->assertSee('data-cartorios="'.FICHA_HOST.'/documentos/cartorios/', false)->assertSee('Número da matrícula')
        ->assertDontSee('name="imovel[matricula]"', false);
    $this->get(FICHA_HOST.'/documentos/outras-certidoes/pedir')->assertOk()
        ->assertSee('<select name="certidao[chave]"', false)->assertSee('Certidão de pacto antenupcial')
        ->assertDontSee('value="registradores_certidao_onus"', false)->assertDontSee('value="registradores_certidao_quesitos"', false);

    // Abrir é esvaziar a trava: quesitos entra na lista.
    config(['consultas.registradores.certidoes_tipo.fechadas' => []]);
    $this->get(FICHA_HOST.'/documentos/outras-certidoes/pedir')->assertOk()
        ->assertSee('value="registradores_certidao_quesitos"', false);
});

it('termos, privacidade e "Conheça a OficialData" levam ao site da OficialData, não a uma página da Ficha', function () {
    // No contêiner da Ficha o APP_URL é o domínio dela; com ele, `Marca::url()` montava
    // fichadoimovel.com.br/termos (404), inclusive no "Li e aceito os termos" do pagamento.
    config(['app.url' => FICHA_HOST, 'app.ficha_compra' => true]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();

    foreach (['/', '/entrar', '/criar-conta', '/planos?plano=ficha_entrada', '/produtos/posso-comprar/pedir?uf=SP', '/documentos/matricula/pedir'] as $caminho) {
        $this->get(FICHA_HOST.$caminho)->assertOk()
            ->assertSee('href="https://oficialdata.com.br/termos"', false)
            ->assertSee('href="https://oficialdata.com.br/privacidade"', false)
            ->assertDontSee('href="'.FICHA_HOST.'/termos"', false)
            ->assertDontSee('href="'.FICHA_HOST.'/privacidade"', false);
    }

    $this->get(FICHA_HOST.'/')->assertSee('<a href="https://oficialdata.com.br" target="_blank" rel="noopener">Conheça a OficialData</a>', false);
});

it('a lista de cidades e cartórios de um estado sai do rol do próprio código, sem chamar a API', function () {
    config(['app.ficha_compra' => true]);
    Illuminate\Support\Facades\Http::preventStrayRequests();
    $j = $this->getJson(FICHA_HOST.'/documentos/cartorios/SP')->assertOk()->json('municipios');
    $sp = collect($j)->firstWhere('municipio', 'SÃO PAULO');
    expect($sp)->not->toBeNull()->and($sp['cartorios'][0])->toHaveKeys(['numero', 'rotulo']);
    $this->getJson(FICHA_HOST.'/documentos/cartorios/XX')->assertNotFound();
});

it('a estimativa da certidão por tipo é só a taxa: sem execução e sem cartório antes da cotação', function () {
    config(['app.ficha_compra' => true]);
    $html = $this->get(FICHA_HOST.'/documentos/certidao-onus/pedir')->assertOk()->getContent();
    expect(preg_match('/data-recibo="([^"]+)"/', $html, $m))->toBe(1);
    $recibo = json_decode(html_entity_decode($m[1]), true);

    expect($recibo['base'])->toBe(39.9)->and($recibo['execucao'])->toEqual(0.0)->and($recibo['ufs'])->toBe([])->and($recibo['semEstimativa'])->toBeTrue();
});

it('quem foi dono antes: o formulário pede o orçamento grátis, com os dados de quem pede', function () {
    config(['app.ficha_compra' => true]);
    $this->get(FICHA_HOST.'/documentos/quem-foi-dono/pedir')->assertOk()
        ->assertSee('data-orcamento="1"', false)->assertSee('data-pagar="'.FICHA_HOST.'/documentos/quem-foi-dono/orcamento"', false)
        ->assertSee('name="imovel[matricula]"', false)->assertSee('name="comprador[email]"', false)->assertSee('Pedir o orçamento (grátis)')
        ->assertSee('O cartório informa o valor em até 3 dias úteis');
});

it('pesquisa qualificada: o formulário pede a pessoa, a finalidade, a cidade e os cartórios, sem estimativa do cartório', function () {
    config(['app.ficha_compra' => true]);
    $html = $this->get(FICHA_HOST.'/documentos/pesquisa-qualificada/pedir')->assertOk()
        ->assertSee('name="pessoa[documento]"', false)->assertSee('name="pessoa[nome]"', false)->assertSee('name="pessoa[finalidade]"', false)
        ->assertSee('name="uf"', false)->assertSee('name="qualificada[municipio]"', false)
        ->assertSee('id="ficha-qualificada"', false)->assertSee('data-cartorios="'.FICHA_HOST.'/documentos/cartorios/"', false)
        ->assertSee('>SP</option>', false)->assertSee('Até 30 cartórios')
        ->assertSee('data-cotar="'.FICHA_HOST.'/documentos/pesquisa-qualificada/cotar"', false)
        ->assertSee('&quot;rotuloCartorio&quot;:&quot;Emolumentos&quot;', false)->assertSee('js/ficha-qualificada.js', false)->assertDontSee('name="imovel[matricula]"', false)->getContent();

    expect($html)->not->toContain('—')
        ->and(\App\Support\Ficha\PrecosVitrine::documento(\App\Support\Ficha\DocumentosFicha::buscar('pesquisa-qualificada')))
        ->toBe(['base' => 29.9, 'execucao' => 0.0, 'ufs' => []]);
});

it('posso-alugar fechado: pedir dá 404 e a vitrine segue Em breve', function () {
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'admin']);
    $this->get(FICHA_HOST.'/produtos/posso-alugar/pedir')->assertNotFound();
    $this->postJson(FICHA_HOST.'/produtos/posso-alugar/cotar', [])->assertNotFound();
    $this->get(FICHA_HOST.'/produtos/posso-alugar')->assertOk()->assertSee('Esta ficha ainda não pode ser pedida');
    expect(collect(ProdutosFicha::todos())->firstWhere('slug', 'posso-alugar')['disponivel'])->toBeFalse()
        ->and(PrecosVitrine::todos())->not->toHaveKey('posso-alugar');
});

it('posso-alugar aberto ao admin da Ficha e, com o portão em todos, a qualquer visitante', function () {
    config(['app.papel' => 'ficha', 'app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'admin']);
    $admin = User::factory()->create(['is_admin' => true, 'origem_cadastro' => 'ficha']);
    $this->actingAs($admin)->get(FICHA_HOST.'/app/relatorios/posso-alugar/pedir')->assertOk();
    $this->actingAs($admin)->get(FICHA_HOST.'/produtos/posso-alugar')->assertRedirect(FICHA_HOST.MarcaFicha::RELATORIOS);

    auth()->logout();
    config(['app.ficha_posso_alugar' => 'todos']);
    $this->get(FICHA_HOST.'/produtos/posso-alugar/pedir')->assertOk();
    expect(PrecosVitrine::todos()['posso-alugar'])->toMatchArray(['base' => 29.0, 'fiador' => 39.0]);
    $this->get(FICHA_HOST.'/')->assertOk()->assertSee('href="'.FICHA_HOST.'/produtos/posso-alugar/pedir"', false);
});

it('ficha fechada aparece em breve na escolha, sem pedir', function () {
    config(['app.ficha_compra' => true, 'app.ficha_kit_escritura' => 'admin']);
    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();
    expect(preg_match('#<a href="[^"]*/produtos/kit-da-escritura">.*?class="rl-card__pe">.*?</div>#s', $html, $m))->toBe(1)
        ->and($m[0])->toContain('Em breve')
        ->and($html)->not->toContain('/produtos/kit-da-escritura/pedir');
});

it('faixa final: "ficha" no desenho da logo, com o texto para leitor de tela', function () {
    config(['app.ficha_compra' => true]);
    $r = $this->get(FICHA_HOST.'/')->assertOk()->assertSeeText('Antes da chave, a ficha.');
    preg_match('#<h2 id="titulo-final">.*?</h2>#s', $r->getContent(), $h2);
    $telhado = 'M59.1 -58L73.1 -78L87.1 -58Z';
    expect($h2[0])->toContain('<span class="fi-sr">ficha</span>')->toContain('class="fi-logo-palavra"')
        ->toContain('aria-hidden="true"')->toContain($telhado)
        ->toMatch('#</svg></span>\.</h2>#')
        // A logo do topo usa o mesmo grupo: o telhado do i aparece nela e na faixa.
        ->and(substr_count($r->getContent(), $telhado))->toBeGreaterThanOrEqual(2);
});

it('consultas avulsas do início: logo de quem emite ou, sem órgão, o seu ícone, sem repetir', function () {
    $slugs = array_merge(...array_values(DocumentosFichaPagina::GRUPOS));
    $icones = file_get_contents(resource_path('views/ficha/partials/icone.blade.php'));
    expect(array_keys(DocumentosFichaPagina::ICONES))->toEqualCanonicalizing($slugs)
        ->and(array_unique(DocumentosFichaPagina::ICONES))->toHaveCount(count($slugs));
    foreach (DocumentosFichaPagina::ICONES as $nome) {
        expect($icones)->toContain("'".$nome."' =>");
    }

    fichaPessoaTodasAVenda();
    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();
    preg_match('#<section[^>]*id="documentos".*?</section>#s', $html, $secao);
    foreach ($slugs as $slug) {
        if (! (DocumentosFicha::buscar($slug)['disponivel'] ?? false) || App\Services\Api\DocumentosPessoaApi::exigeLiberacao($slug)) {
            continue;
        }
        // Documento com órgão leva o logo de quem emite (OrgaosFicha); sem órgão, o ícone próprio.
        $marca = OrgaosFicha::doDocumento($slug) !== [] ? 'fi-orgaos fi-orgaos--m' : 'fi-catalogo__icone';
        expect($secao[0])->toMatch('#href="'.preg_quote(FICHA_HOST.'/documentos/'.$slug, '#').'" title="[^"]+"><span class="'.$marca.'[ "]#')
            ->toContain('<strong>'.e(DocumentosFichaPagina::ROTULOS[$slug]).'</strong>');
    }
});

it('topo: as 4 folhas passam no palco em CSS, com os sinais e a faixa dos públicos', function () {
    config(['app.ficha_compra' => true]);
    $html = $this->get(FICHA_HOST.'/')->assertOk()
        ->assertSeeTextInOrder(['Sem trava', 'Atenção', 'Alerta', 'Comprar', 'Vender', 'Alugar', 'Captar', 'PDF pronto', 'Direto do cartório', 'estados', 'Pix, sem mensalidade'])
        ->getContent();
    preg_match('#<section class="fi-abre".*?</section>#s', $html, $topo);
    expect(substr_count($topo[0], 'class="fi-palco__folha"'))->toBe(count(TopoFicha::folhas()))
        ->and($topo[0])->toContain('<div class="fi-palco" aria-hidden="true">')->not->toContain('R$');
    foreach (TopoFicha::folhas() as $folha) {
        expect($topo[0])->toContain(e($folha['titulo']))->toContain('fi-palco__carimbo fi-tom--'.$folha['tom']);
        foreach ($folha['linhas'] as [$tom, $nome, $achado]) {
            expect(EscolhaFicha::ICONE_TOM)->toHaveKey($tom)->and($topo[0])->toContain('<em>'.e($achado).'</em>');
        }
    }
    // O realce do sinal da esquerda segue a ordem das cores das folhas (fi-realce-* no CSS).
    expect(array_column(TopoFicha::folhas(), 'tom'))->toBe(['amarelo', 'verde', 'vermelho', 'amarelo']);
    foreach (TopoFicha::publicos() as $publico) {
        expect($html)->toContain(FICHA_HOST.'/images/ficha/publicos/'.$publico['imagem'].'.webp')->toContain(e($publico['nome']))
            ->and(file_exists(public_path('images/ficha/publicos/'.$publico['imagem'].'.webp')))->toBeTrue();
    }
});

it('topo: movimento só sem pedido de movimento reduzido, com atraso negativo para não acender tudo junto', function () {
    $css = file_get_contents(public_path('css/ficha.css'));
    preg_match('#@media \(prefers-reduced-motion: no-preference\) \{\n    \.fi-palco__folha \+ \.fi-palco__folha.*?\n\}#s', $css, $anima);
    expect($anima)->not->toBeEmpty()
        ->and($anima[0])->toContain('animation: fi-folha 22s infinite both; animation-delay: calc(var(--i) * 5.5s - 22s)')
        ->toContain('fi-realce-amarelo')->toContain('fi-aba')
        ->and($css)->toContain('.fi-palco__folha + .fi-palco__folha { visibility: hidden; }')
        ->and(TopoFicha::SEGUNDOS * count(TopoFicha::folhas()))->toBe(22.0);
});

it('o início apresenta seis cartões de relatório e só permite pedir os disponíveis', function () {
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'todos', 'app.ficha_kit_escritura' => 'admin', 'app.ficha_vigia' => 'admin']);
    $html = $this->get(FICHA_HOST.'/')->assertOk()
        ->assertSeeTextInOrder(['Vou comprar ou vender', 'Posso comprar?', 'Vendedor', 'Matrícula', 'Processos', 'IPTU',
            'Vou captar um imóvel', 'Pronto para anunciar', 'Dono', 'Ônus', 'Processos', 'IPTU',
            'Vou alugar', 'Posso alugar?', 'Inquilino', 'Crédito', 'Processos', 'Fiador',
            'Já dei o sinal', 'Vigia até a escritura', 'Em breve', 'Vou para a escritura', 'Kit da escritura', 'Em breve',
            'Vou investigar uma pessoa', 'Quais imóveis essa pessoa tem?'])
        ->assertSee('href="'.FICHA_HOST.'/produtos/imoveis-da-pessoa"', false)
        ->getContent();
    foreach (['posso-comprar', 'pronto-para-anunciar', 'posso-alugar', 'imoveis-da-pessoa'] as $slug) {
        expect($html)->toContain(FICHA_HOST.'/produtos/'.$slug.'/pedir');
    }
    foreach (['vigia-ate-a-escritura', 'kit-da-escritura'] as $slug) {
        expect($html)->not->toContain(FICHA_HOST.'/produtos/'.$slug.'/pedir');
    }
    $confere = [
        'posso-comprar' => [['perfil', 'Vendedor'], ['livro', 'Matrícula'], ['balanca', 'Processos'], ['recibo', 'IPTU']],
        'pronto-para-anunciar' => [['perfil', 'Dono'], ['cadeado', 'Ônus'], ['balanca', 'Processos'], ['recibo', 'IPTU']],
        'posso-alugar' => [['perfil', 'Inquilino'], ['cartao', 'Crédito'], ['balanca', 'Processos'], ['casa', 'Fiador']],
    ];
    foreach (EscolhaFicha::opcoes() as $slug => $opcao) {
        expect($opcao['confere'])->toHaveCount(4);
        if (isset($confere[$slug])) {
            expect($opcao['confere'])->toBe($confere[$slug], $slug);
        }
    }
});

it('primeira dobra: no computador, topo e "Feito para" cabem juntos na janela', function () {
    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();
    expect($html)->toMatch('#<div class="fi-dobra">\s*(\{\{.*?\}\}\s*)?<section class="fi-abre"#s')
        ->and(preg_match('#<div class="fi-dobra">.*?<section class="fi-para".*?</section>\s*</div>#s', $html))->toBe(1);
    $css = file_get_contents(public_path('css/ficha.css'));
    expect($css)->toContain('min-height: min(calc(100svh - 85px), 1000px)')
        // O palco não encolhe abaixo de 78% (o "muito pequeno" de 10/12/2026) e cresce em janela alta.
        ->toContain('@media (min-width: 941px) and (max-height: 580px) { .fi-dobra .fi-palco { zoom: .78; } }')
        ->toContain('@media (min-width: 941px) and (min-height: 860px) { .fi-dobra .fi-palco { zoom: 1.2; } }')
        ->not->toContain('zoom: .62');
});

it('documentos: abas só no celular, por rádio e :has(), sem a frase de cada consulta', function () {
    $html = $this->get(FICHA_HOST.'/')->assertOk()
        ->assertSeeTextInOrder(['Preço antes do Pix', 'Assinante paga menos', 'Matrícula', 'Pesquisas', 'Registro e IPTU'])->getContent();
    preg_match('#<section[^>]*id="documentos".*?</section>#s', $html, $secao);
    expect(substr_count($secao[0], 'name="fi-catalogo"'))->toBe(count(DocumentosFichaPagina::GRUPOS))
        ->and($secao[0])->not->toContain(e(DocumentosFichaPagina::de('matricula')['curto']));
    $css = file_get_contents(public_path('css/ficha.css'));
    foreach (array_keys(array_values(DocumentosFichaPagina::GRUPOS)) as $k) {
        expect($css)->toContain('.fi-catalogo:has(input[value="'.$k.'"]:checked) [data-grupo="'.$k.'"]');
    }
});

it('como funciona, matrícula explicada, perguntas e fechamento com menos texto', function () {
    config(['app.ficha_compra' => true]);
    $html = $this->get(FICHA_HOST.'/')->assertOk()
        ->assertSeeTextInOrder(['Escolha a ficha', 'Pague no Pix ou no plano', 'Assinante usa o crédito do mês', 'Receba o PDF',
            'Matrícula nº 17.902', 'Sem ônus ativos', 'Quem pode vender?', 'José da Silva', 'Proprietário atual', 'Hipoteca registrada', 'Hipoteca cancelada',
            'Ver trecho da matrícula', 'R.4/17.902', 'Vendedor e cônjuge', '6 certidões verificadas', '2 positivas', '4 negativas',
            'TJMS', 'ação de cobrança contra José', 'Justiça Federal', 'execução fiscal contra Ana', 'Justiça do Trabalho', 'Quem está na negociação?', 'Proprietário e vendedor', 'Cônjuge do vendedor',
            'Exemplo ilustrativo, com dados inventados.',
            'O que vem numa ficha?', 'Preciso do número da matrícula?', 'Quanto tempo leva?', 'De onde vêm os dados?',
            'A ficha substitui um advogado?', 'Posso mandar para o meu cliente?',
            'Conta grátis', 'Cadastro sem cartão', 'Sem compromisso'])
        ->assertDontSeeText('Quanto custa e como pago?')->assertDontSeeText('Dá para pedir pelo WhatsApp?')
        ->assertDontSeeText('Verde nada que atrapalhe')
        ->assertSee('href="'.FICHA_HOST.'/criar-conta"', false)
        ->getContent();
    preg_match('#<section[^>]*id="perguntas".*?</section>#s', $html, $perguntas);
    expect(substr_count($perguntas[0], '<details'))->toBe(6);
    // Fechamento: a ficha "Sem trava" desenhada sobe da base do bloco escuro, no lugar da imagem 3D (13/12/2026).
    preg_match('#<section class="fi-hero fi-final(?: [^"]*)?".*?</section>#s', $html, $fechamento);
    expect($fechamento[0])->toContain('class="fi-pilha" aria-hidden="true"')->toContain('Sem trava')
        ->not->toContain('<img')
        ->and($html)->not->toContain('images/ficha/final.webp')
        ->and(file_exists(public_path('images/ficha/final.webp')))->toBeFalse()
        ->and(file_exists(public_path('images/ficha/conta.webp')))->toBeFalse();
});

it('formulário mostra inquilino, aluguel, aceite e fiador opcional', function () {
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'todos']);
    $html = $this->get(FICHA_HOST.'/produtos/posso-alugar/pedir?uf=MS')->assertOk()
        ->assertSee('name="pessoa[documento]"', false)->assertSee('name="pessoa[nome]"', false)->assertSee('name="aluguel"', false)
        ->assertSee('name="uf"', false)->assertSee('O inquilino autorizou esta análise para fins de locação.')
        ->assertSee('Fiador (opcional)')->assertSee('name="fiador[documento]"', false)->assertSee('name="fiador[nascimento]"', false)
        ->assertSee('name="fiador[imovel][matricula]"', false)->assertSee('name="fiador[imovel][uf]"', false)
        ->assertDontSee('name="vendedor[nome]"', false)->assertDontSee('name="imovel[matricula]"', false)->getContent();
    expect($html)->not->toContain('—');
});

it('o formulário do posso-comprar não muda com o partial', function () {
    config(['app.ficha_compra' => true]);
    $this->get(FICHA_HOST.'/produtos/posso-comprar/pedir')->assertOk()
        ->assertSee('name="imovel[matricula]"', false)->assertSee('name="imovel[cartorio]"', false)->assertSee('name="imovel[municipio]"', false)
        ->assertSee('name="imovel[uf]"', false)->assertSee('name="vendedor[nome]"', false)->assertDontSee('name="fiador[documento]"', false)
        ->assertDontSee('name="aluguel"', false);
});

it('posso-alugar valida o inquilino, o aceite e o fiador incompleto', function () {
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'todos']);
    $this->postJson(FICHA_HOST.'/produtos/posso-alugar/pagar', ['pessoa' => ['documento' => '', 'nome' => ''], 'uf' => 'XX', 'aluguel' => 0,
        'fiador' => ['documento' => '11144477735', 'nome' => '', 'imovel' => ['matricula' => '', 'cartorio' => '', 'municipio' => '', 'uf' => '']]])
        ->assertUnprocessable()->assertJsonValidationErrors(['pessoa.documento', 'pessoa.nome', 'uf', 'aluguel', 'aceite_interesse',
            'fiador.nome', 'fiador.imovel.matricula', 'fiador.imovel.uf']);
});

it('posso-alugar aceita o aluguel escrito como no Brasil', function (string $aluguel) {
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'todos']);
    $this->postJson(FICHA_HOST.'/produtos/posso-alugar/cotar', ['pessoa' => ['documento' => '52998224725', 'nome' => 'PEDRO INQUILINO'], 'uf' => 'MS', 'aluguel' => $aluguel])
        ->assertJsonMissingValidationErrors('aluguel');
})->with(['2.500,00', '2500,5', '2500.50', '2500']);

it('posso-alugar: fiador preenchido sem o CPF ou CNPJ recusa em vez de seguir sem o fiador', function () {
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'todos']);
    $this->postJson(FICHA_HOST.'/produtos/posso-alugar/cotar', ['pessoa' => ['documento' => '52998224725', 'nome' => 'PEDRO INQUILINO'], 'uf' => 'MS', 'aluguel' => '2500',
        'fiador' => ['documento' => '', 'nome' => 'JOAO FIADOR', 'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']]])
        ->assertUnprocessable()->assertJsonValidationErrors(['fiador.documento']);
});

/* Kit da escritura: mapa de estados, vendedores e página sem "Ainda sem data". */

/** Mapa do kit vindo do motor: SP aceso, o resto apagado. */
function kitMapaSite(): void
{
    $mapa = array_fill_keys(App\Services\Relatorios\ComposicaoEssencial::UFS, ['acesa' => false, 'vem' => [], 'nao_vem_agora' => ['Certidão cível do Tribunal de Justiça']]);
    $mapa['SP'] = ['acesa' => true, 'vem' => ['Certidão de inteiro teor da matrícula', 'Consulta nacional de protestos'], 'nao_vem_agora' => ['Certidão de ônus']];
    $motor = Mockery::mock(App\Services\Ficha\Motor\MotorRelatorios::class);
    $motor->shouldReceive('opcoes')->andReturn(['cidades_iptu' => [['valor' => 'sp:campinas', 'rotulo' => 'Campinas/SP']], 'precos_por_uf' => [], 'escritura_ufs' => $mapa]);
    app()->instance(App\Services\Ficha\Motor\MotorRelatorios::class, $motor);
}

it('admin vê o mapa do kit com SP aceso e MS em breve', function () {
    config(['app.papel' => 'ficha', 'app.ficha_compra' => true, 'app.ficha_kit_escritura' => 'admin']);
    kitMapaSite();
    $admin = User::factory()->create(['is_admin' => true, 'origem_cadastro' => 'ficha']);

    $html = $this->actingAs($admin)->get(FICHA_HOST.'/app/relatorios/kit-da-escritura/pedir')->assertOk()
        ->assertSee('name="vendedores[0][nome]"', false)->assertSee('name="vendedores[0][uf]"', false)->assertDontSee('name="vendedor[nome]"', false)
        ->assertSee('name="imovel[uf]"', false)->assertSee('Outro vendedor')->assertSee('cônjuge')
        ->assertSee('Consulta nacional de protestos')->getContent();

    expect($html)->toMatch('/data-mapa-uf="SP"[^>]*data-acesa="1"/')
        ->and($html)->toMatch('/data-mapa-uf="MS"[^>]*aria-disabled="true"/')
        ->and($html)->not->toMatch('/data-mapa-uf="SP"[^>]*aria-disabled/')
        ->and($html)->not->toContain('—');
});

it('página do kit não diz mais ainda sem data', function () {
    config(['app.ficha_compra' => true, 'app.ficha_kit_escritura' => 'todos']);
    $html = $this->get(FICHA_HOST.'/produtos/kit-da-escritura')->assertOk()
        ->assertDontSee('Ainda sem data')->assertSee('em até 1 dia útil na maioria dos cartórios')
        ->assertSee('cônjuge')->assertSee('consulta nacional de protestos')->assertSee('Pedir esta ficha')
        // Domicílio: só a cível do TJ de lá, e só se o estado está no mapa; PJ fora por enquanto.
        ->assertDontSee('estaduais e federais também desse estado')->assertDontSee('CPF ou CNPJ de quem vende')
        ->assertDontSee('no estado do imóvel e no de domicílio')->assertSee('quando esse estado já está no mapa')->getContent();
    expect($html)->not->toContain('—')
        ->and(collect(ProdutosFicha::todos())->firstWhere('slug', 'kit-da-escritura')['recebe'])->not->toContain('Certidão de ônus, onde o estado oferece');
});

it('página do kit só oferece estado aceso no mapa', function () {
    config(['app.ficha_compra' => true, 'app.ficha_kit_escritura' => 'todos']);
    kitMapaSite();
    $html = $this->get(FICHA_HOST.'/produtos/kit-da-escritura')->assertOk()->getContent();
    expect($html)->toContain('<option value="SP"')->not->toContain('<option value="MS"');
});

it('página do vigia: sem "Ainda sem data", com a regra dos 7 dias e o WhatsApp da OficialData', function () {
    config(['app.ficha_compra' => true, 'app.ficha_vigia' => 'todos']);
    $html = $this->get(FICHA_HOST.'/produtos/vigia-ate-a-escritura')->assertOk()
        ->assertDontSee('Ainda sem data')->assertSee('7 dias')->assertSee('WhatsApp da OficialData')
        ->assertSee('/produtos/vigia-ate-a-escritura/pedir', false)->getContent();
    expect($html)->not->toContain('—');
});

it('página do vigia só oferece estado aceso no mapa do vigia', function () {
    config(['app.ficha_compra' => true, 'app.ficha_vigia' => 'todos']);
    $vigia = array_fill_keys(App\Services\Relatorios\ComposicaoEssencial::UFS, ['acesa' => false]);
    $vigia['MG']['acesa'] = true;
    $motor = Mockery::mock(App\Services\Ficha\Motor\MotorRelatorios::class);
    $motor->shouldReceive('opcoes')->andReturn(['cidades_iptu' => [], 'precos_por_uf' => [], 'escritura_ufs' => [], 'vigia_ufs' => $vigia]);
    app()->instance(App\Services\Ficha\Motor\MotorRelatorios::class, $motor);

    $html = $this->get(FICHA_HOST.'/produtos/vigia-ate-a-escritura')->assertOk()->getContent();
    expect($html)->toContain('<option value="MG"')->not->toContain('<option value="SP"');
});

it('cada consulta avulsa tem página com usos, exemplo, cobertura e pedido', function () {
    config(['app.ficha_compra' => true]);
    fichaPessoaTodasAVenda();
    foreach (fichaAbertas() as $d) {
        $html = $this->get(FICHA_HOST.'/documentos/'.$d['slug'])->assertOk()
            ->assertSee('<h1>'.$d['nome'].'</h1>', false)
            ->assertSeeTextInOrder(['Você recebe', 'Para que serve', 'Tenha em mãos', 'Prazo', 'De onde vem', 'Onde atende'])
            ->assertSee('href="'.FICHA_HOST.'/documentos/'.$d['slug'].'/pedir"', false)
            ->assertSee('<link rel="canonical" href="'.FICHA_HOST.'/documentos/'.$d['slug'].'">', false)->getContent();
        expect($html)->not->toContain('—')->not->toContain('R$')
            ->and(substr_count($html, 'class="fi-mapa__uf'))->toBe(27);
    }
});

it('consulta desconhecida dá 404 e, com a venda desligada, a página não leva a pedir', function () {
    $this->get(FICHA_HOST.'/documentos/leilao')->assertNotFound();
    config(['app.ficha_compra' => false]);
    $this->get(FICHA_HOST.'/documentos/matricula')->assertOk()->assertDontSee('/documentos/matricula/pedir', false);
});

it('inteiro teor e ônus avisam a validade de 30 dias para a escritura', function () {
    foreach (['inteiro-teor', 'certidao-onus'] as $s) {
        $this->get(FICHA_HOST.'/documentos/'.$s)->assertOk()->assertSee('até 30 dias');
    }
    $this->get(FICHA_HOST.'/documentos/matricula')->assertOk()->assertDontSee('até 30 dias');
});

it('toda página de ficha explica o resultado e diz o que a ficha não é', function () {
    config(['app.ficha_compra' => true, 'app.ficha_posso_alugar' => 'todos', 'app.ficha_kit_escritura' => 'todos', 'app.ficha_vigia' => 'todos']);
    foreach (ProdutosFicha::todos() as $p) {
        $this->get(FICHA_HOST.'/produtos/'.$p['slug'])->assertOk()
            ->assertSeeTextInOrder(['O que vem na ficha', 'Como ler o', 'Tenha em mãos', 'O que a ficha não é']);
    }
});

it('registro da escritura avisa que o cartório calcula o registro depois, à parte', function () {
    config(['app.ficha_compra' => true]);
    $this->get(FICHA_HOST.'/documentos/protocolo-eletronico')->assertOk()
        ->assertSee('O cartório calcula o registro depois, à parte.')
        ->assertDontSee('O preço e a taxa do cartório aparecem antes do Pix.');
});

it('o início não promete pagamento sem cartão nem mostra menu que a área não tem', function () {
    config(['app.ficha_compra' => true]);
    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();
    expect($html)->not->toContain('Pix, sem cartão')->not->toContain('>Clientes<');
});

it('no início, o item do menu da seção na tela acende', function () {
    config(['app.ficha_compra' => true]);
    $html = $this->get(FICHA_HOST.'/')->assertOk()->assertSee('data-secao="documentos"', false)->getContent();
    expect($html)->toContain('IntersectionObserver')
        ->and(file_get_contents(public_path('css/ficha.css')))->toContain('.fi-nav__ativo');
});

it('o menu segue a mesma ordem das seções do início', function () {
    config(['app.ficha_compra' => true]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();
    $nav = substr($html, strpos($html, '<nav class="fi-nav"'), 1500);
    preg_match_all('/data-secao="([a-z]+)"/', $nav, $menu);
    preg_match_all('/<section[^>]*id="(fichas|documentos|como|planos)"/', $html, $secoes);
    expect($menu[1])->toBe($secoes[1]);
});

it('o início conta as novidades: outros donos e cônjuge, "Já tenho a matrícula" e a marca no PDF, que já existe', function () {
    $html = $this->get(FICHA_HOST.'/')->assertOk()->getContent();
    preg_match('#<section[^>]*aria-labelledby="titulo-diferenca".*?</section>#s', $html, $secao);
    foreach (['matricula', 'certidoes', 'pessoas'] as $aba) {
        expect($secao[0] ?? '')->toContain('aria-controls="previa-'.$aba.'"', 'id="previa-'.$aba.'"');
    }
    $logos = OrgaosFicha::logos(['tst', 'tjms', 'cjf']);
    expect($logos)->toHaveCount(3);
    foreach (['certidoes', 'pessoas'] as $aba) {
        $painel = Str::before(Str::after($secao[0], 'id="previa-'.$aba.'"'), 'class="fi-previa__painel"');
        expect(substr_count($painel, ' Positiva</span>'))->toBe(2)
            ->and(substr_count($painel, ' Negativa</span>'))->toBe(4);
        foreach ($logos as $logo) {
            expect(substr_count($painel, 'src="'.$logo['src'].'"'))->toBe(2);
        }
    }
    foreach (['jose', 'ana'] as $id) {
        expect($secao[0])->toContain('name="previa-titular" value="'.$id.'"')
            ->and(substr_count($secao[0], 'name="previa-certidao-'.$id.'"'))->toBe(3);
    }
    expect(substr_count($secao[0], 'class="fi-previa__pessoa"'))->toBe(2);
    expect($secao[0] ?? '')->toContain('Outros donos e cônjuge, conferidos')->toContain('Vendedor e cônjuge')
        ->toContain('href="'.FICHA_HOST.'/documentos/leitura-matricula"')->toContain('Já tem o PDF da matrícula?')
        ->and($html)->toContain('Sua marca no PDF, no plano')
        ->not->toMatch('#Sua marca no PDF\s*<span class="fi-selo[^"]*">Em breve#')
        ->not->toContain('—');
});
