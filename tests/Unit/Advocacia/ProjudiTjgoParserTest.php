<?php

use App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser;

/**
 * Fixtures REAIS da consulta pública do Projudi (TJGO), capturadas em 2026-09-22 (Banco do Brasil
 * `00000000000191` e o CNPJ-teste `11222333000181`, que não tem processo nenhum). Ver
 * docs/provedores/tjgo-projudi/smokes.md.
 */
function projudiTjgoFixture(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Consultas/tjgo_projudi_{$nome}.html"));
}

it('lê a relação: número, partes, distribuição normalizada e paginação', function () {
    $r = (new ProjudiTjgoResultadoParser)->processos(projudiTjgoFixture('bb'), 'https://projudi.tjgo.jus.br');

    expect($r['processos'])->toHaveCount(15);
    expect($r['tem_mais_paginas'])->toBeTrue();
    // `buscaPublica(1944)` rotulado "Última" na fixture real — 1944 + 1 = 1945 páginas.
    expect($r['total_paginas'])->toBe(1945);

    $p = collect($r['processos'])->firstWhere('processo', '5119738-92.2012.8.09.0051');
    expect($p)->not->toBeNull();
    expect($p['polo_passivo'])->toContain('BANCO DO BRASIL S/A - AGENCIA Nº 1610-1');
    expect($p['polo_ativo'])->toBe('MUNICIPIO DE GOIANIA');
    expect($p['distribuicao'])->toBe('2012-09-10 00:00:00');
    expect($p['partes_rotulos'])->toBe(['polo_passivo', 'polo_ativo']);
});

it('nunca grava polo vazio: cada rótulo aponta para nomes reais', function () {
    $r = (new ProjudiTjgoResultadoParser)->processos(projudiTjgoFixture('bb'), 'https://projudi.tjgo.jus.br');

    foreach ($r['processos'] as $p) {
        expect($p['processo'])->toMatch('/^\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}$/');
        foreach ($p['partes_rotulos'] ?? [] as $rotulo) {
            expect($p)->toHaveKey($rotulo);
            expect(trim((string) $p[$rotulo]))->not->toBe('');
        }
    }
});

it('não inventa classe/assunto/grau — a origem não declara isso na relação', function () {
    $r = (new ProjudiTjgoResultadoParser)->processos(projudiTjgoFixture('bb'), 'https://projudi.tjgo.jus.br');

    foreach ($r['processos'] as $p) {
        expect($p)->not->toHaveKey('classe');
        expect(($p)['assunto'] ?? null)->toBeNull();
        expect($p)->not->toHaveKey('grau');
    }
});

it('reconhece "nenhum processo" sem quebrar', function () {
    $r = (new ProjudiTjgoResultadoParser)->processos(projudiTjgoFixture('vazio'), 'https://projudi.tjgo.jus.br');

    expect($r['processos'])->toBe([]);
    expect($r['tem_mais_paginas'])->toBeFalse();
    expect($r['total_paginas'])->toBe(1);
    expect($r['nada_consta'])->toBeTrue();
});
