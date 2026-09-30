<?php

use App\Models\OabMonitorada;
use App\Support\TitularesOab;

$oab = fn (int $id, string $uf, string $numero, ?string $titular) => (new OabMonitorada)->forceFill(['id' => $id, 'uf' => $uf, 'numero' => $numero, 'titular_nome' => $titular]);

it('junta as inscrições do mesmo titular ignorando acento e caixa', function () use ($oab) {
    $grupos = TitularesOab::agrupar(collect([
        $oab(1, 'SP', '117177', 'JOSÉ DA SILVA'),
        $oab(2, 'PR', '5000', 'Jose da Silva'),
        $oab(3, 'MS', '9117', 'ANA SOUZA'),
    ]));

    expect($grupos)->toHaveCount(2)
        ->and($grupos[0]['chave'])->toBe('jose-da-silva')
        ->and($grupos[0]['rotulo'])->toBe('JOSÉ DA SILVA')
        ->and($grupos[0]['oabs']->pluck('id')->all())->toBe([1, 2])
        ->and($grupos[1]['chave'])->toBe('ana-souza');
});

it('OAB sem titular vira grupo próprio, rotulado pela inscrição', function () use ($oab) {
    $grupos = TitularesOab::agrupar(collect([$oab(4, 'SP', '11555', null), $oab(5, 'SP', '22', '  ')]));

    expect($grupos)->toHaveCount(2)
        ->and($grupos[0]['chave'])->toBe('oab-4')
        ->and($grupos[0]['rotulo'])->toBe('OAB SP 11.555')
        ->and($grupos[1]['chave'])->toBe('oab-5');
});

it('rótulo da inscrição agrupa o milhar', function () use ($oab) {
    expect(TitularesOab::rotuloOab($oab(1, 'MS', '9117', null)))->toBe('MS 9.117');
});
