<?php

use App\Support\ComarcaTjmg;

/**
 * Rol de comarcas do TJMG, lido do `<select>` do RUPE em 2026-08-27.
 *
 * A certidão de Minas é POR COMARCA — sem este mapa a fonte não tem como dizer ONDE consultar.
 * O caso mais importante é o último: município que não é sede devolve `null`, e `null` significa
 * "não sei qual", nunca "não existe". Chutar a comarca entrega ao cliente um documento da comarca
 * errada, que ele pagou e não serve.
 */
it('carrega as 298 comarcas com id unico', function () {
    $todas = ComarcaTjmg::todas();

    expect($todas)->toHaveCount(298);

    $ids = array_map(fn (array $c) => (int) $c['id'], $todas);

    expect(array_unique($ids))->toHaveCount(298)
        ->and(min($ids))->toBe(1)
        ->and(max($ids))->toBe(298);
});

it('resolve o municipio sede mesmo em caixa alta e com acento', function () {
    expect(ComarcaTjmg::resolver('BELO HORIZONTE')['nome'])->toBe('BELO HORIZONTE')
        ->and(ComarcaTjmg::resolver('Belo Horizonte')['slug'])->toBe('belo-horizonte')
        ->and(ComarcaTjmg::resolver('uberlândia')['slug'])->toBe('uberlandia')
        ->and(ComarcaTjmg::resolver('SÃO JOÃO DEL-REI')['slug'])->toBe('sao-joao-del-rei');
});

it('o id nao e alfabetico nem IBGE', function () {
    // Medido: ABAETÉ é 7 e ABRE CAMPO é 1, na ordem inversa do alfabeto.
    expect(ComarcaTjmg::porSlug('abaete')['id'])->toBe(7)
        ->and(ComarcaTjmg::porSlug('abre-campo')['id'])->toBe(1)
        ->and(ComarcaTjmg::porId(7)['nome'])->toBe('ABAETÉ');
});

it('municipio de fora de MG devolve null', function () {
    // CARAPEBUS é do Rio, e o TJMG não julga o Rio. `null` aqui é a resposta certa e continua
    // sendo depois do mapa.
    //
    // ⚠️ O comentário anterior dizia que o rol município → comarca "ainda não está na mão" e citava
    // Nova Lima como servida por comarca de outro nome. As duas coisas caíram em 2026-08-28: o rol
    // foi colhido do Guia Judiciário do TJMG, e Nova Lima É sede de comarca. Município de MG que
    // não é sede agora RESOLVE — é o teste `resolve município que NÃO é sede de comarca`.
    expect(ComarcaTjmg::resolver('CARAPEBUS'))->toBeNull()
        ->and(ComarcaTjmg::resolver(''))->toBeNull()
        ->and(ComarcaTjmg::resolver(null))->toBeNull()
        ->and(ComarcaTjmg::porId(0))->toBeNull()
        ->and(ComarcaTjmg::porId(9999))->toBeNull();
});

/**
 * O mapa município → comarca, colhido do Guia Judiciário do próprio TJMG em 2026-08-28.
 *
 * O que estes testes guardam: antes do mapa, `resolver()` casava o município contra o rol de
 * COMARCAS — acertava as 298 sedes e devolvia `null` nas outras 556 cidades, tirando a fonte do ar
 * para quem não mora numa sede. O mapa é o que torna a certidão vendável em Minas inteira, e por
 * isso ele precisa continuar completo e sem ambiguidade: comarca errada entrega um documento
 * inútil que o cliente pagou.
 */
it('mapeia os 853 municípios de Minas, sem sobra nem falta', function () {
    $municipios = (array) config('comarcas_tjmg.municipios');

    // 853 é o número de municípios de MG. Bater EXATO é o que separa "colhi a lista inteira" de
    // "colhi o que deu" — e foi essa conferência que autorizou usar o mapa numa consulta paga.
    expect($municipios)->toHaveCount(853);

    // Toda comarca apontada tem de existir no rol. Um destino órfão viraria `porSlug() === null`,
    // ou seja, a fonte sumindo em silêncio para as cidades daquela comarca.
    $comarcas = (array) config('comarcas_tjmg.comarcas');
    $orfas = array_diff(array_unique(array_values($municipios)), array_keys($comarcas));
    expect($orfas)->toBe([]);
});

it('resolve município que NÃO é sede de comarca', function () {
    // O caso que o mapa existe para resolver: 556 das 853 cidades são julgadas por outra.
    expect(ComarcaTjmg::resolver('Abadia dos Dourados')['nome'])->toBe('COROMANDEL')
        ->and(ComarcaTjmg::resolver('Água Comprida')['nome'])->toBe('UBERABA')
        // Sem acento e em caixa qualquer: o slug canônico é o de `normalizarCidade`.
        ->and(ComarcaTjmg::resolver('AGUA COMPRIDA')['nome'])->toBe('UBERABA');
});

it('sede de comarca continua resolvendo para si mesma', function () {
    expect(ComarcaTjmg::resolver('Belo Horizonte')['nome'])->toBe('BELO HORIZONTE')
        ->and(ComarcaTjmg::resolver('Uberlândia')['nome'])->toBe('UBERLÂNDIA');
});

it('devolve null para o que não conhece, em vez de chutar a comarca vizinha', function () {
    // `null` significa "não sei qual", e quem chama pergunta ao usuário. Chutar entregaria a
    // certidão de outra comarca — documento inútil, já pago.
    expect(ComarcaTjmg::resolver('Santos'))->toBeNull()
        ->and(ComarcaTjmg::resolver('Cidade Que Nao Existe'))->toBeNull()
        ->and(ComarcaTjmg::resolver(''))->toBeNull()
        ->and(ComarcaTjmg::resolver(null))->toBeNull();
});

it('nenhum município aponta para duas comarcas', function () {
    // Colisão significaria que a mesma cidade é julgada em dois lugares — impossível na divisão
    // judiciária, e sinal de que a colheita misturou distrito com município (a tela do TJMG lista
    // os 764 distritos na MESMA tabela, separados só pelo `colspan` da primeira célula).
    $municipios = (array) config('comarcas_tjmg.municipios');

    expect(array_keys($municipios))->toBe(array_unique(array_keys($municipios)));
});
