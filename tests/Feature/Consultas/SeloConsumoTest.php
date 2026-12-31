<?php

/**
 * Selo de consumo (24/12/2026): a mesma pílula de `seloConsumo` (public/js/consulta-cota.js) em
 * Blade. Mostra as usadas sobre o total da cota da linha, o texto completo vai no title e no
 * aria-label, e o preço pago não tem contador.
 */
function seloRenderizado(string $blade, array $dados = []): string
{
    // O valor em reais leva espaço sem quebra, como o toLocaleString do JS.
    return trim(preg_replace('/\s+/u', ' ', str_replace("\u{A0}", ' ', (string) test()->blade($blade, $dados))));
}

test('na cota até 79% o selo é azul, com a fração curta e o texto completo na dica', function () {
    $html = seloRenderizado('<x-selo-consumo :cota="$c" />', ['c' => ['usado' => 18, 'limite' => 75, 'diaria' => true]]);

    expect($html)->toContain('class="seloConsumo"')
        ->toContain('<span class="seloPalavra">Na Cota</span>')
        ->toContain('<span class="seloApoio">18/75</span><span class="seloPeriodo">Hoje</span>')
        ->toContain('title="18 de 75 Usadas Hoje"')
        ->toContain('aria-label="Na Cota, 18 de 75 Usadas Hoje"')
        // O anel preenche com a fração usada.
        ->toContain('stroke-dasharray="24 100"')
        ->not->toContain('seloFim');
});

test('a partir de 80% usado o selo fica âmbar', function () {
    $html = seloRenderizado('<x-selo-consumo :cota="$c" />', ['c' => ['usado' => 9, 'limite' => 10, 'diaria' => false]]);

    expect($html)->toContain('class="seloConsumo seloFim"')
        ->toContain('<span class="seloApoio">9/10</span><span class="seloPeriodo">no Mês</span>')
        ->toContain('title="9 de 10 Usadas no Mês"');
});

test('cota acabada fica cinza e a linha passa a mostrar o preço ao lado', function () {
    $html = seloRenderizado('<x-selo-consumo :cota="$c" />', ['c' => ['usado' => 75, 'limite' => 75, 'diaria' => true, 'cheia' => true, 'valor' => 0.5]]);

    expect($html)->toStartWith('<span class="seloPar">')
        ->toContain('class="seloConsumo seloAcabou"')
        ->toContain('<span class="seloPalavra">Cota do Dia Acabou</span>')
        ->toContain('class="seloConsumo seloPago"')
        ->toContain('R$ 0,50')
        ->not->toContain('seloApoio');
});

test('grátis com limite mostra as usadas do dia e acaba em Grátis Volta Amanhã', function () {
    $livre = seloRenderizado('<x-selo-consumo tipo="gratis" :cota="$c" />', ['c' => ['usado' => 3, 'limite' => 15]]);
    $acabou = seloRenderizado('<x-selo-consumo tipo="gratis" :cota="$c" />', ['c' => ['usado' => 15, 'limite' => 15]]);

    expect($livre)->toContain('<span class="seloPalavra">Grátis</span>')
        ->toContain('<span class="seloApoio">3/15</span><span class="seloPeriodo">Hoje</span>')
        ->toContain('title="3 de 15 Usadas Hoje"')
        ->and($acabou)->toContain('class="seloConsumo seloAcabou"')
        ->toContain('<span class="seloPalavra">Grátis Volta Amanhã</span>')
        ->not->toContain('seloPar');
});

test('sem limite o selo diz Grátis e Ilimitado', function () {
    $html = seloRenderizado('<x-selo-consumo tipo="ilimitado" />');

    expect($html)->toContain('<span class="seloPalavra">Grátis</span>')
        ->toContain('<span class="seloApoio">Ilimitado</span>')
        ->toContain('M12 12c-2-2.67');
});

test('o preço pago não tem contador e o cartório mostra os atos do dia', function () {
    $pago = seloRenderizado('<x-selo-consumo tipo="pago" :valor="3.9" />');
    $minimo = seloRenderizado('<x-selo-consumo tipo="pago" :valor="11.62" a-partir />');
    $cartorio = seloRenderizado('<x-selo-consumo :cota="$c" />', ['c' => ['usado' => 1, 'limite' => 3, 'diaria' => true, 'cartorio' => true, 'valor' => 9.9]]);

    expect($pago)->toContain('class="seloConsumo seloPago"')->toContain('R$ 3,90')->not->toContain('seloApoio')->not->toContain('title=')
        ->and($minimo)->toContain('seloPago seloLongo')->toContain('A Partir de R$ 11,62')
        ->and($cartorio)->toContain('<span class="seloPalavra">Cartório</span>')
        ->toContain('<span class="seloApoio">1/3</span><span class="seloPeriodo">Hoje</span>')
        ->toContain('title="1 de 3 Atos Usados Hoje"')
        ->not->toContain('seloPar');
});

test('o eixo do topo usa o próprio nome e os números de FranquiaConsumo', function () {
    $html = seloRenderizado('<x-selo-consumo :cota="$c" palavra="Especiais" />', ['c' => ['usado' => 140, 'limite' => 150, 'livres' => 10, 'teste' => true]]);

    expect($html)->toContain('<span class="seloPalavra">Especiais</span>')
        ->toContain('<span class="seloApoio">140/150</span><span class="seloPeriodo">no Teste</span>')
        ->toContain('title="140 de 150 Usadas no Teste"')
        ->toContain('seloFim');
});

test('curto e :periodo="false" deixam o período só na dica', function () {
    $c = ['c' => ['usado' => 18, 'limite' => 75, 'diaria' => true]];

    foreach (['<x-selo-consumo :cota="$c" curto />', '<x-selo-consumo :cota="$c" :periodo="false" />'] as $blade) {
        expect(seloRenderizado($blade, $c))->toContain('<span class="seloApoio">18/75</span></span>')
            ->toContain('title="18 de 75 Usadas Hoje"')
            ->not->toContain('seloPeriodo');
    }
});
