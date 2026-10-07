<?php

use App\Services\Consultas\Eproc\ParteConsultada;
use App\Services\Consultas\Projudi\ProjudiResultadoParser;

/**
 * Fixtures REAIS da consulta pública do Projudi (TJPR), capturadas em 2026-09-21 (CNPJ da Copel),
 * já em UTF-8 como o provider entrega ao parser. Ver docs/provedores/tjpr/scmpp-smokes.md.
 */
function projudiFixture(string $grau): string
{
    return file_get_contents(base_path("tests/Fixtures/Consultas/tjpr_projudi_{$grau}.html"));
}

it('lê a relação do 1º grau: número, classe, assunto, distribuição, ficha e polos', function () {
    $r = (new ProjudiResultadoParser)->processos(projudiFixture('1g'), 'https://consulta.tjpr.jus.br', 1);

    expect($r['processos'])->not->toBeEmpty();
    expect($r['total'])->toBeGreaterThan(1000);          // Copel tem dezenas de milhares
    expect($r['tem_mais_paginas'])->toBeTrue();

    $p = collect($r['processos'])->firstWhere('processo', '0000001-26.2011.8.16.0083');
    expect($p)->not->toBeNull();
    expect($p['classe'])->toContain('Juizado Especial');
    expect($p['assunto'])->toBe('Indenização por Dano Moral');
    expect($p['distribuicao'])->toBe('2011-01-02 23:03:33');
    expect($p['ficha_url'])->toStartWith('https://consulta.tjpr.jus.br/projudi_consulta/processo/consultaPublica.do?_tj=');
    expect($p['grau'])->toBe(1);
    expect($p['polo_passivo'])->toContain('COMPANHIA PARANAENSE DE ENERGIA - COPEL');
    expect($p['partes_rotulos'])->toContain('polo_ativo')->toContain('polo_passivo');
});

it('lê a relação do 2º grau com os rótulos próprios (Recorrente/Recorrido/Terceiro)', function () {
    $r = (new ProjudiResultadoParser)->processos(projudiFixture('2g'), 'https://consulta.tjpr.jus.br', 2);

    expect(count($r['processos']))->toBe(20);
    $p = $r['processos'][0];
    expect($p['grau'])->toBe(2);
    expect($p['classe'])->toContain('Recurso Inominado');
    // O 2º grau nomeia os polos de outro jeito — o parser é agnóstico ao rótulo.
    expect($p['partes_rotulos'])->toContain('recorrente');
    $chaves = array_keys(array_filter($p, fn ($v, $k) => in_array($k, $p['partes_rotulos'], true), ARRAY_FILTER_USE_BOTH));
    expect($chaves)->not->toBeEmpty();
});

it('resolve a parte consultada pelo nome, sem chutar em empate', function () {
    $r = (new ProjudiResultadoParser)->processos(projudiFixture('1g'), 'https://consulta.tjpr.jus.br', 1);
    $resolver = new ParteConsultada;

    $p = collect($r['processos'])->firstWhere('processo', '0000001-26.2011.8.16.0083');
    $achado = $resolver->resolver($p, 'COMPANHIA PARANAENSE DE ENERGIA - COPEL');

    expect($achado)->not->toBeNull();
    expect($achado[0])->toBe('COMPANHIA PARANAENSE DE ENERGIA - COPEL');
    expect($achado[1])->toBe('Polo_Passivo');
});

it('nunca grava polo vazio: cada rótulo aponta para nomes reais', function () {
    foreach (['1g', '2g'] as $g) {
        $r = (new ProjudiResultadoParser)->processos(projudiFixture($g), 'https://consulta.tjpr.jus.br', $g === '2g' ? 2 : 1);

        foreach ($r['processos'] as $p) {
            expect($p['processo'])->toMatch('/^\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}$/');
            // Todo rótulo em partes_rotulos existe como chave e traz string não-vazia — o parser
            // não inventa polo (a garantia que permite reusar `ParteConsultada` sem chutar).
            foreach ($p['partes_rotulos'] ?? [] as $rotulo) {
                expect($p)->toHaveKey($rotulo);
                expect(trim((string) $p[$rotulo]))->not->toBe('');
            }
        }
    }
});

it('lê a paginação que a origem declara: página atual, total de páginas e total de registros', function () {
    // Copel: "30467 registro(s) encontrado(s), exibindo de 1 até 20" e link para a página 1524.
    $r1 = (new ProjudiResultadoParser)->processos(projudiFixture('1g'), 'https://consulta.tjpr.jus.br', 1);
    expect($r1['total'])->toBe(30467)
        ->and($r1['pagina_atual'])->toBe(1)
        ->and($r1['total_paginas'])->toBe(1524)
        ->and($r1['tem_mais_paginas'])->toBeTrue();

    $r2 = (new ProjudiResultadoParser)->processos(projudiFixture('2g'), 'https://consulta.tjpr.jus.br', 2);
    expect($r2['total'])->toBe(13826)
        ->and($r2['pagina_atual'])->toBe(1)
        ->and($r2['total_paginas'])->toBe(692);
});

it('relação sem tabela declara uma página só', function () {
    $r = (new ProjudiResultadoParser)->processos('<html>Nenhum registro encontrado</html>', 'https://consulta.tjpr.jus.br', 1);

    expect($r['pagina_atual'])->toBe(1)
        ->and($r['total_paginas'])->toBe(1)
        ->and($r['tem_mais_paginas'])->toBeFalse();
});

it('lê as 20 linhas da página, inclusive as destacadas em <em class="attention">', function () {
    // 3 das 20 linhas de cada fixture trazem o número em `<em class="attention">` em vez de
    // `normal`. O parser só aceitava `normal` e a página saía com 17 processos — 15% de perda muda.
    foreach (['1g' => 1, '2g' => 2] as $g => $grau) {
        $html = projudiFixture($g);
        preg_match('#<tbody>(.*?)</tbody>#si', $html, $m);
        preg_match_all('#<tr class="(?:even|odd)"#i', $m[1], $linhas);

        $r = (new ProjudiResultadoParser)->processos($html, 'https://consulta.tjpr.jus.br', $grau);

        expect(count($linhas[0]))->toBe(20)
            ->and($r['processos'])->toHaveCount(20);
    }

    $r = (new ProjudiResultadoParser)->processos(projudiFixture('1g'), 'https://consulta.tjpr.jus.br', 1);
    $p = collect($r['processos'])->firstWhere('processo', '0000001-44.1982.8.16.0147');
    expect($p)->not->toBeNull()
        ->and($p['ficha_url'])->toStartWith('https://consulta.tjpr.jus.br/projudi_consulta/processo/consultaPublica.do?_tj=');
});
