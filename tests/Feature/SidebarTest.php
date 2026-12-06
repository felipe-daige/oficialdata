<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Recorta só o <aside> da sidebar. O HTML da página repete vários destinos (atalhos do
 * dashboard, JSON do command palette), então contar ocorrência no documento inteiro não
 * prova nada sobre o menu.
 */
function sidebarHtml(string $html): string
{
    $ini = strpos($html, '<aside');
    $fim = strpos($html, '</aside>', $ini ?: 0);

    expect($ini)->not->toBeFalse()->and($fim)->not->toBeFalse();

    return substr($html, $ini, $fim - $ini);
}

function sidebarDe(\App\Models\User $user, string $rota = '/app/dashboard'): string
{
    return sidebarHtml(actingAs($user)->get($rota)->assertOk()->getContent());
}

/** Tag fixa da seção; hidden controla o menu, nunca a rota. */
function sidebarSectionTag(string $html, string $chave): string
{
    preg_match('/<div[^>]*data-visao-secao="'.$chave.'"[^>]*>/', $html, $matches);

    return $matches[0] ?? '';
}

/** XPath sobre o recorte da sidebar: sem DOM, contar substring não diz DENTRO de qual grupo está. */
function sidebarXPath(string $sidebar): DOMXPath
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$sidebar);

    return new DOMXPath($dom);
}

/** Destinos do submenu de um grupo do produto (`x-sidebar.grupo-produto`), na ordem. */
function grupoProdutoHrefs(string $sidebar, string $familia): array
{
    $links = sidebarXPath($sidebar)->query('//*[@data-grupo-produto="'.$familia.'"]//a[@data-sidebar-group-item]');

    return array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($links));
}

/**
 * Sidebar: Monitoramento voltou para a sidebar em 2026-11-26, como tela do grupo Consultas (a faixa
 * de abas sob a topbar saiu e o grupo flyout virou o caminho até cada tela do assunto).
 */
it('Monitoramento é uma tela do grupo Consultas', function () {
    $sidebar = sidebarDe(User::factory()->trialAtivo()->create());

    expect(grupoProdutoHrefs($sidebar, 'consultas'))->toContain('/app/monitoramento');
});

it('sidebar leva direto às listagens e mantém o cadastro nos cabeçalhos', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('href="/app/clientes" data-link data-sidebar-link')
        ->toContain('href="/app/participantes" data-link data-sidebar-link')
        ->not->toContain('href="/app/cliente/novo"')
        ->not->toContain('href="/app/participante/novo"');

    actingAs($user)->get('/app/clientes')
        ->assertOk()
        ->assertSee('href="/app/cliente/novo"', false)
        ->assertSee('Novo Cliente');

    actingAs($user)->get('/app/participantes')
        ->assertOk()
        ->assertSee('href="/app/participante/novo"', false)
        ->assertSee('Novo Participante');
});

it('sidebar esconde Buscar Notas quando a busca avulsa está desabilitada', function () {
    config()->set('clearance.busca_avulsa.habilitada', false);
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->not->toContain('/app/clearance/buscar');
});

it('sidebar mostra Buscar Notas quando a busca avulsa está habilitada', function () {
    config()->set('clearance.busca_avulsa.habilitada', true);
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->toContain('\\/app\\/clearance\\/buscar');
});

it('Consultas é grupo com as telas do assunto', function () {
    $sidebar = sidebarDe(User::factory()->trialAtivo()->create());
    $hrefs = grupoProdutoHrefs($sidebar, 'consultas');

    expect($sidebar)->toContain('popovertarget="sidebar-grupo-consultas"')
        ->not->toContain('data-sidebar-atalho');
    expect($hrefs[0])->toBe('/app/consultas')
        ->and($hrefs)->toContain('/app/consulta/historico')->toContain('/app/monitoramento');
});

it('gatilho do grupo nasce ativo na tela do assunto', function () {
    $sidebar = sidebarDe(User::factory()->trialAtivo()->create(), '/app/consulta/historico');
    $gatilho = sidebarXPath($sidebar)->query('//*[@data-grupo-produto="consultas"]//*[@data-sidebar-group-trigger]')->item(0);

    expect($gatilho)->not->toBeNull()
        ->and($gatilho->getAttribute('class'))->toContain('sidebar__group-trigger--active');
});

it('AbasConta::caminhosAtivos dá prefixos de detalhe', function () {
    expect(\App\Support\AbasConta::caminhosAtivos('consultas')['nova'])->toBe('/app/consulta,/app/consultas')
        ->and(\App\Support\AbasConta::caminhosAtivos('clearance')['dashboard'])->toBe('/app/clearance')
        ->and(\App\Support\AbasConta::caminhosAtivos('inteligencia')['dashboard'])->toBe('/app/bi')
        ->and(\App\Support\AbasConta::caminhosAtivos('conta'))->toBe([]);
});

it('grupo com um filho vira link direto e sem filho some', function () {
    $contexto = Mockery::mock(\App\Support\AccountContext::class);
    $contexto->shouldReceive('permits')->andReturnUsing(fn ($modulo) => $modulo === 'consultas');
    app()->instance(\App\Support\AccountContext::class, $contexto);

    $um = \Illuminate\Support\Facades\Blade::render('<x-sidebar.grupo-produto familia="inteligencia" titulo="Inteligência" />');
    $nenhum = \Illuminate\Support\Facades\Blade::render('<x-sidebar.grupo-produto familia="notas" titulo="Notas fiscais" />');

    expect($um)->not->toContain('popover="auto"')->toContain('href="/app/score-risco"')->toContain('data-sidebar-link')
        ->and(trim($nenhum))->toBe('');
});

it('esconde o pill quando pill-until já passou', function () {
    $vencido = \Illuminate\Support\Facades\Blade::render(
        '<x-sidebar.item href="/x" pill="Novo" pill-until="2020-01-01">X</x-sidebar.item>'
    );
    $vigente = \Illuminate\Support\Facades\Blade::render(
        '<x-sidebar.item href="/x" pill="Novo" pill-until="2999-01-01">X</x-sidebar.item>'
    );
    $grupoVencido = \Illuminate\Support\Facades\Blade::render(
        '<x-sidebar.group-item href="/x" pill="Novo" pill-until="2020-01-01">X</x-sidebar.group-item>'
    );

    expect($vencido)->not->toContain('Novo')
        ->and($vigente)->toContain('Novo')
        ->and($grupoVencido)->not->toContain('Novo');
});

it('sidebar traz os elementos de scroll fade no nav', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->toContain('sidebar__nav-wrap')
        ->toContain('sidebar__nav-fade--top')
        ->toContain('sidebar__nav-fade--bottom');
});

it('Fiscal tem quatro grupos na visão contador', function () {
    $sidebar = sidebarDe(User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'contador']]));

    expect(array_column(\App\Support\AbasConta::para('fiscal'), 'label'))
        ->toBe(['Notas', 'Importação', 'Clearance', 'Inteligência']);
    expect(grupoProdutoHrefs($sidebar, 'notas'))->toBe(['/app/notas', '/app/notas/dashboard', '/app/catalogo'])
        ->and(grupoProdutoHrefs($sidebar, 'importacao'))->toBe(['/app/importacao/efd', '/app/importacao/xml', '/app/importacao/historico'])
        ->and(grupoProdutoHrefs($sidebar, 'clearance'))->toContain('/app/clearance/notas')
        ->and(grupoProdutoHrefs($sidebar, 'inteligencia'))->toContain('/app/resumo-fiscal');
});

/**
 * Refatoração 2026-07-28 (docs/plataforma/sidebar.md): a sidebar não cabia na tela — 1037px de nav
 * contra 533px visíveis num 1440x800, com CONSULTAS (o destino mais usado) abaixo da dobra nas
 * DUAS visões. Os testes abaixo cravam a estrutura que resolveu isso.
 */
it('CONTENCIOSO morreu e o painel de consulta aparece uma única vez na sidebar', function () {
    $advogado = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]);
    $contador = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'contador']]);

    foreach ([$advogado, $contador] as $user) {
        $sidebar = sidebarDe($user);

        expect($sidebar)->not->toContain('CONTENCIOSO')
            // era duplicação de rótulo, não de destino: as duas seções apontavam pro mesmo href
            ->and(substr_count($sidebar, 'href="/app/consultas"'))->toBe(1);
    }
});

it('Processos é grupo e absorve Acervo, Vigilância e Prazos', function () {
    $sidebar = sidebarDe(User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]));

    expect(grupoProdutoHrefs($sidebar, 'processos'))
        ->toBe(['/app/processos', '/app/processos/acervo', '/app/vigilancia', '/app/prazos'])
        ->and(substr_count($sidebar, 'href="/app/prazos"'))->toBe(1)
        ->and(substr_count($sidebar, 'href="/app/vigilancia"'))->toBe(1);
    $soltos = sidebarXPath($sidebar)->query('//a[@data-sidebar-link and (@href="/app/oab" or @href="/app/calculos")]');
    expect($soltos->length)->toBe(2);
});

it('Cálculos e OAB são exclusivos do menu de advogado', function () {
    foreach (['advogado', 'contador', 'imobiliaria'] as $visao) {
        $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]);
        $sidebar = sidebarDe($user);
        expect(str_contains(sidebarSectionTag($sidebar, 'direito'), 'hidden'))->toBe($visao !== 'advogado');
        expect($sidebar)->toContain('href="/app/calculos"')->toContain('href="/app/oab"')
            ->toContain('data-active-paths="/app/atualizacao-judicial,/app/custo-processo,/app/calculo-judicial"');
    }
});

it('menu tem grupos discretos e mantém destinos da conta no rodapé', function () {
    $sidebar = sidebarDe(User::factory()->trialAtivo()->create());
    $nav = substr($sidebar, strpos($sidebar, '<nav'), strpos($sidebar, '</nav>') - strpos($sidebar, '<nav'));
    expect($nav)->toContain('sidebar__block-heading')->toContain('Organização')->not->toContain('href="/app/status"')
        ->not->toContain('href="/app/apis"')->not->toContain('href="/app/minha-empresa"')
        ->not->toContain('href="/app/bens"');
    // A API saiu do rodapé em 18/10/2026: vive no portal próprio (PortalApi), fora da sidebar.
    foreach (['/app/status', '/app/minha-empresa'] as $rota) {
        expect(substr($sidebar, strpos($sidebar, 'sidebar__user-menu')))->toContain('href="'.$rota.'"');
    }
});

it('visões escondem seções de outros verticais sem remover destinos do DOM', function () {
    foreach (['advogado', 'imobiliaria', 'contador'] as $visao) {
        $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]);
        $sidebar = sidebarDe($user);
        expect($sidebar)->not->toContain('sidebar__section--collapsible')
            ->toContain('href="/app/notas"')->toContain('href="/app/processos"');
        $destinos = array_column(\App\Support\PaletteRegistry::build($user), 'href');
        expect($destinos)->toContain('/app/participantes', '/app/importacao/efd', '/app/processos/acervo');
        foreach (User::secoesAbertasPara($visao) as $chave => $visivel) {
            $tag = sidebarSectionTag($sidebar, $chave);
            expect($tag)->not->toBe('');
            expect(str_contains($tag, 'hidden'))->toBe(! $visivel);
        }
    }
});

it('mostra só a visão atual e abre opções pela engrenagem fora do nav', function () {
    $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]);
    $sidebar = sidebarDe($user);
    expect(substr_count($sidebar, 'data-vision-current'))->toBe(1)
        ->and($sidebar)->toContain('data-vision-toggle aria-expanded="false"')
        ->toContain('data-sidebar-visao hidden')
        ->toContain('data-visao="advogado"')->toContain('data-visao="imobiliaria"')->toContain('data-visao="contador"');
    expect(strpos($sidebar, 'data-vision-current'))->toBeLessThan(strpos($sidebar, 'sidebar__nav-wrap'));
});

it('prioriza advogado antes de contador no seletor de visão', function () {
    $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]);
    $sidebar = sidebarDe($user);

    $faixaIni = strpos($sidebar, 'sidebar__vision-popover');
    $faixa = substr($sidebar, $faixaIni, strpos($sidebar, '</form>', $faixaIni) - $faixaIni);

    expect(strpos($faixa, 'data-visao="advogado"'))
        ->toBeLessThan(strpos($faixa, 'data-visao="contador"'));
});

it('a visão ativa é a única marcada, e o bloco antigo do menu do usuário sumiu', function () {
    foreach (['contador', 'advogado', 'imobiliaria'] as $visao) {
        $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]);
        $sidebar = sidebarDe($user);

        $faixaIni = strpos($sidebar, 'sidebar__vision-popover');
        $faixa = substr($sidebar, $faixaIni, strpos($sidebar, '</form>', $faixaIni) - $faixaIni);
        $ativo = substr($faixa, strpos($faixa, 'data-visao="'.$visao.'"'), 200);

        expect($ativo)->toContain('aria-pressed="true"')
            ->not->toContain('sidebar__visao-btn');

        // Dois controles pro mesmo estado divergem: o rodapé não pode ter uma segunda cópia.
        $rodape = substr($sidebar, strpos($sidebar, 'sidebar__user-menu'));
        expect($rodape)->not->toContain('>Visão<')
            ->not->toContain('name="visao"');
    }
});

it('salvar visão por AJAX devolve quais seções ficam abertas', function () {
    $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'contador']]);

    // O JS aplica `secoes` sem reload; a regra de empacotamento fica no User, não numa cópia lá.
    actingAs($user)->postJson('/app/visao', ['visao' => 'advogado'])
        ->assertOk()
        ->assertJson(['success' => true, 'visao' => 'advogado', 'secoes' => ['fiscal' => false, 'direito' => true]]);

    actingAs($user)->postJson('/app/visao', ['visao' => 'imobiliaria'])
        ->assertOk()
        ->assertJson(['secoes' => ['fiscal' => false, 'direito' => false]]);

    actingAs($user)->postJson('/app/visao', ['visao' => 'contador'])
        ->assertOk()
        ->assertJson(['secoes' => ['fiscal' => true, 'direito' => false]]);
});

/**
 * A troca precisa ser instantânea: esperar o POST voltar pra marcar o chip fazia a faixa parecer
 * travada. O JS pinta no clique lendo `data-secoes` do próprio chip — se o atributo sumir do
 * blade, a troca volta a depender do roundtrip em silêncio.
 */
it('cada chip carrega o empacotamento da sua visão, pra troca não esperar o POST', function () {
    $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'contador']]);
    $sidebar = sidebarDe($user);

    $faixaIni = strpos($sidebar, 'sidebar__vision-popover');
    $faixa = substr($sidebar, $faixaIni, strpos($sidebar, '</form>', $faixaIni) - $faixaIni);

    foreach (User::VISOES as $visao) {
        $chip = substr($faixa, strpos($faixa, 'data-visao="'.$visao.'"'));
        $chip = substr($chip, 0, strpos($chip, '</button>'));

        // Mesma fonte da resposta AJAX (User::secoesAbertasPara): o JS não guarda cópia da regra.
        expect($chip)->toContain(e(json_encode(User::secoesAbertasPara($visao))));
    }

    // O que o chip promete tem de ser o que o POST confirma — divergir aqui pinta a seção
    // errada por um instante e depois corrige, que é pior que a lentidão original.
    actingAs($user)->postJson('/app/visao', ['visao' => 'advogado'])
        ->assertOk()
        ->assertJson(['secoes' => User::secoesAbertasPara('advogado')]);
});

it('Alertas não vive mais na sidebar: o sino é da topbar', function () {
    $user = User::factory()->trialAtivo()->create();
    // Mesma chave do TopbarComposer — o que se testa aqui é o render, não a contagem.
    \Illuminate\Support\Facades\Cache::put("topbar:alertas_ativos:{$user->id}", 3, 60);

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();
    $sidebar = sidebarHtml($html);

    // Um controle só para o mesmo contador: a sidebar não repete o sino (docs/plataforma/topbar.md).
    expect($sidebar)->not->toContain('href="/app/alertas"')
        ->and($html)->toContain('data-topbar-alertas')
        ->toContain('>3</span>');
});

it('Arquivos encerra o menu principal e Status fica no rodapé', function () {
    $sidebar = sidebarDe(User::factory()->trialAtivo()->create());
    expect(strpos($sidebar, 'href="/app/arquivos"'))->toBeLessThan(strpos($sidebar, '</nav>'))
        ->and(strpos($sidebar, 'href="/app/status"'))->toBeGreaterThan(strpos($sidebar, '</nav>'));
});

it('rota fiscal permanece acessível sem revelar FISCAL ao advogado', function () {
    $advogado = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]);

    $sidebar = sidebarDe($advogado, '/app/clearance/dashboard');
    $secao = sidebarSectionTag($sidebar, 'fiscal');

    // `data-auto-open` entrega o controle pro setActiveLink: fecha quando o ativo sair daqui.
    expect($secao)->toContain('hidden')->not->toContain('data-auto-open');
});

it('rota processual permanece acessível sem revelar DIREITO fora da visão', function () {
    foreach (['contador', 'imobiliaria'] as $visao) {
        $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]);
        $sidebar = sidebarDe($user, '/app/processos/acervo');
        $secao = sidebarSectionTag($sidebar, 'direito');

        expect($secao)->toContain('hidden')->not->toContain('data-auto-open');
    }
});

it('Inteligência Fiscal conserva seus cinco destinos na navegação interna', function () {
    expect(array_column(\App\Support\AbasConta::para('inteligencia'), 'href'))->toBe([
        '/app/bi/dashboard', '/app/score-risco', '/app/bi/catalogo-itens', '/app/bi/cruzamentos', '/app/resumo-fiscal',
    ]);
});

/**
 * A faixa da marca é logo + nome, e só (2026-08-16). O subtítulo "Gestão integrada" saiu: era a
 * segunda linha que obrigava a faixa a ter piso de 64px para absorver a quebra, e no rail não
 * havia estado em que aparecesse. O nome vem de `Marca::nome()` (= `APP_NAME`) e nunca literal —
 * era escrito à mão aqui enquanto domínio e marca já tinham migrado para OficialData.
 */
it('marca mostra o nome da plataforma sem subtítulo e sem literal fiscal', function () {
    $user = User::factory()->trialAtivo()->create();
    $sidebar = sidebarDe($user);

    expect($sidebar)
        ->toContain(\App\Support\Marca::nome())
        ->not->toContain('Gestão integrada')
        ->not->toContain('sidebar__brand-subtitle')
        ->not->toContain('Painel Fiscal');
});

it('group-item carrega o cadeado do gate bi_completo pra dentro do submenu', function () {
    $comLock = \Illuminate\Support\Facades\Blade::render(
        '<x-sidebar.group-item href="/app/bi/cruzamentos" pill="Novo" pill-until="2999-01-01" :lock="true">Cruzamentos</x-sidebar.group-item>'
    );
    $semLock = \Illuminate\Support\Facades\Blade::render(
        '<x-sidebar.group-item href="/app/bi/cruzamentos" pill="Novo" pill-until="2999-01-01" :lock="false">Cruzamentos</x-sidebar.group-item>'
    );

    // Cadeado vence o pill (mesma regra do x-sidebar.item) e o link continua real: a tela
    // abre em paywall, não vira botão morto.
    expect($comLock)->toContain('data-lock-pill')
        ->not->toContain('Novo')
        ->and($comLock)->toContain('href="/app/bi/cruzamentos"')
        ->and($semLock)->toContain('Novo')
        ->not->toContain('data-lock-pill');
});

it('menu do usuário tem 1 destino por assunto, sem headings de bloco', function () {
    $user = User::factory()->trialAtivo()->create(['is_admin' => false]);

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    // As 8 telas viraram abas de /app/perfil e /app/saldo — o rodapé escolhe o ASSUNTO.
    expect($html)
        ->toContain('href="/app/perfil"')
        ->toContain('href="/app/suporte"')
        ->not->toContain('sidebar__user-menu-heading')
        ->not->toContain('>Conta</div>')
        ->not->toContain('>Financeiro</div>')
        ->not->toContain('>Admin</div>');

    // Financeiro saiu do menu de propósito: a porta dele é o chip de saldo da topbar.
    // (`/app/planos` só sobrevive aqui no cartão de trial, que é outra coisa.)
    expect($html)
        ->not->toContain('href="/app/faixa-comercial"')
        ->not->toContain('href="/app/perfil/equipe" data-link data-sidebar-user-link');
});

it('as abas de Minha conta cobrem as 4 telas, na ordem', function () {
    $user = User::factory()->trialAtivo()->create(['is_admin' => false]);

    $html = actingAs($user)->get('/app/perfil')->assertOk()->getContent();
    $html = substr($html, strpos($html, '</aside>'));

    $perfil = strpos($html, 'href="/app/perfil"');
    $equipe = strpos($html, 'href="/app/perfil/equipe"');
    $privacidade = strpos($html, 'href="/app/perfil/privacidade"');
    $configuracoes = strpos($html, 'href="/app/perfil/configuracoes"');

    expect($perfil)->not->toBeFalse()
        ->and($equipe)->not->toBeFalse()
        ->and($privacidade)->not->toBeFalse()
        ->and($configuracoes)->not->toBeFalse()
        ->and($perfil)->toBeLessThan($equipe)
        ->and($equipe)->toBeLessThan($privacidade)
        ->and($privacidade)->toBeLessThan($configuracoes);

    // O `<h1>` é a FAMÍLIA; quem nomeia a tela é a aba ativa.
    expect($html)->toContain('Minha conta')->toContain('aria-current="page"');
});

it('as abas de assinatura cobrem saldo, consumo e planos', function () {
    $user = User::factory()->trialAtivo()->create(['is_admin' => false]);

    $html = actingAs($user)->get('/app/saldo')->assertOk()->getContent();

    expect($html)
        ->toContain('Assinatura e saldo')
        ->toContain('href="/app/saldo"')
        ->toContain('href="/app/faixa-comercial"')
        ->toContain('href="/app/planos"');
});

it('as URIs antigas das telas de conta respondem 301 para a aba', function () {
    $user = User::factory()->trialAtivo()->create();

    actingAs($user)->get('/app/conta')->assertRedirect('/app/perfil');
    actingAs($user)->get('/app/conta/configuracoes')->assertRedirect('/app/perfil/configuracoes');
    actingAs($user)->get('/app/conta/privacidade')->assertRedirect('/app/perfil/privacidade');
    actingAs($user)->get('/app/conta/equipe')->assertRedirect('/app/perfil/equipe');

    // As pré-abas (anteriores a 2026-08-17) também seguem respondendo, agora direto no destino
    // final — sem 301 encadeado.
    actingAs($user)->get('/app/configuracoes')->assertRedirect('/app/perfil/configuracoes');
    actingAs($user)->get('/app/privacidade')->assertRedirect('/app/perfil/privacidade');
    actingAs($user)->get('/app/equipe')->assertRedirect('/app/perfil/equipe');
});

it('menu do usuário mostra uma única entrada para o Console', function () {
    $user = User::factory()->trialAtivo()->create(['is_admin' => true]);

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->toContain('href="/app/admin"')
        ->toContain('>Admin</span>')
        ->not->toContain('>Marketing</span>')
        ->not->toContain('href="/app/admin/usuarios"')
        ->not->toContain('href="/app/admin/comercial"')
        ->not->toContain('href="/app/admin/planos"')
        ->not->toContain('Admin: Usuários')
        ->not->toContain('Admin: Comercial')
        ->not->toContain('Admin: Planos');
});

/**
 * Sidebar retrátil (2026-08-15): rail de 64px que expande no hover POR CIMA do conteúdo.
 * Substitui o recolhimento por clique removido em `b6c2c157` — aquele encolhia a própria
 * `<aside>` (refluindo a página) e escondia rótulo com `display:none` (mudando a altura da
 * linha). Aqui a `<aside>` é só a pegada e quem cresce é o `.sidebar__panel` absoluto.
 */
it('renderiza a sidebar como pegada + painel e preserva o controle do drawer mobile', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();
    $sidebar = sidebarHtml($html);

    expect($sidebar)
        // O painel é o primeiro filho do <aside>: sem ele a expansão empurraria o conteúdo.
        ->toContain('<div class="sidebar__panel">')
        // Drawer mobile intacto.
        ->toContain('id="sidebar-close-btn"')
        // O botão de fixar saiu em 2026-08-16 e o rail virou o único modo do desktop.
        ->not->toContain('id="sidebar-pin-btn"')
        ->and($html)
        ->toContain('id="sidebar-open-btn"')
        // O estado é escrito antes da pintura, senão a página nasce expandida e encolhe.
        ->toContain("classList.add('sidebar-rail')")
        // Sem o botão não há como desfazer a preferência: quem tivesse 'fixa' gravado ficaria
        // preso na sidebar fixa para sempre. A chave deixou de ser lida.
        ->not->toContain('sidebar.modo')
        // Nada do recolhimento antigo pode voltar junto.
        ->not->toContain('id="sidebar-collapse-btn"')
        ->not->toContain("localStorage.getItem('sidebar:collapsed')")
        ->not->toContain('sidebar-collapsed');
});

/**
 * No rail o chip ativo mostra ÍCONE, não a inicial: em 40px úteis "Advogado" vira "Adv…" e um
 * "A" solto não diz nada a quem abriu o produto hoje. Um ícone por visão, e nenhum no header
 * (lá o rótulo cabe por extenso).
 */
it('dá um ícone a cada visão na faixa da sidebar, e nenhum no header', function () {
    $user = User::factory()->trialAtivo()->create();

    // O seletor no header só existe no painel (`?painel=1`); `/app/dashboard` é o Início desde 12/10/2026.
    $html = actingAs($user)->get('/app/dashboard?painel=1')->assertOk()->getContent();
    $sidebar = sidebarHtml($html);

    // 3 visões = 3 ícones dentro do <aside>.
    expect(substr_count($sidebar, 'data-vision-current'))->toBe(1)
        ->and($sidebar)->not->toContain('data-inicial');

    // O seletor do header é o MESMO componente e não pode herdar o ícone.
    $header = substr($html, strpos($html, '</aside>'));
    expect($header)->toContain('visao-chip')
        ->not->toContain('sidebar__visao-icone');
});

/**
 * No rail o título da seção some por opacidade e sobraria um vão de 24px — e, na seção
 * `<details>`, um chevron sozinho sem dizer de quê. A sigla ocupa esse vão. `short` existe
 * porque as 3 primeiras letras nem sempre servem: "PAINEL" viraria "PAI".
 */
/**
 * O rail NÃO representa a seção (2026-08-16). Passou por sigla de 3 letras (PNL/CNS/DIR/FIS/CAD)
 * e por ícone sólido de 15px; as duas saíram porque precisavam entrar e sair de cena durante a
 * mudança de largura, e isso lia como um segundo movimento disputando com o painel. Quem orienta
 * no rail é a coluna de ícones dos ITENS.
 */
it('não representa a seção no rail — nem sigla, nem ícone', function () {
    $user = User::factory()->trialAtivo()->create();

    $sidebar = sidebarHtml(actingAs($user)->get('/app/dashboard')->assertOk()->getContent());

    expect($sidebar)->not->toContain('sidebar__section-sigla');

    foreach (['PNL', 'CNS', 'DIR', 'FIS', 'CAD'] as $sigla) {
        expect($sidebar)->not->toContain('>'.$sigla.'</span>');
    }

    // A lista minimalista não tem títulos de seção no HTML.
    foreach (['PAINEL', 'CONSULTAS', 'DIREITO', 'FISCAL', 'CADASTROS'] as $titulo) {
        expect($sidebar)->not->toContain('>'.$titulo.'<');
    }
});

/**
 * Contagem do item = MESMA PEÇA do contador de alertas da faixa (2026-08-16): pílula única,
 * ancorada no ícone, igual nos dois estados. O `.sidebar__item-badge-dot` que existiu por algumas
 * horas era a tentativa de ter dois elementos trocando de opacidade — o defeito era o badge MUDAR,
 * não o instante em que mudava.
 */
it('mostra a contagem do item como peça única, sem dot de rail', function () {
    $user = User::factory()->trialAtivo()->create();

    $sidebar = sidebarHtml(actingAs($user)->get('/app/dashboard')->assertOk()->getContent());

    expect($sidebar)->not->toContain('sidebar__item-badge-dot');
});

/**
 * Rótulo escondido por `display` mudaria a altura da linha (invariante 2) e, pior, `display`
 * agendado troca no instante 0 quando VEM de `none`: o elemento pipoca no meio da expansão.
 * O rail esconde por largura/opacidade — nenhuma regra de `display` para esses quatro.
 */
it('não esconde rótulo, sigla nem botão do rail com display:none', function () {
    $css = file_get_contents(base_path('resources/css/app.css'));

    $rail = substr($css, strpos($css, 'SIDEBAR RETRÁTIL'));
    $rail = substr($rail, 0, strpos($rail, 'mobile-auth-topbar'));

    foreach ([
        'sidebar__logout-label',
        'sidebar__pin-btn',
        'sidebar__visao-icone',
        'sidebar__section-sigla',
    ] as $alvo) {
        foreach (explode($alvo, $rail) as $i => $trecho) {
            if ($i === 0) {
                continue;
            }
            $bloco = substr($trecho, 0, (int) strpos($trecho, '}'));
            expect($bloco)->not->toContain('display: none');
        }
    }
});

/**
 * `:focus-within` travava o rail aberto: clicar num item deixa o foco nele, e foco não se perde
 * quando o mouse vai embora — depois do primeiro clique no menu, a sidebar só retraía com um
 * clique fora. Quem expande é o foco de TECLADO, via classe posta pelo layout.js.
 */
it('não expande o rail por foco de clique — só por hover ou teclado', function () {
    $css = file_get_contents(base_path('resources/css/app.css'));

    $rail = substr($css, strpos($css, 'SIDEBAR RETRÁTIL'));
    $rail = substr($rail, 0, strpos($rail, '.mobile-auth-topbar {'));

    // Nenhuma REGRA do rail pode reagir a `:focus-within` (nem no `:not()` do estado fechado).
    // Os comentários saem antes: o bloco explica justamente por que o seletor foi abandonado.
    // O recorte começa no `@media` porque o `/*` do cabeçalho abre ANTES de "SIDEBAR RETRÁTIL"
    // — sem a abertura, o strip de comentário não casaria com ele.
    $regras = preg_replace('#/\*.*?\*/#s', '', substr($rail, (int) strpos($rail, '@media')));
    expect(preg_match('/\.sidebar[^{,]*:focus-within/', $regras))->toBe(0);

    // O par que o rail usa: hover para o mouse, classe para o teclado.
    expect($rail)->toContain('.sidebar:is(.sidebar--teclado, .sidebar--conta)')
        ->and($rail)->toContain('.sidebar:not(:hover):not(.sidebar--teclado)');

    // E quem põe/tira a classe é o layout.js, olhando `:focus-visible`.
    $js = file_get_contents(public_path('js/layout.js'));
    expect($js)->toContain("matches(':focus-visible')")
        ->and($js)->toContain("classList.toggle('sidebar--teclado'")
        ->and($js)->toContain("classList.remove('sidebar--teclado')");
});

it('limita a marca do header mobile e usa no nome a fonte dos preços dos kits', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();
    $inicio = strpos($html, '<div class="mobile-auth-topbar">');
    $fim = strpos($html, '<!-- Toast Container -->', $inicio ?: 0);

    expect($inicio)->not->toBeFalse()
        ->and($fim)->not->toBeFalse();

    $topbar = substr($html, $inicio, $fim - $inicio);

    expect($topbar)
        ->toContain('brand-lockup--xs')
        ->toContain('brand-lockup__mark mobile-auth-topbar__brand-logo')
        // O arquivo da marca é 512×512; dimensões intrínsecas evitam o flash gigante
        // antes do CSS terminar de carregar no mobile.
        ->toContain('width="26" height="26"');

    $css = file_get_contents(resource_path('css/app.css'));
    $regraNome = substr($css, strpos($css, '.brand-lockup__name {'), 360);
    $regraLogoMobile = substr($css, strpos($css, '.mobile-auth-topbar__brand-logo {'), 420);

    expect($regraNome)->toContain('font-family: var(--font-mono')
        ->and($regraLogoMobile)
        ->toContain('max-width: 2.75rem')
        ->toContain('max-height: 2.75rem');
});

it('a ficha do cliente leva aos participantes dele', function () {
    $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'contador']]);
    $cliente = \App\Models\Cliente::create([
        'user_id' => $user->id, 'nome' => 'Cliente Sidebar', 'razao_social' => 'Cliente Sidebar',
        'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'ativo' => true,
    ]);
    \App\Models\Participante::create([
        'user_id' => $user->id, 'cliente_id' => $cliente->id,
        'documento' => '22333444000155', 'razao_social' => 'Participante Sidebar',
    ]);
    actingAs($user)->get('/app/cliente/'.$cliente->id)->assertOk()
        ->assertSee(route('app.participantes', ['cliente' => $cliente->id]), false);
    actingAs($user)->get('/app/participantes?cliente='.$cliente->id)->assertOk();
});

it('mostra exatamente os destinos diários de cada visão na ordem', function () {
    config(['busca_bens.publica' => true, 'busca_bens.acervo_publico' => true, 'relatorios.liberado_para' => 'todos']);
    // Link direto = href; grupo flyout = alvo do popover (o gatilho é botão, não navega).
    $topo = ['/app/dashboard', '/app/assistente', 'sidebar-grupo-consultas', '/app/investigacao', 'sidebar-grupo-relatorios'];
    $organizacao = ['/app/mensagens', '/app/tarefas', '/app/perfil/equipe', '/app/clientes', '/app/participantes', '/app/arquivos'];
    $esperados = [
        'advogado' => [...$topo, '/app/bens', 'sidebar-grupo-processos', '/app/oab', '/app/calculos', ...$organizacao],
        'imobiliaria' => [...$topo, '/app/bens', 'sidebar-grupo-processos', ...$organizacao],
        'contador' => [...$topo, 'sidebar-grupo-notas-fiscais', 'sidebar-grupo-importacao', 'sidebar-grupo-clearance', 'sidebar-grupo-inteligencia', ...$organizacao],
    ];
    foreach ($esperados as $visao => $destinos) {
        $html = sidebarDe(User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]));
        $alvos = sidebarXPath($html)->query('//nav//*[((self::a and @data-sidebar-link) or @data-sidebar-group-trigger) and not(ancestor::*[@hidden])]');
        expect(array_map(fn ($n) => $n->getAttribute('href') ?: $n->getAttribute('popovertarget'), iterator_to_array($alvos)))->toBe($destinos);
    }
});

it('abas fiscais respeitam módulos e dão uma entrada válida ao acesso restrito', function () {
    $contexto = Mockery::mock(\App\Support\AccountContext::class);
    $contexto->shouldReceive('permits')->andReturnUsing(fn ($modulo) => $modulo === 'consultas');
    app()->instance(\App\Support\AccountContext::class, $contexto);
    expect(\App\Support\AbasConta::para('fiscal'))->toBe([
        ['id' => 'inteligencia', 'label' => 'Inteligência', 'href' => '/app/score-risco'],
    ]);
    expect(\App\Support\AbasConta::para('notas'))->toBe([]);
});

/** A faixa de abas sob a topbar saiu em 2026-11-26: as telas do assunto ficam no grupo da sidebar. */
it('telas do produto não têm mais faixa de abas', function () {
    config(['relatorios.liberado_para' => 'todos']);
    $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'contador']]);
    foreach (['/app/consultas', '/app/consulta/historico', '/app/processos', '/app/prazos', '/app/notas', '/app/clearance/dashboard', '/app/relatorios/historico'] as $rota) {
        foreach ([[], ['X-Requested-With' => 'XMLHttpRequest']] as $cabecalhos) {
            expect(actingAs($user)->get($rota, $cabecalhos)->assertOk()->getContent())->not->toContain('data-abas-produto');
        }
    }
});

it('Investigação some do menu quando a janela do canvas está fechada', function () {
    config(['busca_bens.publica' => false]);
    $sidebar = sidebarDe(User::factory()->trialAtivo()->create());
    expect($sidebar)->not->toContain('href="/app/investigacao"');

    config(['busca_bens.publica' => true]);
    foreach (['advogado', 'imobiliaria', 'contador'] as $visao) {
        $sidebar = sidebarDe(User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]));
        expect($sidebar)->toContain('href="/app/investigacao"');
    }
});

it('Bens aparece só para advogado e imobiliária, e só com o acervo aberto ao ator', function () {
    config(['busca_bens.publica' => true, 'busca_bens.acervo_publico' => false]);
    $fechado = sidebarDe(User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]));
    expect($fechado)->not->toContain('href="/app/bens"');

    // Admin enxerga o acervo com a janela pública fechada — o item segue o mesmo gate.
    $admin = sidebarDe(User::factory()->trialAtivo()->create(['is_admin' => true, 'dashboard_prefs' => ['visao' => 'advogado']]));
    expect($admin)->toMatch('#<[^>]+data-sidebar-visoes="advogado imobiliaria"[^>]*>\s*<a[^>]+href="/app/bens"#');

    config(['busca_bens.acervo_publico' => true]);
    foreach (['advogado' => false, 'imobiliaria' => false, 'contador' => true] as $visao => $escondido) {
        $sidebar = sidebarDe(User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]));
        preg_match('#<div([^>]*)data-sidebar-visoes="advogado imobiliaria"([^>]*)>\s*<a[^>]+href="/app/bens"#', $sidebar, $m);
        expect($m)->not->toBeEmpty()
            ->and(str_contains($m[1].$m[2], 'hidden'))->toBe($escondido);
    }
});

it('grupos do produto têm a mesma tipografia e flyout dos grupos do console', function () {
    $css = file_get_contents(public_path('css/sidebar.css'));
    $regra = fn (string $seletor) => preg_match('/(^|\n)'.preg_quote($seletor, '/').'\s*\{([^}]*)\}/', $css, $m) ? $m[2] : '';

    expect($regra('.sidebar__nav :is(.sidebar__group-trigger, .sidebar__group-menu-item)'))
        ->toContain('min-height: 44px')->toContain('font-size: 16px');
    expect($regra('.sidebar__flyout-title'))->toContain('font-size: 16px');
});

it('sem Popover API os grupos viram lista aberta e o JS não usa :popover-open sem checar suporte', function () {
    $css = file_get_contents(public_path('css/sidebar.css'));
    // Comentários citam o seletor de propósito; só código conta.
    $js = preg_replace('#^\s*//.*$#m', '', file_get_contents(public_path('js/layout.js')));

    // Safari/iOS < 17 ignora o atributo `popover`: sem esta regra todo submenu nasce visível,
    // fixo e empilhado sobre o nav, e o botão do grupo não faz nada.
    expect($css)->toMatch('/@supports not selector\(:popover-open\)\s*\{[^@]*\.sidebar__flyout\s*\{[^}]*position:\s*static/');
    // `:popover-open` em seletor dá SyntaxError nesses navegadores e derruba o handler inteiro.
    preg_match_all('/:popover-open/', $js, $usos, PREG_OFFSET_CAPTURE);
    foreach ($usos[0] as [, $pos]) {
        $antes = substr($js, max(0, $pos - 400), 400);
        expect($antes)->toContain('suportaPopover');
    }
});
