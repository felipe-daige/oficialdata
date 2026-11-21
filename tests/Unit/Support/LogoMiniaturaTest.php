<?php

use App\Support\LogoMiniatura;

it('troca o logo pesado pela miniatura gerada', function () {
    expect(LogoMiniatura::caminho('images/orgaos/territorios/estado-mt.svg'))
        ->toBe('images/orgaos/mini/territorios/estado-mt.webp')
        ->and(filesize(public_path('images/orgaos/mini/territorios/estado-mt.webp')))
        ->toBeLessThan(filesize(public_path('images/orgaos/territorios/estado-mt.svg')) / 10);
});

it('devolve o original quando não há miniatura, e não mexe em caminho fora dos órgãos', function () {
    expect(LogoMiniatura::caminho('images/orgaos/nao-existe.png'))->toBe('images/orgaos/nao-existe.png')
        ->and(LogoMiniatura::caminho('images/logo.png'))->toBe('images/logo.png')
        ->and(LogoMiniatura::caminho(null))->toBeNull();
});
