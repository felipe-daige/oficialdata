<?php

use App\Support\Consultas\BuscaReversa;
use App\Support\Reports\ListaEstruturadaPdf;

it('linha "Rótulo: valor · Rótulo: valor" vira tabela quando os campos cabem em colunas', function () {
    $lista = ListaEstruturadaPdf::de([
        'Nome: FABIANA MONTEIRO · CPF: 186.886.208-90 · Nascimento: 27/12/1974 · Sexo: F - FEMININO · No seu cadastro: seu cliente',
        'Nome: FABIANA M CONTI · CPF: 529.982.247-25 · Nascimento: 01/02/1980 · Sexo: F - FEMININO',
    ]);

    expect($lista['forma'])->toBe('tabela')
        ->and($lista['colunas'])->toBe(['Nome', 'CPF', 'Nascimento', 'Sexo', 'No seu cadastro'])
        ->and($lista['registros'][0]['CPF'])->toBe('186.886.208-90')
        ->and($lista['registros'][1])->not->toHaveKey('No seu cadastro');
});

it('registro com muitos campos ou texto longo vira ficha, sem perder trecho sem rótulo', function () {
    $lista = ListaEstruturadaPdf::de([
        'Processo: 0005639-61.2005.8.26.0539 · Classe: Execução Fiscal · Distribuição: 17/07/2025 às 00:35 - Direcionada · Valor da ação: R$ 101.629,52 · Partes: Exeqte: União Federal - PRFN; Reqdo: Menegazzo e Cia Ltda · sem advogado · Movimentações: 10',
    ]);

    expect($lista['forma'])->toBe('fichas')
        ->and($lista['registros'][0]['Distribuição'])->toBe('17/07/2025 às 00:35 - Direcionada')
        ->and($lista['registros'][0]['Partes'])->toBe('Exeqte: União Federal - PRFN; Reqdo: Menegazzo e Cia Ltda · sem advogado')
        ->and($lista['registros'][0]['Movimentações'])->toBe('10');
});

it('lista sem rótulos continua linha simples', function () {
    expect(ListaEstruturadaPdf::de(['Alienação fiduciária', '6201502 — Web design'])['forma'])->toBe('simples')
        ->and(ListaEstruturadaPdf::de(['Nome: FULANO · CPF: 1', 'texto solto'])['forma'])->toBe('simples');
});

it('busca reversa abre pelo termo pesquisado e só quando o lote inteiro é busca por argumento', function () {
    $dados = [
        '_alvo_contexto' => ['nome' => 'F. D. D. SERVICOS LTDA', 'placa' => 'pvy3b70'],
        'confirmacao_veicular' => ['proprietario_nome' => 'DIRCE KUCARCZ MULLER', 'nada_consta' => false],
    ];

    expect(BuscaReversa::de(['confirmacao_veicular'], $dados))
        ->toBe(['tipo' => 'PLACA', 'termo' => 'PVY3B70', 'achado' => 'DIRCE KUCARCZ MULLER'])
        ->and(BuscaReversa::de(['titular_telefone'], ['_alvo_contexto' => ['telefone' => '71984778545'], 'titular_telefone' => ['nada_consta' => true]]))
        ->toBe(['tipo' => 'TELEFONE', 'termo' => '(71) 98477-8545', 'achado' => null])
        // Fonte que fala do próprio alvo no mesmo lote: relatório comum.
        ->and(BuscaReversa::de(['confirmacao_veicular', 'cnd_federal'], $dados))->toBeNull()
        ->and(BuscaReversa::de([], $dados))->toBeNull();
});
