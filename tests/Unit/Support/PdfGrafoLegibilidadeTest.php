<?php

use App\Support\Investigacao\GrafoImagem;

it('considera o menor rótulo e os dois eixos antes de reduzir um grafo no PDF', function () {
    expect(GrafoImagem::legivel(['mundo_largura' => 600, 'mundo_altura' => 300]))->toBeTrue()
        ->and(GrafoImagem::legivel(['mundo_largura' => 800, 'mundo_altura' => 300]))->toBeFalse()
        ->and(GrafoImagem::legivel(['mundo_largura' => 300, 'mundo_altura' => 900]))->toBeFalse()
        ->and(GrafoImagem::legivel(['mundo_largura' => 0, 'mundo_altura' => 300]))->toBeFalse();
});
