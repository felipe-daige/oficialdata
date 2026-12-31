<?php

use App\Services\Consultas\Geo\Poligono;

function retanguloRural(float $x, float $y, float $largura, float $altura): array
{
    return [[$x, $y], [$x + $largura, $y], [$x + $largura, $y + $altura], [$x, $y + $altura], [$x, $y]];
}

it('mede um quadrado de 0,01 grau no equador e estima a metade pela grade', function () {
    $imovel = new Poligono(['type' => 'Polygon', 'coordinates' => [retanguloRural(0, 0, 0.01, 0.01)]]);
    $metade = new Poligono(['type' => 'Polygon', 'coordinates' => [retanguloRural(0, 0, 0.005, 0.01)]]);
    $grade = $imovel->amostras(24);
    $percentual = 100 * count($metade->amostrasCobertas($grade)) / count($grade);

    expect($imovel->areaHa())->toBeGreaterThan(122.4)->toBeLessThan(124.9)
        ->and($percentual)->toBeGreaterThanOrEqual(48)->toBeLessThanOrEqual(52);
});

it('soma parcelas separadas, subtrai buracos e lê os anéis ArcGIS', function () {
    $externo = retanguloRural(0, 0, 0.01, 0.01);
    $buraco = retanguloRural(0.0025, 0.0025, 0.005, 0.005);
    $ilha = retanguloRural(0.02, 0, 0.01, 0.01);
    $imovel = Poligono::deArcGis([$buraco, array_reverse($ilha), array_reverse($externo)]);
    $dentroDoBuraco = new Poligono(['type' => 'Polygon', 'coordinates' => [retanguloRural(0.004, 0.004, 0.001, 0.001)]]);
    $tocaBorda = new Poligono(['type' => 'Polygon', 'coordinates' => [retanguloRural(0.01, 0.004, 0.001, 0.001)]]);
    expect($imovel->geoJson()['type'])->toBe('MultiPolygon')
        ->and($imovel->areaHa())->toBeGreaterThan(214)->toBeLessThan(219)
        ->and($imovel->contem(0.005, 0.005))->toBeFalse()
        ->and($imovel->toca($dentroDoBuraco))->toBeFalse()
        ->and($imovel->toca($tocaBorda))->toBeTrue();
});

it('ignora anel ArcGIS que colapsa em segmento, mas recusa anel aberto de verdade', function () {
    // Cópia do CAR no Ibama, 24/12/2026: anel válido seguido de anéis de 2 pontos.
    $externo = array_reverse(retanguloRural(0, 0, 0.01, 0.01));
    $imovel = Poligono::deArcGis([$externo, [[0.003, 0.003], [0.003, 0.003]], [[0.004, 0.004], [0.005, 0.005]]]);
    expect($imovel->areaHa())->toBeGreaterThan(122.4)->toBeLessThan(124.9)
        ->and(fn () => Poligono::deArcGis([$externo, [[0.001, 0.001], [0.002, 0.001], [0.002, 0.002]]]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Poligono::deArcGis([[[0.001, 0.001], [0.001, 0.001]]]))->toThrow(InvalidArgumentException::class);
});

it('serializa uma feição com até 200 vértices sem perder o envelope', function () {
    $anel = [];
    for ($i = 0; $i < 600; $i++) {
        $angulo = 2 * M_PI * $i / 600;
        $anel[] = [cos($angulo), sin($angulo)];
    }
    $anel[] = $anel[0];
    $p = new Poligono(['type' => 'Polygon', 'coordinates' => [$anel]]);
    $simples = $p->simplificado(200);
    expect($simples->bbox())->toBe($p->bbox())
        ->and(count($simples->geoJson()['coordinates'][0]))->toBeLessThanOrEqual(200);
});
