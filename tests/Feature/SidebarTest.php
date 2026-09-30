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

/** Retorna a tag de abertura da seção quando ela é um <details>; null quando é seção fixa. */
function sidebarSectionDetailsTag(string $html, string $title): ?string
{
    $titulo = '<span class="sidebar__section-title">'.$title.'</span>';
    $tituloPos = strpos($html, $titulo);

    if ($tituloPos === false) {
        return null;
    }

    $detailsPos = strrpos(substr($html, 0, $tituloPos), '<details');
    if ($detailsPos === false) {
        return null;
    }

    $tagEnd = strpos($html, '>', $detailsPos);
    $tag = substr($html, $detailsPos, $tagEnd - $detailsPos + 1);

    return str_contains($tag, 'sidebar__section--collapsible') ? $tag : null;
}

/**
 * Sidebar: Monitoramento é um item único (2026-07-04) e aponta para `/app/monitoramento`, que
 * desde 2026-08-17 (F1) é o PAINEL — a tela que abre pelo que exige ação. A vitrine de contratação
 * que ocupou este endereço por um dia desceu para `/contratar` e saiu do menu: contratar
 * recorrência migra para a etapa 3 de `/app/consultas` na F2.
 *
 * O endereço no menu não muda desde a virada anterior; o que mudou foi quem responde por ele. O
 * item segue acendendo em `/historico` e `/contratar`: `setActiveLink` casa por prefixo.
 */
it('sidebar expõe Monitoramento como item único apontando pro painel', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)
        // Rótulo encurtado para "Monitoramento" em 2026-08-16.
        ->toContain('Monitoramento')
        ->toContain('href="/app/monitoramento" data-link data-sidebar-link')
        ->not->toContain('/app/monitoramento/painel')     // endereço morto do painel (301)
        ->not->toContain('/app/monitoramento/contratar')  // vitrine: fora do menu até a F2
        ->not->toContain('/app/monitoramento/clientes')   // submenu removido
        ->not->toContain('/app/monitoramento/historico');  // alcançado por botão no painel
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

    expect($html)->toContain('/app/clearance/buscar');
});

it('sidebar leva direto ao painel de consulta e ao histórico, que segue no cabeçalho da tela', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    // 2026-09-07: o histórico virou item de menu. Antes ele só existia no cabeçalho de
    // `/app/consultas` e no Ctrl+K — de qualquer outra tela, chegar num lote antigo custava uma
    // parada no painel de consulta. Pedido do usuário; a asserção anterior era o oposto desta.
    // 2026-09-09, também a pedido: ele deixou de ser LINHA e virou ATALHO no fim da linha da
    // Consulta — duas metades do mesmo produto não pedem duas linhas de menu. O destino é o
    // mesmo; o que mudou é a peça que o carrega.
    // O endereço é o canônico SINGULAR: `/app/consultas/historico` é redirect legado e casaria por
    // prefixo com `/app/consultas`, acendendo o painel junto.
    // ⚠️ `Consulta avulsa` saiu daqui em 2026-08-04: o rótulo do item virou `Consulta` e a string
    // sobreviveu só em `AccountContext` (tela de permissões), que o dashboard não renderiza — a
    // asserção estava vermelha há semanas sem apontar regressão nenhuma. O que este teste protege
    // são os DESTINOS, não o texto.
    expect($html)
        ->toContain('>CONSULTAS<')
        ->toContain('href="/app/consultas" data-link data-sidebar-link')
        ->toContain('href="/app/consulta/historico"')
        // A linha acende em QUALQUER tela do produto — painel, histórico e detalhe do lote. O
        // detalhe era a única sem nada aceso: `/app/consultas` não é prefixo de
        // `/app/consulta/lote/{id}`. `/app/consulta` também não casa com `/app/consultas`, porque
        // o match exige igualdade ou prefixo com barra.
        ->toContain('data-active-paths="/app/consulta"')
        // Qual das duas metades está aberta é o atalho que diz, com o marcador dele.
        ->toContain('data-sidebar-atalho')
        ->toContain('data-active-paths="/app/consulta/historico,/app/consulta/lote"')
        // `data-no-active`: sem ele o setActiveLink trata o atalho como link genérico de conteúdo
        // e escreve `text-gray-600` por cima da cor dele.
        ->toContain('data-no-active')
        ->not->toContain('href="/app/consultas/historico"');

    // Painel à la carte (migração 2026-07-22): a escada fixa de "planos" morreu — o cabeçalho traz
    // Histórico e Saldo, não mais o link legado /app/consulta/planos (rota removida).
    actingAs($user)->get('/app/consultas')
        ->assertOk()
        ->assertSee('href="/app/consulta/historico"', false)
        ->assertSee('Saldo', false)
        ->assertDontSee('href="/app/consulta/planos"', false);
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

it('sidebar não marca mais Importação XML como novo', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    // O item XML continua, mas sem pill "Novo" (live desde 2026-06)
    expect($html)->toContain('href="/app/importacao/xml"');
    $trechoXml = substr($html, strpos($html, 'href="/app/importacao/xml"'), 400);
    expect($trechoXml)->not->toContain('Novo');
});

it('sidebar traz os elementos de scroll fade no nav', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->toContain('sidebar__nav-wrap')
        ->toContain('sidebar__nav-fade--top')
        ->toContain('sidebar__nav-fade--bottom');
});

it('sidebar funde Clearance como grupo dentro de FISCAL', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)
        // seção própria morreu
        ->not->toContain('<div class="sidebar__section-title">CLEARANCE NF-e</div>')
        // virou grupo expansível (título do grupo)
        ->toContain('Clearance NF-e')
        // destinos agora são group-items
        ->toContain('href="/app/clearance/dashboard"')
        ->toContain('href="/app/clearance/notas"');

    // /app/clearance/dashboard aparece como group-item, não como item de seção
    $trecho = substr($html, strpos($html, 'href="/app/clearance/dashboard"') - 200, 400);
    expect($trecho)->toContain('data-sidebar-group-item');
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

it('DIREITO é uma lista rasa: 5 destinos e nenhum submenu', function () {
    $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]);
    $sidebar = sidebarDe($user);

    expect($sidebar)
        ->not->toContain('<span class="sidebar__item-label truncate">Processos</span>')
        ->toContain('Monitoramento processual')
        ->toContain('Vigilância de partes')
        ->toContain('Acervo de processos')
        ->toContain('Prazos e audiências')
        ->toContain('Cálculos judiciais')
        // O grupo `<details>` acabou em 2026-09-01: Vigilância e Cálculos subiram para o 1º nível
        // e "Tribunais atendidos" virou modal nas telas de monitoramento e de vigilância.
        ->not->toContain('Ferramentas jurídicas')
        ->not->toContain('/app/processos/cobertura');

    foreach (['/app/processos', '/app/vigilancia', '/app/processos/acervo', '/app/prazos', '/app/calculos'] as $href) {
        $trecho = substr($sidebar, strpos($sidebar, 'href="'.$href.'"'), 260);
        expect($trecho)->toContain('data-sidebar-link')
            ->not->toContain('data-sidebar-group-item');
    }

    // Vigilância fica COLADA no monitoramento: um acompanha processo que o usuário já conhece, o
    // outro descobre o que ele não conhece. Fora do par, a distinção não se ensina sozinha.
    expect(strpos($sidebar, 'href="/app/vigilancia"'))
        ->toBeGreaterThan(strpos($sidebar, 'href="/app/processos"'))
        ->toBeLessThan(strpos($sidebar, 'href="/app/processos/acervo"'));

    $inicioDireito = strpos($sidebar, '>DIREITO<');
    $direito = substr($sidebar, $inicioDireito, strpos($sidebar, '>FISCAL<') - $inicioDireito);
    // 6 desde 2026-09-29: "Monitoramento por OAB" entrou colado na vigilância.
    expect(substr_count($direito, 'data-sidebar-link'))->toBe(6)
        ->and(substr_count($direito, 'data-sidebar-group-trigger'))->toBe(0);
});

it('Cálculos judiciais vive em DIREITO nas três visões', function () {
    // Um item para TODAS as calculadoras desde 2026-07-31: a sidebar não escala
    // a uma entrada por calculadora. O destino é a listagem única /app/calculos.
    foreach (['advogado', 'contador', 'imobiliaria'] as $visao) {
        $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]);
        $sidebar = sidebarDe($user);

        $direito = strpos($sidebar, '>DIREITO<');
        $fiscal = strpos($sidebar, '>FISCAL<');
        $calculo = strpos($sidebar, 'href="/app/calculos"');

        expect($calculo)->not->toBeFalse()
            ->and($calculo)->toBeGreaterThan($direito)
            ->and($calculo)->toBeLessThan($fiscal)
            ->and(substr($sidebar, $calculo, 300))
            // Raso desde 2026-09-01: o grupo "Ferramentas jurídicas" acabou. O que este teste
            // protege continua sendo o mesmo — Cálculos vive em DIREITO nas TRÊS visões, e as
            // três calculadoras pintam o mesmo item como ativo.
            ->toContain('data-sidebar-link')
            ->not->toContain('data-sidebar-group-item')
            ->toContain('data-active-paths="/app/atualizacao-judicial,/app/custo-processo,/app/calculo-judicial"');
    }
});

it('ordena os domínios como PAINEL, CONSULTAS, DIREITO, FISCAL e CADASTROS', function () {
    $user = User::factory()->trialAtivo()->create();
    $sidebar = sidebarDe($user);

    $painel = strpos($sidebar, '>PAINEL<');
    $consultas = strpos($sidebar, '>CONSULTAS<');
    $direito = strpos($sidebar, '>DIREITO<');
    $fiscal = strpos($sidebar, '>FISCAL<');
    $cadastros = strpos($sidebar, '>CADASTROS<');

    expect($painel)->toBeLessThan($consultas)
        ->and($consultas)->toBeLessThan($direito)
        ->and($direito)->toBeLessThan($fiscal)
        ->and($fiscal)->toBeLessThan($cadastros)
        // DOCUMENTOS + INTELIGÊNCIA fundiram em FISCAL (−1 título −1 gap)
        ->and($sidebar)->not->toContain('>DOCUMENTOS<')
        ->and($sidebar)->not->toContain('>INTELIGÊNCIA<');
});

it('visões priorizam DIREITO ou FISCAL sem esconder destinos', function () {
    $advogado = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]);
    $contador = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'contador']]);
    $imobiliaria = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'imobiliaria']]);

    $sidebarAdv = sidebarDe($advogado);
    $sidebarCont = sidebarDe($contador);
    $sidebarImob = sidebarDe($imobiliaria);

    // Colapsar é organização, nunca gate: os destinos especializados continuam no HTML.
    expect($sidebarAdv)->toContain('sidebar__section--collapsible')
        ->toContain('href="/app/importacao/efd"')
        ->toContain('href="/app/clearance/notas"')
        ->toContain('href="/app/processos/acervo"');

    $direitoAdv = sidebarSectionDetailsTag($sidebarAdv, 'DIREITO');
    $fiscalAdv = sidebarSectionDetailsTag($sidebarAdv, 'FISCAL');
    $direitoCont = sidebarSectionDetailsTag($sidebarCont, 'DIREITO');
    $fiscalCont = sidebarSectionDetailsTag($sidebarCont, 'FISCAL');
    $direitoImob = sidebarSectionDetailsTag($sidebarImob, 'DIREITO');
    $fiscalImob = sidebarSectionDetailsTag($sidebarImob, 'FISCAL');

    // Advogado abre Direito por padrão (mas pode recolher) e deixa Fiscal fechado.
    expect($direitoAdv)->not->toBeNull()
        ->toMatch('/\sopen[\s>]/')
        ->not->toContain('data-auto-open')
        ->and($fiscalAdv)->not->toBeNull()
        ->not->toMatch('/\sopen[\s>]/');

    // Contador mantém Fiscal como bloco principal (aberta, e sem data-auto-open: não é a rota
    // que a abriu, é a visão) e Direito recolhido. Desde 2026-08-08 FISCAL é <details> nas três
    // visões — a faixa de visão do topo alterna `open`, não o tipo do elemento.
    expect($direitoCont)->not->toBeNull()
        ->not->toMatch('/\sopen[\s>]/')
        ->and($fiscalCont)->not->toBeNull()
        ->toMatch('/\sopen[\s>]/')
        ->not->toContain('data-auto-open');

    // Imobiliária começa só com as operações transversais; ambos os blocos ficam recolhidos.
    expect($direitoImob)->not->toBeNull()
        ->not->toMatch('/\sopen[\s>]/')
        ->and($fiscalImob)->not->toBeNull()
        ->not->toMatch('/\sopen[\s>]/');
});

it('FISCAL fechada mostra o que tem atrás — título de seção sozinho não parece clicável', function () {
    $advogado = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]);

    $sidebar = sidebarDe($advogado);

    expect($sidebar)->toContain('sidebar__section-hint')
        ->toContain('Notas · EFD/XML · Clearance · BI')
        ->toContain('title="Abrir FISCAL"');
});

it('DIREITO fechada resume os produtos e continua identificável como expansível', function () {
    $contador = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'contador']]);

    $sidebar = sidebarDe($contador);

    expect($sidebar)->toContain('Processos · Vigilância · Prazos · Cálculos')
        ->toContain('title="Abrir DIREITO"');
});

/**
 * Seletor de visão fixo (2026-08-08): saiu do <details> do rodapé, onde trocar custava expandir
 * o menu do usuário, e virou faixa segmentada entre a logo e o nav.
 */
it('visão vira faixa fixa fora do nav, com as três opções à vista e sem expandir nada', function () {
    $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]);
    $sidebar = sidebarDe($user);

    $faixaIni = strpos($sidebar, 'sidebar__visao');
    $navIni = strpos($sidebar, 'sidebar__nav-wrap');
    $brandIni = strpos($sidebar, 'sidebar__brand');

    // Entre o brand e o nav: fora do scroll, como o sino de Alertas.
    expect($faixaIni)->not->toBeFalse()
        ->and($faixaIni)->toBeGreaterThan($brandIni)
        ->and($faixaIni)->toBeLessThan($navIni);

    // As três opções são clicáveis de primeira — nenhuma mora dentro de <details>/<summary>.
    $formIni = strrpos(substr($sidebar, 0, $faixaIni), '<form');
    $faixa = substr($sidebar, $formIni, strpos($sidebar, '</form>', $formIni) - $formIni);
    expect($faixa)->toContain('data-visao="contador"')
        ->toContain('data-visao="advogado"')
        ->toContain('data-visao="imobiliaria"')
        ->toContain('Imóvel')          // rótulo curto: "Imobiliária" estoura a coluna
        ->not->toContain('<details')
        ->and(substr_count($faixa, 'aria-pressed="true"'))->toBe(1);

    // O submit nativo continua existindo: sem JS, trocar de visão ainda funciona.
    expect($faixa)->toContain('method="POST"')->toContain('name="_token"');
});

it('prioriza advogado antes de contador no seletor de visão', function () {
    $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]);
    $sidebar = sidebarDe($user);

    $faixaIni = strpos($sidebar, 'sidebar__visao');
    $faixa = substr($sidebar, $faixaIni, strpos($sidebar, '</form>', $faixaIni) - $faixaIni);

    expect(strpos($faixa, 'data-visao="advogado"'))
        ->toBeLessThan(strpos($faixa, 'data-visao="contador"'));
});

it('a visão ativa é a única marcada, e o bloco antigo do menu do usuário sumiu', function () {
    foreach (['contador', 'advogado', 'imobiliaria'] as $visao) {
        $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]);
        $sidebar = sidebarDe($user);

        $faixaIni = strpos($sidebar, 'sidebar__visao');
        $faixa = substr($sidebar, $faixaIni, strpos($sidebar, '</form>', $faixaIni) - $faixaIni);
        $ativo = substr($faixa, strpos($faixa, 'data-visao="'.$visao.'"'), 200);

        expect($ativo)->toContain('aria-pressed="true"')
            ->toContain('sidebar__visao-btn--ativa');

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

    $faixaIni = strpos($sidebar, 'sidebar__visao');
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

it('Meus Arquivos fica no PAINEL, acima de Status dos serviços', function () {
    $user = User::factory()->trialAtivo()->create();
    $sidebar = sidebarDe($user);

    $painel = strpos($sidebar, '>PAINEL<');
    $arquivos = strpos($sidebar, 'href="/app/arquivos"');
    $status = strpos($sidebar, 'href="/app/status"');
    $consultas = strpos($sidebar, '>CONSULTAS<');

    expect($arquivos)->toBeGreaterThan($painel)
        ->and($arquivos)->toBeLessThan($status)
        ->and($status)->toBeLessThan($consultas);
});

it('FISCAL abre sozinha quando o advogado está numa rota fiscal', function () {
    $advogado = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => 'advogado']]);

    $sidebar = sidebarDe($advogado, '/app/clearance/dashboard');
    $secao = sidebarSectionDetailsTag($sidebar, 'FISCAL');

    // `data-auto-open` entrega o controle pro setActiveLink: fecha quando o ativo sair daqui.
    expect($secao)->toContain('open')->toContain('data-auto-open');
});

it('DIREITO abre sozinha quando uma visão transversal entra numa rota processual', function () {
    foreach (['contador', 'imobiliaria'] as $visao) {
        $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]);
        $sidebar = sidebarDe($user, '/app/processos/acervo');
        $secao = sidebarSectionDetailsTag($sidebar, 'DIREITO');

        expect($secao)->toContain('open')->toContain('data-auto-open');
    }
});

it('Inteligência Fiscal reúne os cinco destinos como group-item', function () {
    $user = User::factory()->trialAtivo()->create();
    $sidebar = sidebarDe($user);

    expect($sidebar)->toContain('Inteligência Fiscal')->not->toContain('BI Fiscal');

    foreach (['/app/bi/dashboard', '/app/score-fiscal', '/app/bi/catalogo-itens', '/app/bi/cruzamentos', '/app/resumo-fiscal'] as $href) {
        $trecho = substr($sidebar, strpos($sidebar, 'href="'.$href.'"'), 120);
        expect($trecho)->toContain('data-sidebar-group-item');
    }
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
        ->toContain('>Console</span>')
        ->not->toContain('>Admin</span>')
        ->not->toContain('>Marketing</span>')
        ->not->toContain('href="/app/admin/usuarios"')
        ->not->toContain('href="/app/admin/comercial"')
        ->not->toContain('href="/app/admin/planos"')
        ->not->toContain('Admin — Usuários')
        ->not->toContain('Admin — Comercial')
        ->not->toContain('Admin — Planos');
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

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();
    $sidebar = sidebarHtml($html);

    // 3 visões = 3 ícones dentro do <aside>.
    expect(substr_count($sidebar, 'sidebar__visao-icone'))->toBe(3)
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

    // Os títulos continuam no HTML: eles só somem por CSS, e é o que preserva a altura da linha.
    foreach (['PAINEL', 'CONSULTAS', 'DIREITO', 'FISCAL', 'CADASTROS'] as $titulo) {
        expect($sidebar)->toContain($titulo);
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
    expect($rail)->toContain('.sidebar.sidebar--teclado')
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
        ->toContain('max-width: 2rem')
        ->toContain('max-height: 2rem');
});
