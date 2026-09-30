<?php

use Illuminate\Support\Facades\Blade;

/**
 * Indicador "↓ Role para ver mais" em TODOS os modais da família `x-modal-painel` (2026-09-30,
 * pedido do Felipe: "em todos os modais, aquilo que fez na tela de consultas"). Mora no componente,
 * não em cada tela: é a única forma de o próximo modal já nascer com ele.
 */
it('todo painel-modal traz a área rolável marcada e o indicador de rolagem', function () {
    $html = Blade::render('<x-modal-painel id="m-teste" titulo="Teste"><p>conteúdo</p></x-modal-painel>');

    expect($html)->toContain('data-mp-corpo')
        ->toContain('class="mp-rolar"')
        ->toContain('Role para ver mais')
        // Nasce escondido: só aparece quando o JS mede que há conteúdo abaixo.
        ->toMatch('/<button[^>]*class="mp-rolar"[^>]*hidden/');
});

it('o indicador também vale para o modal com corpo próprio (slot corpo)', function () {
    $html = Blade::render('<x-modal-painel id="m-teste2" titulo="Teste"><x-slot:corpo><div>faixa</div></x-slot:corpo></x-modal-painel>');

    expect($html)->toContain('data-mp-corpo')->toContain('class="mp-rolar"');
});

it('o comportamento é ligado uma vez só, e respeita o modal que já tem o próprio indicador', function () {
    $html = Blade::render('<x-modal-painel id="a" titulo="A">x</x-modal-painel><x-modal-painel id="b" titulo="B">y</x-modal-painel>');

    expect(substr_count($html, 'if (!window.__mpRolagemLigada)'))->toBe(1)
        ->and($html)->toContain('[id$="-rolar"]');
});
