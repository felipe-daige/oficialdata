<?php

use App\Support\Reports\IconePdf;

uses(Tests\TestCase::class);

/*
 * O gerador de PDF perde o ponto depois de um arco e puxa torta a linha seguinte: a pessoa, a casa e o prédio
 * saíam deformados. O ícone chega a ele só com linhas e curvas em coordenada absoluta.
 */

function svgDoIcone(string $nome, string $cor = '#10422E'): string
{
    return (string) base64_decode(substr(IconePdf::uri($nome, $cor), strlen('data:image/svg+xml;base64,')));
}

it('arco vira curva que termina no mesmo ponto, e a linha seguinte sai dele', function () {
    expect(IconePdf::semArco('M6 22V4a2 2 0 0 1 2-2h8'))->toBe('M6 22L6 4C6 2.895 6.895 2 8 2L16 2');
});

it('lê o traçado compacto: sinal e ponto colados, e as bandeiras do arco sem espaço', function () {
    // "0 0 1 .709-1.528" e "a2 2 0 012-2" são escritas comuns no mesmo conjunto de ícones.
    expect(IconePdf::semArco('M3 10a2 2 0 0 1 .709-1.528'))->toEndWith('3.709 8.472')
        ->and(IconePdf::semArco('M6 4a2 2 0 012-2'))->toBe('M6 4C6 2.895 6.895 2 8 2')
        ->and(IconePdf::semArco('m9 12 2 2 4-4z'))->toBe('M9 12L11 14L15 10Z');
});

it('nenhum ícone usado no PDF chega ao gerador com arco ou coordenada relativa', function () {
    $fonte = (string) file_get_contents(resource_path('views/ficha/partials/icone.blade.php'));
    preg_match_all("/^\s+'([a-z-]+)' => '</m", $fonte, $m);
    expect(count($m[1]))->toBeGreaterThan(30);

    foreach ($m[1] as $nome) {
        preg_match_all('/ d="([^"]+)"/', svgDoIcone($nome), $d);
        foreach ($d[1] as $tracado) {
            expect(preg_match('/^[MLCZ0-9 .\-]+$/', $tracado))->toBe(1, "{$nome}: {$tracado}");
        }
    }
});

it('o ícone é desenhado no tamanho da própria área, senão sai pela metade e fora do centro', function () {
    expect(svgDoIcone('balanca', '#D97706'))->toContain('width="24" height="24" viewBox="0 0 24 24"')->toContain('stroke="#D97706"')->not->toContain('currentColor');
});
