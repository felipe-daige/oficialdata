<?php

use App\Models\RelatorioPedido;
use App\Services\Relatorios\ConferenciaCib;

uses(Tests\TestCase::class);

/*
 * "Meu imóvel está regular?" (22/12/2026): o cadastro da prefeitura que chega pelo CIB comparado com a
 * matrícula lida. Regra pura. Divergência é passo de regularização (amarelo), nunca impedimento.
 */

if (! function_exists('cibBloco')) {
    function cibBloco(array $sobrepor = []): array
    {
        return array_replace([
            'cib' => '7Q2KM8F-3', 'situacao' => 'Ativa', 'municipio' => 'Rio De Janeiro', 'uf' => 'RJ',
            'endereco' => 'Rua Itacuruçá, 85, Tijuca', 'logradouro' => 'Rua Itacuruçá', 'numero' => '85',
            'tipo_imovel' => 'Predial', 'tipologia' => 'Casa',
            'area_terreno' => 300.0, 'area_construida' => 120.0, 'area_privativa' => null,
        ], $sobrepor);
    }

    function cibMatricula(array $sobrepor = []): array
    {
        return array_replace([
            'matricula' => '45.210', 'endereco' => 'Rua Itacuruçá, nº 85', 'tipo' => 'casa',
            'area_terreno' => '300,00 m²', 'area_construida' => '120,00 m²',
        ], $sobrepor);
    }

    /** @return array<string, array<string, mixed>> */
    function cibItens(array $conf): array
    {
        return array_column($conf['itens'], null, 'chave');
    }
}

it('área: lê o número como o cartório escreve, sem multiplicar por cem', function (?string $texto, ?float $esperado) {
    expect(ConferenciaCib::area($texto))->toBe($esperado);
})->with([
    ['120,50m2', 120.5],
    ['120.50 m²', 120.5],
    ['1.234,56 m²', 1234.56],
    ['área construída de 178,90 metros quadrados', 178.9],
    ['300 m²', 300.0],
    ['cento e vinte metros quadrados', null],
    ['', null],
    [null, null],
]);

it('tudo igual: quatro conferências verdes e nenhum gatilho', function () {
    $conf = app(ConferenciaCib::class)->conferir(cibBloco(), ConferenciaCib::ACHADO, cibMatricula());

    expect(array_column($conf['itens'], 'cor'))->each->toBe(RelatorioPedido::SEMAFORO_VERDE)
        ->and(array_keys(cibItens($conf)))->toBe(['cib', 'endereco', 'area_construida', 'tipo'])
        ->and($conf['gatilhos'])->toBe([]);
});

it('endereço com abreviação e "nº" confere; número diferente não', function () {
    $igual = cibItens(app(ConferenciaCib::class)->conferir(cibBloco(['logradouro' => 'R Itacuruca']), ConferenciaCib::ACHADO, cibMatricula()));
    $outro = cibItens(app(ConferenciaCib::class)->conferir(cibBloco(['numero' => '87']), ConferenciaCib::ACHADO, cibMatricula()));

    expect($igual['endereco']['cor'])->toBe(RelatorioPedido::SEMAFORO_VERDE)
        ->and($outro['endereco']['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO)
        ->and($outro['endereco']['acao']['onde'])->toContain('Cartório');
});

it('área: diferença pequena não acende; construção maior na prefeitura pede averbação no cartório', function () {
    $perto = cibItens(app(ConferenciaCib::class)->conferir(cibBloco(['area_construida' => 124.0]), ConferenciaCib::ACHADO, cibMatricula()));
    $maior = app(ConferenciaCib::class)->conferir(cibBloco(['area_construida' => 178.9]), ConferenciaCib::ACHADO, cibMatricula());
    $item = cibItens($maior)['area_construida'];

    expect($perto['area_construida']['cor'])->toBe(RelatorioPedido::SEMAFORO_VERDE)
        ->and($item['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO)
        ->and($item['cib'])->toBe('178,90 m²')
        ->and($item['cartorio'])->toBe('120,00 m²')
        ->and($item['acao']['onde'])->toContain('Cartório')
        ->and(implode(' ', $item['acao']['leve']))->toContain('Habite-se')
        ->and($maior['gatilhos'][0]['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO);
});

it('apartamento compara a área privativa do CIB com a área da unidade', function () {
    $conf = app(ConferenciaCib::class)->conferir(
        cibBloco(['tipologia' => 'Apartamento', 'area_construida' => 95.0, 'area_privativa' => 70.0, 'area_terreno' => null]),
        ConferenciaCib::ACHADO,
        cibMatricula(['tipo' => 'apartamento', 'area_construida' => '70,00 m²', 'area_terreno' => null]),
    );

    expect(cibItens($conf)['area_construida']['cor'])->toBe(RelatorioPedido::SEMAFORO_VERDE)
        ->and(cibItens($conf)['tipo']['cor'])->toBe(RelatorioPedido::SEMAFORO_VERDE);
});

it('matrícula só com o terreno e CIB com construção: obra sem averbar', function () {
    $conf = app(ConferenciaCib::class)->conferir(cibBloco(), ConferenciaCib::ACHADO,
        cibMatricula(['tipo' => 'terreno', 'area_construida' => null]));
    $itens = cibItens($conf);

    expect($itens['area_construida']['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO)
        ->and($itens['area_construida']['texto'])->toContain('não foi averbada')
        ->and($itens['tipo']['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO);
});

it('leitura antiga, sem as áreas: não comparável, sem erro e sem gatilho', function () {
    $conf = app(ConferenciaCib::class)->conferir(cibBloco(), ConferenciaCib::ACHADO, ['matricula' => '45.210', 'endereco' => null]);
    $itens = cibItens($conf);

    expect($itens['area_construida']['cor'])->toBe(ConferenciaCib::CINZA)
        ->and($itens['endereco']['cor'])->toBe(ConferenciaCib::CINZA)
        ->and($itens['tipo']['cor'])->toBe(ConferenciaCib::CINZA)
        ->and($conf['gatilhos'])->toBe([]);
});

it('sem CIB: passo amarelo na prefeitura, nunca vermelho; fonte fora do ar some', function () {
    $sem = app(ConferenciaCib::class)->conferir(null, ConferenciaCib::NAO_ACHADO, cibMatricula(), 'Dourados');
    $fora = app(ConferenciaCib::class)->conferir(null, ConferenciaCib::SEM_RESPOSTA, cibMatricula());

    expect(cibItens($sem)['cib']['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO)
        ->and(cibItens($sem)['cib']['acao']['onde'])->toBe('Prefeitura de Dourados')
        ->and(array_column($sem['gatilhos'], 'cor'))->not->toContain(RelatorioPedido::SEMAFORO_VERMELHO)
        ->and(count($sem['itens']))->toBe(1)
        ->and($fora['itens'])->toBe([])
        ->and($fora['gatilhos'])->toBe([]);
});

it('CIB inativo acende amarelo', function () {
    $conf = app(ConferenciaCib::class)->conferir(cibBloco(['situacao' => 'Cancelado']), ConferenciaCib::ACHADO, cibMatricula());

    expect(cibItens($conf)['cib']['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO);
});
