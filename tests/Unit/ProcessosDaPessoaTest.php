<?php

use App\Services\Investigacao\ProcessosDaPessoa;
use App\Services\Relatorios\LeitorResultados;

uses(Tests\TestCase::class);

function respostaJudicialFicticia(string $chave, array $registros, ?int $publicado = null): array
{
    return [
        'chave' => $chave, 'origem' => 'Tribunal de Exemplo', 'estado' => 'Consultado',
        'bloco' => ['status' => 'Positiva', 'registros' => $registros, 'total_registros' => $publicado ?? count($registros)],
        'detalhes_url' => '/consulta/'.$chave, 'consultado_em' => '2027-01-02',
    ];
}

it('une o CNJ, prefere a consulta detalhada e conserva o conflito mesmo com uma terceira resposta', function () {
    $leitor = new ProcessosDaPessoa(new LeitorResultados);
    $numero = '5000000-00.2025.8.13.0001';
    $simples = ['processo' => $numero, 'parte_consultada' => 'Ré: Loja Inventada', 'partes' => 'Autor: Alfa Fictícia; Ré: Loja Inventada'];
    $leitura = $leitor->ler([
        respostaJudicialFicticia('tjmg_processos', [$simples]),
        respostaJudicialFicticia('tjmg_eproc_primeiro_grau', [[
            'numero_cnj' => '50000000020258130001', 'classe' => 'Cobrança', 'assunto' => 'Pagamento',
            'situacao' => 'Ativo', 'valor_acao' => 'R$ 44.000,00', 'distribuicao' => '16/04/2025 às 14:05',
            'ultima_movimentacao' => '2026-10-10 — Decorrido prazo', 'parte_consultada' => 'Autora: Loja Inventada',
        ]]),
        respostaJudicialFicticia('tjmg_pje_primeiro_grau', [$simples]),
    ], 'Loja Inventada');

    expect(array_values($leitura['itens']))->toHaveCount(1)
        ->and(array_values($leitura['itens'])[0])->toMatchArray([
            'id' => '50000000020258130001', 'numero' => $numero, 'fonte' => 'tjmg_eproc_primeiro_grau',
            'lado' => 'sem_lado', 'contra' => null, 'contrapartes' => [], 'valor' => 44000.0, 'ativo' => true,
            'distribuido_em' => '2025-04-16', 'ato_em' => '2026-10-10', 'ato' => 'Decorrido prazo',
            'detalhado' => true, 'url' => '/consulta/tjmg_eproc_primeiro_grau',
        ]);
});

it('só entrega nomes de contraparte quando a origem permite distingui-los', function (array $campos, array $nomes) {
    $leitor = new ProcessosDaPessoa(new LeitorResultados);
    $leitura = $leitor->ler([respostaJudicialFicticia('tjmg_processos', [$campos + [
        'processo' => 'A1', 'parte_consultada' => 'Ré: Cliente de Teste',
    ]])], 'Cliente de Teste');

    expect($leitor->pagina($leitura, [])['itens'][0]['contrapartes'])->toBe($nomes);
})->with([
    'uma parte' => [['partes' => 'Autor: Empresa Imaginária; Ré: Cliente de Teste'], ['Empresa Imaginária']],
    'rótulos repetidos' => [['partes' => 'Autor: Empresa Imaginária; Autor: Companhia Fictícia; Ré: Cliente de Teste'], ['Empresa Imaginária', 'Companhia Fictícia']],
    'separador inequívoco' => [['partes' => 'Autor: Empresa Imaginária | Companhia Fictícia; Ré: Cliente de Teste'], ['Empresa Imaginária', 'Companhia Fictícia']],
    'polos estruturados' => [['polo_ativo' => [['nome' => 'Empresa, Comércio e Indústria'], ['nome' => 'Companhia Fictícia']]], ['Empresa, Comércio e Indústria', 'Companhia Fictícia']],
    'vírgula ambígua' => [['partes' => 'Autor: Empresa Imaginária, Companhia Fictícia; Ré: Cliente de Teste'], []],
    'ponto e vírgula sem rótulo' => [['partes' => 'Autor: Empresa Imaginária; Companhia Fictícia; Ré: Cliente de Teste'], []],
    'grupo sem nomes' => [['partes' => 'Autor: Empresa Imaginária e Outros; Ré: Cliente de Teste'], []],
]);

it('distingue a listagem dos detalhes e nunca sugere a pessoa consultada como contraparte', function () {
    $leitor = new ProcessosDaPessoa(new LeitorResultados);
    $leitura = $leitor->ler([respostaJudicialFicticia('tjmg_processos', [
        ['processo' => 'A1', 'partes' => 'Autor: Fábrica Fictícia; Reu: NOME LTDA e outros', 'parte_consultada' => 'Reu: NOME LTDA e outros',
            'total_movimentacoes' => 37, 'valor_acao' => 'R$ 0,00'],
        ['processo' => 'A1', 'partes' => 'Autor: Nôme  Ltda; Ré: Nome Ltda', 'parte_consultada' => 'Ré: Nome Ltda',
            'distribuicao' => '31/02/2025', 'ultima_movimentacao' => '2026-02-31 — Juntada'],
        ['processo' => 'B2', 'partes' => 'Parte sem identificação', 'distribuicao' => 'ilegível'],
    ], 1000)], 'Nome Ltda');
    [$a, $b, $c] = array_values($leitura['itens']);

    expect($a)->toMatchArray(['lado' => 're', 'contra' => 'Fábrica Fictícia', 'detalhado' => false, 'valor' => null, 'ativo' => null])
        ->and($b)->toMatchArray(['contra' => null, 'ato_em' => null, 'ato' => 'Juntada', 'distribuido_em' => null])
        ->and($c)->toMatchArray(['lado' => 'sem_lado', 'contra' => null, 'distribuido_em' => null, 'partes' => 'Parte sem identificação'])
        ->and($leitor->pagina($leitura, []))->toMatchArray(['total' => 3, 'publicado' => 1000, 'detalhados' => 1]);
});

it('ordena por valor, distribuição e ato e mantém os totais do recorte ao refinar', function () {
    $leitor = new ProcessosDaPessoa(new LeitorResultados);
    $re = ['polo' => 'Ré', 'situacao' => 'Ativo'];
    $leitura = $leitor->ler([
        respostaJudicialFicticia('tjmg_processos', [
            ['processo' => 'Pequeno', 'valor' => 1, 'distribuicao' => '01/01/2024', 'partes' => 'Autor: Águia Azul',
                'ultima_movimentacao' => today('America/Sao_Paulo')->subDays(5)->format('d/m/Y').': Audiência'] + $re,
            ['processo' => 'Grande', 'valor' => 30, 'distribuicao' => '01/12/2024', 'partes' => 'Autor: AGUIA  AZUL',
                'ultima_movimentacao' => today('America/Sao_Paulo')->subDays(365)->toDateString().' - Juntada'] + $re,
            ['processo' => 'Sem valor', 'classe' => 'Execução', 'distribuicao' => '01/01/2025', 'polo' => 'Autor'],
            ['processo' => 'Lista', 'distribuicao' => '01/01/2026'],
        ]),
        respostaJudicialFicticia('trt2_processos', [['processo' => 'Outro', 'valor' => 999]]),
    ], 'Nome Inventado');
    $base = ['fontes' => ['tjmg_processos']];
    $pagina = fn ($p) => $leitor->pagina($leitura, $base + $p);
    $numeros = fn ($p) => array_column($pagina($p)['itens'], 'numero');

    expect($numeros([]))->toBe(['Grande', 'Pequeno', 'Sem valor', 'Lista'])
        ->and($numeros(['ordem' => 'novo']))->toBe(['Sem valor', 'Grande', 'Pequeno', 'Lista'])
        ->and($numeros(['ordem' => 'ato']))->toBe(['Pequeno', 'Grande', 'Sem valor', 'Lista'])
        ->and($numeros(['filtro' => 'recentes']))->toBe(['Pequeno'])
        ->and($numeros(['filtro' => 'parados']))->toBe(['Grande'])
        ->and($numeros(['filtro' => 'mesmo_nome']))->toBe(['Grande', 'Pequeno'])
        ->and($numeros(['lado' => 'sem_lado']))->toBe(['Lista'])
        ->and($numeros(['busca' => 'execucao', 'tribunal' => 'TJMG', 'filtro_lado' => 'autora']))->toBe(['Sem valor'])
        ->and($pagina(['filtro' => 'ativos', 'busca' => 'pequeno']))->toMatchArray(['total' => 4, 'achados' => 1, 'detalhados' => 1])
        ->and($pagina([])['resumo']['mesmo_nome'])->toBe(['nome' => 'Águia Azul', 'n' => 2]);
});

it('só chama de encerrado o processo que a origem deu como encerrado', function (?string $situacao, ?bool $ativo) {
    $leitura = (new ProcessosDaPessoa(new LeitorResultados))
        ->ler([respostaJudicialFicticia('tjmg_processos', [['processo' => 'A1', 'situacao' => $situacao]])], 'Nome Inventado');

    expect(array_values($leitura['itens'])[0]['ativo'])->toBe($ativo);
})->with([['Ativo', true], ['Baixado', false], ['Arquivado definitivamente', false], ['Suspenso', null], [null, null],
    ['MOVIMENTO', true], ['MOVIMENTO-AGUARDA DESPACHO', true], ['Tramitação prioritária', true], ['Julgado', null]]);

it('recorta a contraparte antes das contagens e deixa fora o total publicado sem nomes', function () {
    $leitor = new ProcessosDaPessoa(new LeitorResultados);
    $leitura = $leitor->ler([respostaJudicialFicticia('tjmg_processos', [
        ['processo' => 'A1', 'partes' => 'Autor: Banco Modelo S.A.; Ré: Nome Inventado', 'situacao' => 'Ativo'],
        ['processo' => 'A2', 'partes' => 'Autor: Nome Inventado; Ré: Banco Modelo S.A.'],
        ['processo' => 'A3', 'partes' => 'Autor: Banco Modelo Leasing; Ré: Nome Inventado'],
        ['processo' => 'A4', 'partes' => 'Autor: Banco; Ré: Nome Inventado'],
        ['processo' => 'A5'],
    ], 20)], 'Nome Inventado');
    $contra = ['contra' => 'BCO MODELO S/A'];
    $pagina = $leitor->pagina($leitura, $contra);

    expect($pagina)->toMatchArray(['total' => 2, 'achados' => 2, 'publicado' => null])
        ->and($pagina['contagens'])->toMatchArray(['re' => 1, 'autora' => 1, 'ativos' => 1, 'tribunais' => [['nome' => 'TJMG', 'n' => 2]]])
        ->and(array_column($leitor->pagina($leitura, $contra + ['lado' => 're'])['itens'], 'numero'))->toBe(['A1'])
        ->and($leitor->pagina($leitura, ['contra' => 'Banco']))->toMatchArray(['total' => 0, 'publicado' => null]);
});

it('entrega de uma vez as páginas até o processo pedido', function () {
    $leitor = new ProcessosDaPessoa(new LeitorResultados);
    $leitura = $leitor->ler([respostaJudicialFicticia('tjmg_processos',
        array_map(fn ($i) => ['processo' => 'P'.$i, 'valor' => 100 - $i], range(1, 40)))], 'Nome Inventado');

    expect($leitor->pagina($leitura, ['ate' => 'P20'])['itens'])->toHaveCount(24)
        ->and($leitor->pagina($leitura, ['ate' => 'P3'])['itens'])->toHaveCount(12)
        ->and($leitor->pagina($leitura, ['ate' => 'Sumiu'])['itens'])->toHaveCount(12);
});
