<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\ResultadoDetalhePresenter;

/**
 * 🔴 Lote 772 (2026-09-25): o card da Dívida Ativa mostrava só "Descrição: Tributário - Demais
 * débitos" por natureza. O renderizador genérico descarta coluna sem rótulo, e `debitos` (a lista de
 * inscrições, que é o que o cliente comprou) e `total` não tinham rótulo — valia para a revenda
 * InfoSimples também, desde sempre.
 */
beforeEach(function () {
    $this->presenter = app(ResultadoDetalhePresenter::class);
});

/** O formatador de dinheiro separa "R$" com espaço NÃO separável; a asserção compara texto visível. */
function blocoPgfn(array $bloco): ?array
{
    $nbsp = fn ($v) => is_string($v) ? str_replace("\u{00A0}", ' ', $v) : $v;
    $b = collect(app(ResultadoDetalhePresenter::class)->blocos(new ConsultaResultado(['resultado_dados' => [
        'pgfn_devedores' => $bloco,
    ]])))->firstWhere('chave', 'pgfn_devedores');

    $b['itens'] = array_map(fn ($i) => ['valor' => $nbsp($i['valor'])] + $i, $b['itens']);
    $b['listas'] = array_map(fn ($l) => ['titulo' => $nbsp($l['titulo']), 'linhas' => array_map($nbsp, $l['linhas'])], $b['listas']);

    return $b;
}

it('lista TODAS as inscrições por natureza, com o total de cada uma', function () {
    $b = blocoPgfn([
        'status' => 'Positiva', 'nada_consta' => false, 'total_divida' => 7774.03,
        'total_tributario' => 7774.03, 'total_nao_tributario' => 0, 'nome' => 'EMPRESA ALFA LTDA', 'uf' => 'SP',
        'posicao' => '06/2026', 'origem' => 'dados_abertos_pgfn', 'casamento' => 'documento',
        'mensagem' => 'Constam débitos inscritos na Dívida Ativa.',
        'registros' => [[
            'descricao' => 'Tributário - Demais débitos', 'total' => 7774.03,
            'debitos' => [
                ['inscricao' => '80224165738', 'inscricao_completa' => '8022416573821', 'valor_divida' => 7317.40,
                    'receita' => 'Receita da dívida ativa - COFINS', 'situacao' => 'ATIVA EM COBRANCA',
                    'data_inscricao' => '2024-11-11', 'ajuizado' => true, 'tipo_devedor' => 'PRINCIPAL'],
                ['inscricao' => '80224165857', 'valor_divida' => 456.63],
            ],
        ]],
        'outras_inscricoes' => [
            ['inscricao' => '43424038466', 'tipo_situacao' => 'Benefício Fiscal', 'situacao' => 'ATIVA NAO AJUIZAVEL NEGOCIADA NO SISPAR', 'receita' => 'R D Ativa - Simples Nacional', 'valor_divida' => 1215227.10],
        ],
    ]);

    $itens = collect($b['itens'])->pluck('valor', 'label');
    $listas = collect($b['listas'])->keyBy('titulo');
    $natureza = $listas->first(fn ($l) => str_starts_with($l['titulo'], 'Tributário - Demais débitos'));

    expect($itens['Total da dívida'])->toBe('R$ 7.774,03')
        ->and($itens['Posição da base'])->toContain('06/2026')
        ->and($natureza['titulo'])->toBe('Tributário - Demais débitos — 2 inscrições, R$ 7.774,03')
        ->and($natureza['linhas'])->toHaveCount(2)
        ->and($natureza['linhas'][0])->toContain('Inscrição: 80224165738')
        ->and($natureza['linhas'][0])->toContain('Valor: R$ 7.317,40')
        ->and($natureza['linhas'][0])->toContain('Receita: Receita da dívida ativa - COFINS')
        ->and($natureza['linhas'][0])->toContain('Inscrita em: 11/11/2024')
        ->and($natureza['linhas'][0])->toContain('Ajuizada: Sim')
        ->and($listas->keys()->first(fn ($t) => str_starts_with($t, 'Parceladas, garantidas ou suspensas')))->not->toBeNull();
});

it('a revenda (só número e valor) também mostra as inscrições', function () {
    $b = blocoPgfn([
        'status' => 'Positiva', 'nada_consta' => false, 'total_divida' => 6675.39,
        'registros' => [['descricao' => 'Tributário - Simples Nacional', 'total' => 6675.39, 'debitos' => [
            ['inscricao' => '80425000001', 'valor_divida' => 3000.00],
            ['inscricao' => '80425000002', 'valor_divida' => 3675.39],
        ]]],
    ]);

    $linhas = collect($b['listas'])->first()['linhas'];

    expect($linhas)->toBe([
        'Inscrição: 80425000001 · Valor: R$ 3.000,00',
        'Inscrição: 80425000002 · Valor: R$ 3.675,39',
    ])->and($b['badge'])->not->toBeNull();
});

it('diz o nome da PGFN quando o casamento foi aproximado', function () {
    $b = blocoPgfn([
        'status' => 'Positiva', 'nada_consta' => false, 'total_divida' => 1482.95,
        'posicao' => '06/2026', 'origem' => 'dados_abertos_pgfn',
        'casamento' => 'aproximado', 'nome_origem' => 'WESLEY DOS SANTOS MAIA',
        'registros' => [['descricao' => 'Tributário - Simples Nacional', 'total' => 1482.95, 'debitos' => [['inscricao' => '60423040233', 'valor_divida' => 1482.95]]]],
    ]);

    expect(collect($b['itens'])->pluck('valor', 'label')['Nome na PGFN'])
        ->toContain('WESLEY DOS SANTOS MAIA')
        ->toContain('aproximado');
});
