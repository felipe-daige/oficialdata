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

function sidebarXPath(string $sidebar): DOMXPath
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$sidebar);

    return new DOMXPath($dom);
}

it('sidebar leva direto às listagens e mantém o cadastro nos cabeçalhos', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('href="/app/clientes" data-link data-sidebar-link')
        ->not->toContain('href="/app/participantes" data-link data-sidebar-link')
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

it('abas fiscais respeitam módulos e dão uma entrada válida ao acesso restrito', function () {
    $contexto = Mockery::mock(\App\Support\AccountContext::class);
    $contexto->shouldReceive('permits')->andReturnUsing(fn ($modulo) => $modulo === 'consultas');
    app()->instance(\App\Support\AccountContext::class, $contexto);
    expect(\App\Support\AbasConta::para('fiscal'))->toBe([
        ['id' => 'inteligencia', 'label' => 'Inteligência', 'href' => '/app/score-risco'],
    ]);
    expect(\App\Support\AbasConta::para('notas'))->toBe([]);
});

it('Investigação escolhe um destino liberado para o ator', function () {
    config(['busca_bens.publica' => false, 'busca_bens.acervo_publico' => false]);
    $user = User::factory()->trialAtivo()->create();
    expect(sidebarDe($user))->not->toContain('href="/app/investigacao"')->not->toContain('href="/app/bens"');

    config(['busca_bens.acervo_publico' => true]);
    expect(sidebarDe($user))->toContain('href="/app/bens"')->not->toContain('href="/app/investigacao"');

    config(['busca_bens.publica' => true]);
    foreach (['advogado', 'imobiliaria', 'contador'] as $visao) {
        $sidebar = sidebarDe(User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]));
        expect($sidebar)->toContain('href="/app/investigacao"');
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

it('mostra as mesmas ferramentas diárias em todas as visões', function (string $visao) {
    config(['busca_bens.publica' => true]);
    $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]);
    $sidebar = sidebarDe($user);
    $links = sidebarXPath($sidebar)->query('//nav//a[@data-sidebar-link]');
    expect(array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($links)))->toBe([
        '/app/dashboard', '/app/consultas', '/app/investigacao', '/app/relatorios', '/app/consulta/historico',
        '/app/assistente', '/app/processos', '/app/oab', '/app/calculos', '/app/tarefas',
        '/app/mensagens', '/app/clientes', '/app/arquivos', '/app/perfil/equipe',
    ]);
    expect($sidebar)->not->toContain('data-sidebar-visao', 'data-grupo-produto');
})->with(['advogado', 'contador', 'imobiliaria']);

it('reúne monitoramento e acervos em abas nas listagens', function () {
    config(['busca_bens.publica' => true, 'busca_bens.acervo_publico' => true]);
    $this->actingAs(User::factory()->trialAtivo()->create());
    foreach (['/app/consulta/historico' => '/app/monitoramento', '/app/investigacao' => '/app/bens',
        '/app/processos' => '/app/processos/acervo', '/app/clientes' => '/app/participantes'] as $rota => $aba) {
        $this->get($rota, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('data-abas-faixa', false)->assertSee('href="'.$aba.'" data-link data-no-active', false);
    }
});

it('orienta o cliente nos favoritos fiscais e mantém o acesso administrativo', function () {
    $this->actingAs(User::factory()->create());
    $this->get('/app/notas')->assertRedirect('/app/dashboard')->assertSessionHas('aviso_fiscal');
    $this->getJson('/app/notas')->assertGone();
    $this->post('/app/importacao/xml/importar')->assertGone();
    $this->get('/app/notas', ['Accept' => 'text/event-stream'])->assertGone();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/app/notas')->assertOk();
});

it('confere a identidade administrativa na sessão de impersonação fiscal', function (bool $admin) {
    $ator = User::factory()->create(['is_admin' => $admin]);
    $resposta = $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->withSession(['impersonator_id' => $ator->id])->get('/app/notas');
    $admin ? $resposta->assertOk() : $resposta->assertRedirect('/app/dashboard');
})->with([true, false]);

it('exibe o aviso do redirecionamento fiscal na página e na resposta parcial', function (bool $spa) {
    $this->actingAs(User::factory()->create());
    $headers = $spa ? ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'] : [];
    $this->get('/app/notas', $headers)->assertRedirect('/app/dashboard');
    $this->get('/app/dashboard', $headers)->assertOk()->assertSee('window.showToast(', false)
        ->assertSee('fiscal saiu da plataforma');
    $this->get('/app/dashboard', $headers)->assertDontSee('fiscal saiu da plataforma');
})->with([true, false]);
