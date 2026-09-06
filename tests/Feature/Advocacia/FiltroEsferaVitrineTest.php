<?php

use App\Models\User;
use App\Support\EsferaFonte;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O filtro de esfera na vitrine de consultas, e o seletor de "onde consultar" no card do alvo.
 *
 * Os dois nasceram da mesma crítica: o catálogo tinha ~85 fontes organizadas só por assunto, e o
 * escopo territorial da consulta era o do cadastro do alvo. Quem monta um dossiê pensa por esfera
 * ("quero as estaduais deste CNPJ") e consulta onde a contraparte OPERA, que nem sempre é onde ela
 * tem sede.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    $this->user = User::factory()->create();
});

function htmlVitrine(): string
{
    return test()->actingAs(test()->user)->get('/app/consultas')->assertOk()->getContent();
}

function jsCatalogoFontes(): string
{
    return (string) file_get_contents(public_path('js/catalogo-fontes.js'));
}

it('oferece a esfera como BOTÕES, acima das categorias', function () {
    $html = htmlVitrine();

    // Botão e não `<select>`: a lista fechada escondia quantas fontes cada esfera tem — que é
    // exatamente o que se quer ver antes de escolher. Mesmo contrato dos chips de categoria: o
    // valor vive num hidden que o filtro lê.
    expect($html)->toContain('id="catalogo-esferas"')
        ->and($html)->toContain('<input type="hidden" id="consulta-filtro-esfera"')
        ->and($html)->not->toContain('<select id="consulta-filtro-esfera"');

    foreach (EsferaFonte::LABELS as $valor => $label) {
        expect($html)->toContain('data-esfera="'.$valor.'"')
            ->and($html)->toContain($label);
    }

    // Esfera ANTES da categoria na ordem do documento.
    expect(strpos($html, 'id="catalogo-esferas"'))
        ->toBeLessThan(strpos($html, 'id="catalogo-categorias"'));
});

it('distingue esfera e categorias pela forma dos controles', function () {
    $html = htmlVitrine();

    // Os dois eixos se COMBINAM (Federais + Certidões judiciais é seleção válida). Cada um tem
    // painel e rótulo próprios; esfera usa pílula e categoria, retângulo com ícone.
    expect($html)->toContain('>Esfera</span>')
        ->and($html)->toContain('>Categoria</span>')
        ->and($html)->toContain('catalogo-eixo-esfera')
        ->and($html)->toContain('catalogo-eixo-categoria')
        // Pílula na esfera, retângulo na categoria.
        ->and($html)->toContain('esfera-chip inline-flex flex-shrink-0 items-center gap-2 rounded-full')
        ->and($html)->toContain('cat-chip inline-flex flex-shrink-0 grow items-center justify-center gap-1.5 rounded-md');
});

it('mostra a contagem de fontes em cada botão de esfera', function () {
    $html = htmlVitrine();

    // 55 federais é a contagem real do catálogo hoje; o número é o que faz o botão valer mais que
    // o `<select>` que ele substituiu.
    expect($html)->toContain('esfera-chip-contagem');
});

it('usa o estado ativo pastel do design system nos dois eixos', function () {
    $js = jsCatalogoFontes();

    // Os três pastéis viraram tokens `--ui-tint-action-*` (no claro são exatamente #dbeafe /
    // #1d4ed8 / #93c5fd; no escuro o pastel claro sumia no fundo). Continua cor por `style`
    // inline, que é a regra — o que mudou é a fonte do valor, não o contrato.
    expect($js)->toContain("var COR_CHIP_ATIVO_FUNDO = 'var(--ui-tint-action-bg)';")
        ->and($js)->toContain("var COR_CHIP_ATIVO_TEXTO = 'var(--ui-tint-action-text)';")
        ->and($js)->toContain("var COR_CHIP_ATIVO_BORDA = 'var(--ui-tint-action-border)';")
        ->and(substr_count($js, 'COR_CHIP_ATIVO_FUNDO'))
        ->toBeGreaterThanOrEqual(3);
});

it('mostra um ícone em todas as categorias do filtro', function () {
    $html = htmlVitrine();

    // Um para "Todas" + um para cada grupo configurado. A contagem trava inclusive categoria
    // nova: ela não pode entrar no filtro como o único chip sem identidade visual.
    expect(substr_count($html, 'data-categoria-icone'))
        ->toBe(count((array) config('advocacia.grupos')) + 1)
        ->and($html)->toContain('data-grupo="pessoa_fisica"')
        ->and($html)->toContain('data-grupo="judicial"')
        ->and($html)->toContain('data-grupo="fiscal"');
});

it('faz as categorias ocuparem o espaço restante ao lado do rótulo', function () {
    $html = htmlVitrine();

    // A faixa continua fluida e cresce no espaço disponível. Não deve virar uma grade de botões
    // artificialmente largos; no celular segue rolável e com alvos de toque de 44px.
    expect($html)->toContain('id="catalogo-categorias" class="catalogo-chip-scroll -mx-2.5 flex min-w-0 flex-1 flex-nowrap')
        ->and($html)->toContain('sm:flex-wrap sm:overflow-visible')
        ->and($html)->not->toContain('sm:grid sm:grid-cols-2')
        // 14px é o piso de legibilidade do design system; 44px continua sendo o alvo de toque.
        ->and($html)->toContain('.catalogo-chip { min-height: 44px; font-size: 14px; }')
        // `grow` fecha a linha cheia (o buraco no fim da fileira era grande demais para ler como
        // margem e pequeno demais para o próximo chip); o espaçador final come a sobra da ÚLTIMA
        // linha, senão os três chips que sobram lá inflam para o dobro do tamanho. Os dois andam
        // juntos — um sem o outro devolve um dos dois defeitos.
        ->and($html)->toContain('flex:9999 1 0');
});

it('não exibe filtros de documento ou disponibilidade no catálogo', function () {
    $html = htmlVitrine();

    expect($html)->not->toContain('id="consulta-filtro-pessoa"')
        ->and($html)->not->toContain('id="consulta-filtro-estado"')
        ->and($html)->toContain('id="consulta-filtro-esfera"')
        ->and(jsCatalogoFontes())->not->toContain('consulta-filtro-pessoa')
        ->and(jsCatalogoFontes())->not->toContain('consulta-filtro-estado');
});

it('carimba a esfera em cada card para o filtro ter o que ler', function () {
    $html = htmlVitrine();

    // Sem o atributo no card, o select existiria e não filtraria nada.
    expect($html)->toContain('data-esfera="'.EsferaFonte::FEDERAL.'"')
        ->and($html)->toContain('data-esfera="'.EsferaFonte::ESTADUAL.'"')
        ->and($html)->toContain('data-esfera="'.EsferaFonte::MUNICIPAL.'"');
});

it('acha a fonte pela esfera também na busca por texto', function () {
    // "estadual" digitado na busca tem de trazer as estaduais: quem pensa por esfera não conhece
    // o nome da fonte, que é o motivo de o filtro existir.
    expect(htmlVitrine())->toContain('estaduais');
});

it('o filtro de esfera zera junto com os outros no limpar', function () {
    $js = jsCatalogoFontes();

    // Filtro que não entra no reset deixa a grade "vazia sem motivo" depois de limpar.
    expect($js)->toContain('[busca, grupo, esferaOrgao]');

    // O hidden não recebe interação: quem chama o filtro é o clique no chip.
    expect($js)->toContain("querySelectorAll('#catalogo-esferas .esfera-chip')");
});

it('clicar no botão já ativo volta para Todas', function () {
    // Sem isto, sair do recorte de esfera exigiria caçar o botão "Todas" — o chip de categoria já
    // resolvia assim, e dois comportamentos diferentes para o mesmo gesto confundem.
    expect(jsCatalogoFontes())
        ->toContain("esferaOrgao.value = esferaOrgao.value === valor ? '' : valor;");
});

it('a contagem de um eixo respeita o recorte do outro', function () {
    // Os dois filtros se COMBINAM. A contagem da esfera despreza só a esfera escolhida — mantendo
    // a categoria —, senão o número do chip prometeria fontes que o filtro atual já excluiu.
    expect(jsCatalogoFontes())
        ->toContain('var bateSemEsfera = textoBate && (!categoria || categoriaDoCard === categoria)')
        ->toContain('pintarChipsEsfera(porEsfera, totalSemEsfera);');
});

it('declara no card quais campos de escopo a fonte honra', function () {
    $html = htmlVitrine();

    // O JS desenha o bloco "onde consultar" a partir daqui. `data-escopo-territorial` é separado
    // de `data-requisitos-*` de propósito: escopo desenha campo, não cria obrigação.
    expect($html)->toContain('data-escopo-territorial=')
        // A CND Estadual troca de endpoint por UF; a Municipal, por UF e cidade.
        ->and($html)->toContain('data-escopo-territorial=\'["uf"]\'')
        ->and($html)->toContain('data-escopo-territorial=\'["uf","municipio"]\'')
        // E a fonte nacional não pede escopo nenhum — campo decorativo treina a ignorar campo.
        ->and($html)->toContain('data-escopo-territorial=\'[]\'');
});

it('desenha UF e município como campos de ALVO, valendo para CPF e CNPJ', function () {
    // `CAMPOS_ALVO`/`CAMPOS_PF` moram em `campos-consulta.js`, não em `consulta-fontes.js`.
    $js = (string) file_get_contents(public_path('js/campos-consulta.js'));

    // `CAMPOS_ALVO` vale para os dois tipos de documento; a lista antiga era só de PF, e por isso
    // um CNPJ nunca via campo de UF nenhum.
    expect($js)->toContain("chave: 'uf', label: 'UF da consulta'")
        ->and($js)->toContain("chave: 'municipio', label: 'Município da consulta'");

    // E some da lista PF, senão o mesmo campo apareceria duas vezes no card de um CPF.
    expect($js)->not->toContain("chave: 'uf', label: 'UF domicílio'");
});

it('o aviso de outra UF lê a escolha do usuário, não o cadastro', function () {
    $js = (string) file_get_contents(public_path('js/consulta-fontes.js'));

    // Lendo só o cadastro, o aviso seguiria dizendo "o alvo é de SP" depois de o usuário ter
    // trocado para RJ justamente para alcançar a fonte.
    expect($js)->toContain("String((a.dadosPf && a.dadosPf.uf) || a.uf || '').toUpperCase()");
});

it('o select da área autenticada empata com o input vizinho pelo CSS, não por helper de JS', function () {
    $css = (string) file_get_contents(resource_path('css/app.css'));
    $js = (string) file_get_contents(public_path('js/consulta-fontes.js'));

    // 🔴 Medido em 2026-08-20: com aparência NATIVA o Chrome ignora `line-height` no `<select>`
    // (computa `normal`), e o campo sai 1–2px mais baixo que o `<input>` de classes IDÊNTICAS —
    // 31 contra 32 no card compacto de /app/consultas. Não há como igualar as duas caixas sem sair
    // da aparência nativa; com `appearance: none` o par mede 42 e 42. A seta desenhada vem junto
    // porque `appearance: none` apaga o indicador do sistema, e sem indicador o select vira uma
    // caixa de texto que não aceita digitação.
    expect($css)->toContain('.auth-ui select:not([multiple]):not([size]) {')
        ->and($css)->toContain('appearance: none;')
        ->and($css)->toContain('-webkit-appearance: none;');

    // "Quem declarou, manda": o bloco canônico de ALTURA solta o select que traz o próprio `py-*`,
    // senão ele vencia os inputs compactos que dividem a linha com ele (40px contra 32px).
    expect($css)->toContain('.auth-ui select:not([multiple]):not([size]):not([class*="py-"]),');

    // 🔴 A barra de filtros fica FORA da regra de "quem declarou" e precisa estar nomeada nos dois
    // blocos: lá o input também é forçado a 2.5rem, e soltar só o select cria o desvio INVERSO
    // (42px contra 40px) em toda tela com filtro.
    expect(substr_count($css, '.auth-ui [data-mobile-filters] select:not([multiple]):not([size]),'))
        ->toBeGreaterThanOrEqual(2);

    // O helper de JS foi a tentativa anterior, aplicando `el.style.*` a cada select criado na tela.
    // Ele não volta: estilo inline vence o CSS e reabriria a divergência entre esta tela e o resto
    // da área autenticada, que é justamente o que o bloco de CSS existe para fechar.
    expect($js)->not->toContain('alinharSelectComInputs');
});
