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
