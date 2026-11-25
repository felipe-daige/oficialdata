<?php

use App\Services\Api\BuscaNacional\PainelBuscaNacional;
use App\Support\MapaBrasil;

it('rótulo do mapa é exato até 99.999 e abrevia depois', function (int $n, string $mapa, string $quadrado) {
    expect(MapaBrasil::rotulo($n))->toBe($mapa)->and(MapaBrasil::curto($n))->toBe($quadrado);
})->with([
    [0, '', ''], [1, '1', '1'], [88, '88', '88'], [888, '888', '888'], [1082, '1.082', '1.082'], [9999, '9.999', '9.999'],
    [10000, '10.000', '10k'], [88888, '88.888', '88k'], [99999, '99.999', '99k'], [100000, '100 mil', '100k'],
    [888888, '888 mil', '888k'], [1234567, '1,2 mi', '1mi'], [12345678, '12,3 mi', '12mi'],
]);

it('tem as 27 UFs da grade, todas com contorno e lugar do rótulo', function () {
    $ufs = MapaBrasil::desenho()['ufs'];
    expect(array_keys($ufs))->toEqualCanonicalizing(array_keys(PainelBuscaNacional::GRADE));
    foreach ($ufs as $e) {
        expect($e['d'])->toStartWith('M')->and($e['x'])->toBeGreaterThan(0)->and($e['y'])->toBeLessThan(610);
    }
});

it('a cor cresce com o número e zero é sempre a mais clara', function () {
    expect(MapaBrasil::tom(0, 1082))->toBe(0)->and(MapaBrasil::tom(1, 1082))->toBe(1)
        ->and(MapaBrasil::tom(1082, 1082))->toBe(4)->and(MapaBrasil::tom(93, 1082))->toBeLessThan(4)
        ->and(MapaBrasil::tom(1, 1))->toBe(4)->and(MapaBrasil::tom(5, 0))->toBe(4);
});
