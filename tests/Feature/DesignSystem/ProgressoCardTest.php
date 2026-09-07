<?php

use Illuminate\Support\Facades\Blade;

/**
 * Cartão de espera único — contrato de markup.
 *
 * Spec: docs/plataforma/design-system/progresso-card.md
 */
it('renderiza o cartao com os ids derivados do prefixo padrao', function () {
    $html = Blade::render('<x-progresso-card />');

    expect($html)->toContain('data-progresso-card');
    foreach (['card', 'tarja', 'estado', 'contador', 'spinner', 'titulo', 'detalhe',
        'pct', 'linhas', 'barra', 'chips', 'rodape', 'achados', 'acoes'] as $peca) {
        expect($html)->toContain('id="progresso-'.$peca.'"');
    }
});

it('deriva todos os ids de um prefixo customizado', function () {
    $html = Blade::render('<x-progresso-card prefixo="efd" />');

    expect($html)->toContain('id="efd-card"');
    expect($html)->toContain('id="efd-chips"');
    expect($html)->not->toContain('id="progresso-card"');
});

it('usa o x-progresso para a barra, nunca uma div propria', function () {
    $html = Blade::render('<x-progresso-card />');

    // `.motion-barra__preenchimento` só existe se o <x-progresso> foi de fato usado.
    expect($html)->toContain('motion-barra__preenchimento');
    // Barra por transform, não por largura animada.
    expect($html)->not->toContain('transition-all');
});

it('nasce sem tarja verde: em andamento é ambar', function () {
    $html = Blade::render('<x-progresso-card />');

    expect($html)->toContain('--ui-tint-amber-bg');
    expect($html)->not->toContain('--ui-tint-green-bg');
});

it('encaixe sem dado nasce sem ocupar espaco', function () {
    $html = Blade::render('<x-progresso-card />');

    // Contador, pct, chips, linhas e rodapé nascem apagados por `display`, NUNCA por `hidden`:
    // no CSS compilado `.hidden` perde por ordem para os utilitários de display.
    expect(substr_count($html, 'style="display: none'))->toBeGreaterThanOrEqual(5);
});

it('modo denso marca o raiz para o JS colapsar os chips', function () {
    $html = Blade::render('<x-progresso-card :denso="true" />');

    expect($html)->toContain('data-denso="1"');
});

it('aceita titulo e detalhe iniciais vindos do servidor', function () {
    $html = Blade::render('<x-progresso-card titulo="Buscando processos…" detalhe="A relação aparece aqui." />');

    expect($html)->toContain('Buscando processos…');
    expect($html)->toContain('A relação aparece aqui.');
});

it('o molde renderiza o cartao dentro de um template inerte', function () {
    $html = Blade::render('<x-progresso-card-molde />');

    expect($html)->toContain('<template');
    expect($html)->toContain('data-progresso-molde');
    expect($html)->toContain('data-progresso-card');
});

it('o layout autenticado carrega o modulo do cartao', function () {
    $layout = file_get_contents(resource_path('views/autenticado/layouts/app.blade.php'));

    // Carregado pelo LAYOUT, não pela view: o SPA anexa <script src> como tag async e a ordem
    // entre dois scripts de view não é determinística.
    expect($layout)->toContain('js/progresso-card.js');
});

it('o cartao expoe os ganchos que atualizar() escreve', function () {
    $html = Blade::render('<x-progresso-card prefixo="p" />');

    // tabular-nums no contador e no pct: número que muda a cada segundo pulando de largura
    // faz a tarja tremer.
    expect($html)->toMatch('/id="p-contador"[^>]*tabular-nums/');
    expect($html)->toMatch('/id="p-pct"[^>]*tabular-nums/');
    // A barra tem de ser alcançável por id para o Motion.barra receber o elemento certo.
    expect($html)->toContain('id="p-barra"');
    // Chips e linhas são preenchidos por innerHTML: precisam nascer vazios.
    expect($html)->toMatch('/id="p-chips"[^>]*>\s*<\/div>/');
    expect($html)->toMatch('/id="p-linhas"[^>]*>\s*<\/ul>/');
});

it('o cartao tem onde pendurar as acoes do desfecho', function () {
    $html = Blade::render('<x-progresso-card prefixo="p" />');

    // Ações nascem vazias e o rodapé apagado: cartão em curso não mostra "Comprovante".
    expect($html)->toMatch('/id="p-acoes"[^>]*>\s*<\/div>/');
    expect($html)->toMatch('/id="p-rodape"[^>]*style="display: none/');
});

/**
 * Regressão: `@if` dentro da lista de atributos de um `<x-componente>` impede o Blade de
 * compilar a tag inteira — ela vai para a página como TEXTO LITERAL, com `:titulo`/`:detalhe`
 * nunca avaliados. Foi o que quebrou `_banner-progresso.blade.php` na Task 5: os dois testes de
 * `EsperaForaDoModalTest` que verificavam o título do banner falhavam porque `<x-progresso-card`
 * saía cru no HTML. A prop `dados` existe para isto — o `@foreach` que a resolve mora DENTRO do
 * componente, nunca na lista de atributos de quem o usa.
 */
it('a prop dados emite data-attributes condicionais sem quebrar a compilacao da tag', function () {
    // `array_filter` é responsabilidade de quem CHAMA o componente (a casca de cada tela, como
    // `_banner-progresso.blade.php`) — o componente só itera o que recebeu. É assim que o mapa
    // chega vazio de entradas sem valor: a entrada `alvo` some ANTES de virar prop.
    $dados = array_filter(['lote' => '123', 'alvo' => '']);

    $html = Blade::render(
        '<x-progresso-card prefixo="p" :titulo="$titulo" :dados="$dados" />',
        ['titulo' => 'Buscando processos no tribunal…', 'dados' => $dados],
    );

    // A tag tem de ter sido COMPILADA — sobrevivendo como texto cru é exatamente o defeito.
    expect($html)->not->toContain('<x-progresso-card');
    // `:titulo` foi de fato avaliado.
    expect($html)->toContain('Buscando processos no tribunal…');
    // Entrada não vazia do mapa vira `data-{chave}`.
    expect($html)->toContain('data-lote="123"');
    // Entrada vazia nunca chegou à prop — cartão escondido perguntando "já chegou?" a cada 1,5s é
    // requisição por nada.
    expect($html)->not->toContain('data-alvo=');
});

/**
 * Regressão: `class="border ..."` estático no raiz SEGUIDO de `{{ $attributes }}` cru gerava DOIS
 * atributos `class` no MESMO elemento — HTML válido, então nenhuma asserção de TEXTO enxerga o
 * defeito (o `hidden` está lá, no HTML, só que morto). O navegador só lê o PRIMEIRO `class` de um
 * elemento e ignora os demais — só o screenshot da Task 5 pegou isto: `:class="hidden"` nunca
 * escondia o cartão fechado, porque o `hidden` caía no segundo `class`, que o browser descarta.
 * `$attributes->merge([...])` funde os dois num só. Este teste tem de vermelhar se alguém
 * "simplificar" a linha de volta para `class="..." {{ $attributes }}`.
 */
it('o raiz nunca emite dois atributos class — o navegador so le o primeiro', function () {
    $html = Blade::render('<x-progresso-card prefixo="p" class="hidden" />');

    // Isola a tag de ABERTURA do raiz — é ali, e só ali, que o defeito vivia.
    preg_match('/<div id="p-card"[^>]*>/', $html, $tag);
    $tagRaiz = $tag[0] ?? '';

    expect($tagRaiz)->not->toBe('');
    expect(substr_count($tagRaiz, 'class="'))->toBe(1);

    // O valor ÚNICO carrega tanto a classe do caller (`hidden`) quanto a do componente
    // (`border...`) — fundidos, não um substituindo o outro.
    preg_match('/class="([^"]*)"/', $tagRaiz, $classe);
    expect($classe[1] ?? '')->toContain('hidden')->toContain('border');
});

it('a .motion-barra fica DENTRO do elemento que carrega o id da barra', function () {
    // Estrutura de que o JS depende: `<x-progresso id="p-barra">` põe o id no wrapper e a
    // `.motion-barra` é FILHA dele. `Motion.barra()` tira o `data-motion-indeterminado` do
    // elemento que recebe — se o cartão lhe entregar o wrapper, a flag fica na `.motion-barra`,
    // o CSS continua mandando e a barra varre pra sempre ignorando a fração (o número diz 43%
    // e a barra diz "não sei"). Por isso `nos()` desce até a `.motion-barra` via `barraDe()`.
    $html = Blade::render('<x-progresso-card prefixo="p" />');

    $i = strpos($html, 'id="p-barra"');
    expect($i)->not->toBeFalse();

    $depois = substr($html, $i, 400);
    expect($depois)->toContain('class="motion-barra"')
        ->and($depois)->toContain('data-motion-indeterminado');
});
