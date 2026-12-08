<?php

use App\Services\Relatorios\ComposicaoImovel;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Vigia até a escritura: modo `vigia` do relatório do imóvel (spec local 2026-12-08-vigia-escritura-design.md).
 * Sem chamada paga: catálogo, fontes, leitor e lotes são falsos.
 */

require_once __DIR__.'/../../Support/RelatorioImovelHelpers.php';

const VIGIA_FONTES_MG = ['tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau', 'trf6_eproc_processos', 'trf6_eproc_segundo_grau',
    'protestos', 'cndt', 'certidao_trf', 'registradores_matricula'];

it('vigia consulta só processos do TJ e da Justiça Federal da UF do imóvel e protestos', function () {
    r2Catalogo(VIGIA_FONTES_MG);
    $f = app(ComposicaoImovel::class)->pessoa('vigia', 'PF', 'MG');

    expect(array_keys($f))->toBe(['MG'])
        ->and($f['MG'])->toContain('protestos', 'tjmg_eproc_primeiro_grau', 'trf6_eproc_processos')
        ->and(array_values(array_intersect($f['MG'], ['cndt', 'certidao_trf', 'registradores_matricula'])))->toBe([]);
});

it('mapa do vigia acende só onde há matrícula, processos do TJ e protestos', function () {
    r2Catalogo(VIGIA_FONTES_MG);
    $c = app(ComposicaoImovel::class);
    expect($c->vigiaAcesa('MG'))->toBeTrue()
        ->and($c->mapaVigia()['MG'])->toBe(['acesa' => true]);

    r2Catalogo(array_values(array_diff(VIGIA_FONTES_MG, ['protestos'])));
    expect(app(ComposicaoImovel::class)->vigiaAcesa('MG'))->toBeFalse();
});
