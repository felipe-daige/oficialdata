<?php

use App\Models\RelatorioPedido;
use App\Support\Ficha\AreaFicha;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\ProdutosFicha;
use App\Support\Ficha\VitrineConsultas;
use App\Support\Ficha\VitrineRelatorios;

/*
 * As vitrines da conta (17/12/2026): Relatórios e Consultas. Aqui, o que aparece e onde; o tamanho igual dos cards se mede no
 * navegador, em tests/Frontend/ficha-cards-iguais.test.mjs.
 */

beforeEach(function () {
    config(['app.ficha_compra' => true]);
    app()->instance('ficha.consultas_pessoa', array_fill_keys(array_keys(VitrineConsultas::CARDS['pessoa']), ['SP' => ['PF' => 9.9, 'PJ' => 12.9]]));
    $this->aVenda = array_values(array_filter(DocumentosFicha::todos(), fn (array $d) => DocumentosFicha::vende($d)));
});

it('todo documento à venda aparece uma vez só em Consultas, menos o que o cliente envia', function () {
    $cards = collect(VitrineConsultas::grupos($this->aVenda))->flatMap(fn (array $g) => array_column($g['cards'], 'slug'));
    $esperados = collect($this->aVenda)->where('campos', '!=', 'leitura')->pluck('slug');

    expect($cards->all())->toEqualCanonicalizing($esperados->all())->and($cards->duplicates())->toBeEmpty()
        ->and($cards)->not->toContain('leitura-matricula');
});

it('nome e frase de cada card cabem na área fixa, que dá o mesmo tamanho a todos', function () {
    foreach (array_merge(...array_values(VitrineConsultas::CARDS)) as $slug => [$nome, $frase]) {
        expect(mb_strlen($nome))->toBeLessThanOrEqual(VitrineConsultas::NOME_MAX, $slug.': nome')
            ->and(mb_strlen($frase))->toBeLessThanOrEqual(VitrineConsultas::FRASE_MAX, $slug.': frase');
    }
    // O que está à venda hoje tem linha própria: nada depende do nome e da frase longos do catálogo.
    $comLinha = array_keys(array_merge(...array_values(VitrineConsultas::CARDS)));
    expect(collect($this->aVenda)->where('campos', '!=', 'leitura')->pluck('slug')->diff($comLinha)->all())->toBe([]);
});

it('vindo da página da pessoa, as consultas dela vêm primeiro; sem nada à venda, o grupo some', function () {
    expect(array_keys(VitrineConsultas::grupos($this->aVenda)))->toBe(['imovel', 'pessoa', 'bens'])
        ->and(array_keys(VitrineConsultas::grupos($this->aVenda, 'pessoa')))->toBe(['pessoa', 'imovel', 'bens'])
        ->and(array_keys(VitrineConsultas::grupos([])))->toBe([]);
});

it('o preço do card: a partir de quando muda com o estado, com emolumento quando vem do cartório', function () {
    $cards = collect(VitrineConsultas::grupos($this->aVenda))->flatMap(fn (array $g) => $g['cards'])->keyBy('slug');

    expect($cards['certidao-civel-tj'])->toMatchArray(['antes' => 'a partir de', 'valor' => 'R$ 9,90', 'depois' => null])
        ->and($cards['processos'])->toMatchArray(['antes' => null, 'depois' => null])
        ->and($cards['matricula'])->toMatchArray(['antes' => null, 'depois' => '+ emolumento', 'fe' => false])
        ->and($cards['certidao-iptu']['depois'])->toBeNull()
        ->and($cards['inteiro-teor']['fe'])->toBeTrue();
});

it('Relatórios traz todo o catálogo, cada um com situação, quatro itens e órgãos', function () {
    $cards = VitrineRelatorios::todos();

    expect(array_column($cards, 'slug'))->toEqualCanonicalizing(array_column(ProdutosFicha::catalogoArea(), 'slug'))
        ->and($cards[0]['slug'])->toBe('posso-comprar')->and($cards[0]['valor'])->toBe('R$ 129')->and($cards[0]['apoio'])->toBe('+ emolumento');
    foreach ($cards as $c) {
        expect($c['confere'])->toHaveCount(4, $c['slug'])->and($c['situacao'])->not->toBe('')->and($c['logos'])->not->toBeEmpty()
            ->and(count($c['logos']))->toBeLessThanOrEqual(7);
    }
});

it('a lista de pedidos diz o resultado do relatório pronto e em que pé está o resto', function (array $cartao, string $diz) {
    expect(AreaFicha::situacao($cartao + ['estado' => 'pronto', 'modo' => 'compra', 'noCartorio' => false, 'selo' => 'Pronto', 'carimbo' => null, 'motivos' => [], 'mais' => 0, 'tom' => 'verde']))->toBe($diz);
})->with([
    'no cartório' => [['estado' => 'producao', 'noCartorio' => true], 'No cartório'],
    'processando' => [['estado' => 'producao'], 'Processando'],
    'sem apontamentos' => [['tom' => RelatorioPedido::SEMAFORO_VERDE], 'Sem apontamentos'],
    'um ponto' => [['tom' => RelatorioPedido::SEMAFORO_AMARELO, 'motivos' => ['a']], '1 ponto a resolver'],
    'pontos além dos mostrados' => [['tom' => RelatorioPedido::SEMAFORO_AMARELO, 'motivos' => ['a', 'b'], 'mais' => 2], '4 pontos a resolver'],
    'grave' => [['tom' => RelatorioPedido::SEMAFORO_VERMELHO], 'Impedimento grave'],
    'locação' => [['modo' => 'locacao', 'carimbo' => 'Aprovar com garantia'], 'Aprovar com garantia'],
    'consulta' => [['modo' => 'documento'], 'Pronto'],
    'expirou' => [['estado' => 'expirado', 'selo' => 'Expirou'], 'Expirou'],
]);
