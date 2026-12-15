<?php

use App\Services\Relatorios\MontarRelatorioImovel;
use App\Support\Reports\LaudoImovel;
use App\Support\Reports\LaudoMatricula;
use App\Support\Reports\TextoPdf;

/*
 * Preço, número e resultado chegam como a origem escreveu: "R$ 420.000,00", "Cz$ 1.000.000", "SUCESSO".
 * No PDF o comprador lê um dado por campo, sem código interno e sem valor partido em duas linhas.
 */

// Espaço que não quebra.
const NB = "\u{00A0}";

it('valor, quantidade e ato não se partem entre duas linhas', function () {
    expect(TextoPdf::junto('1 protesto, R$ 3.200,00'))->toBe('1'.NB.'protesto, R$'.NB.'3.200,00')
        ->and(TextoPdf::junto('Cz$ 1.000.000'))->toBe('Cz$'.NB.'1.000.000')
        ->and(TextoPdf::junto('Ato Av.5'))->toBe('Ato'.NB.'Av.5')
        ->and(TextoPdf::junto('até 30 dias na data'))->toContain('30'.NB.'dias');
});

it('a última palavra não fica sozinha na linha de baixo', function () {
    expect(TextoPdf::junto('Peça o comprovante de quitação antes de pagar o sinal.'))->toEndWith('pagar'.NB.'o'.NB.'sinal.')
        ->and(TextoPdf::junto('Veja abaixo o que significa e o que pedir. Há mais 1 para confirmar.'))->toEndWith('1'.NB.'para'.NB.'confirmar.')
        // Texto curto não precisa: prender tudo o impediria de quebrar.
        ->and(TextoPdf::junto('Nada consta'))->toBe('Nada consta');
});

it('dinheiro de moeda antiga diz que é antigo', function () {
    expect(TextoPdf::dinheiro('R$ 420.000,00'))->toBe('R$'.NB.'420.000,00')
        ->and(TextoPdf::dinheiro('Cz$ 1.000.000'))->toBe('Cz$'.NB.'1.000.000 (moeda'.NB.'antiga)')
        ->and(TextoPdf::dinheiro('420.000,00'))->toBe('420.000,00')
        ->and(TextoPdf::dinheiro(null))->toBeNull()->and(TextoPdf::dinheiro('  '))->toBeNull();
});

it('o resultado da consulta sai em português de gente, nunca em código', function (string $situacao, ?string $status, string $grupo, string $esperado) {
    expect(LaudoImovel::resultado(['situacao' => $situacao, 'status_texto' => $status, 'grupo' => $grupo, 'rotulo' => 'X']))->toBe($esperado);
})->with([
    ['negativa', 'Negativa', 'fiscal', 'Nada consta'], ['negativa', 'SUCESSO', 'protesto', 'Nada consta'], ['negativa', 'NAO_ENCONTRADA', 'divida', 'Nada consta'], ['negativa', null, 'processos', 'Nada consta'],
    ['positiva', 'Positiva', 'fiscal', 'Consta'], ['positiva', 'sucesso', 'protesto', 'Consta'], ['positiva', null, 'sancao', 'Consta'],
    ['negativa', 'CERTIDÃO POSITIVA COM EFEITOS DE NEGATIVA', 'fiscal', 'Vale como negativa'],
    ['positiva', '1 protesto, R$ 3.200,00', 'protesto', '1'.NB.'protesto, R$'.NB.'3.200,00'],
    ['negativa', 'ATIVA', 'cadastral', 'Regular'], ['positiva', 'SUSPENSA', 'cadastral', 'Irregular: suspensa'],
    ['indeterminada', 'INDETERMINADO', 'fiscal', 'Não saiu pela internet'], ['nao_respondeu', 'INDISPONIVEL', 'fiscal', 'Não respondeu'], ['nao_consultada', null, 'fiscal', 'Não consultada'],
]);

it('o resultado de processos diz quantos são', function () {
    $l = ['situacao' => 'positiva', 'status_texto' => null, 'grupo' => 'processos', 'rotulo' => 'Processos do TJMS'];

    expect(LaudoImovel::resultado($l, [['tribunal' => 'Processos do TJMS'], ['tribunal' => 'Processos do TJMS'], ['tribunal' => 'Outro']]))->toBe('2'.NB.'processos')
        ->and(LaudoImovel::resultado($l, [['tribunal' => 'Processos do TJMS']]))->toBe('1'.NB.'processo');
});

it('o ponto conta os processos: 12 não são "um processo"', function () {
    $linha = ['situacao' => 'positiva', 'status_texto' => null, 'grupo' => 'processos', 'rotulo' => 'Processos do TJMS', 'chave' => 'x'];
    $titulo = fn (int $n) => LaudoImovel::pontos(['leituraDados' => ['onus_vigentes' => []], 'vendedores' => [['nome' => 'MARIA DA SILVA', 'linhas' => [$linha], 'processos' => array_fill(0, $n, ['tribunal' => 'Processos do TJMS'])]]])[0]['titulo'];

    expect($titulo(1))->toBe('Parte num processo')->and($titulo(12))->toBe('Parte em 12'.NB.'processos');
});

it('detalhe do ponto: cabe numa linha, vai numa linha; não cabe, cada dado na sua', function () {
    $detalhe = fn (string $credor) => LaudoImovel::pontos(['leituraDados' => ['onus_vigentes' => [['tipo' => 'hipoteca', 'ato' => 'R.5', 'credor' => $credor, 'valor' => 'R$ 280.000,00']]]])[0]['detalhe'];

    expect($detalhe('BANCO EXEMPLO S.A.'))->toBe(['Banco Exemplo S.A. · R$'.NB.'280.000,00 · Ato'.NB.'R.5'])
        ->and($detalhe('BANCO EXEMPLO DE INVESTIMENTOS, CRÉDITO E FINANCIAMENTO S.A.'))->toBe(['Banco Exemplo de Investimentos, Crédito e Financiamento S.A.', 'R$'.NB.'280.000,00 · Ato'.NB.'R.5']);
});

it('o processo sai em campos, com o tribunal lido do número', function () {
    // `tribunal` do relatório é o nome da consulta; o tribunal mesmo está no número CNJ.
    expect(LaudoImovel::processo(['tribunal' => 'Processos (busca nacional)', 'numero' => '08123456720258120001', 'classe' => 'EXECUÇÃO DE TÍTULO EXTRAJUDICIAL', 'distribuicao' => '03/05/2025', 'valor' => 'R$ 96.000,00']))
        ->toBe(['tipo' => 'Execução de título extrajudicial', 'tribunal' => 'TJMS', 'numero' => '0812345-67.2025.8.12.0001', 'desde' => '03/05/2025', 'valor' => 'R$'.NB.'96.000,00'])
        ->and(LaudoImovel::processo(['tribunal' => 'Processos do TJMS', 'numero' => '123', 'classe' => '', 'distribuicao' => '']))
        ->toBe(['tipo' => 'Processo', 'tribunal' => 'Processos do TJMS', 'numero' => '123', 'desde' => null, 'valor' => null]);
});

it('cada dono da matrícula vira um registro com os mesmos campos', function () {
    $donos = LaudoMatricula::donos(['proprietarios_atuais' => [
        ['nome' => 'MARIA DA SILVA', 'documento' => '52998224725', 'fracao' => '50%', 'forma_aquisicao' => 'compra_e_venda', 'data_aquisicao' => '12/03/2022', 'ato' => 'R.4'],
        ['nome' => null, 'nome_nao_conferido' => true, 'documento' => null, 'documento_ilegivel' => true],
    ]]);

    expect($donos)->toBe([
        ['nome' => 'Maria da Silva', 'documento' => 'CPF 529.982.247-25', 'parte' => '50%', 'desde' => '12/03/2022', 'como' => 'Compra e venda', 'ato' => 'R.4'],
        ['nome' => 'Nome não conferido no documento', 'documento' => 'Documento ilegível', 'parte' => null, 'desde' => null, 'como' => null, 'ato' => null],
    ]);
});

it('cada ônus vira um cartão com campos; campo vazio não aparece', function () {
    $onus = LaudoMatricula::onus(['onus_vigentes' => [
        ['ato' => 'Av.5', 'tipo' => 'penhora', 'data' => '10/08/2025', 'credor' => 'BANCO EXEMPLO S.A.', 'credor_documento' => '11222333000181', 'processo' => '08123456720258120001', 'valor' => 'R$ 96.000,00', 'observacao' => null],
        ['ato' => 'R.2', 'tipo' => 'servidao', 'credor' => null, 'credor_nao_conferido' => true],
    ]]);

    expect($onus[0])->toMatchArray(['tipo' => 'Penhora', 'cor' => 'vermelho'])
        ->and($onus[0]['campos'])->toBe([
            ['Credor', 'Banco Exemplo S.A.', true], ['Valor', 'R$'.NB.'96.000,00', false], ['Registrado em', '10/08/2025', false], ['Ato na matrícula', 'Av.5', false],
            ['CNPJ do credor', '11.222.333/0001-81', false], ['Processo', '0812345-67.2025.8.12.0001', true],
        ])
        ->and($onus[1]['cor'])->toBe('info')
        ->and($onus[1]['campos'])->toBe([['Em favor de', 'Não conferido no documento', true], ['Ato na matrícula', 'R.2', false]]);
});

it('cada venda da história do imóvel tem data, forma, valor e uma linha por pessoa', function () {
    $v = LaudoMatricula::cadeia(['cadeia' => [['ato' => 'R.4', 'data' => '12/03/2022', 'forma' => 'compra_e_venda', 'valor' => 'R$ 420.000,00',
        'transmitentes' => [['nome' => 'JOÃO PEREIRA', 'documento' => '12345678909']], 'adquirentes' => [['nome' => 'MARIA DA SILVA', 'documento' => '52998224725'], ['nome' => 'PEDRO LIMA', 'documento' => null]]]]]);

    expect($v)->toBe([['data' => '12/03/2022', 'ato' => 'R.4', 'forma' => 'Compra e venda', 'valor' => 'R$'.NB.'420.000,00',
        'de' => [['João Pereira', 'CPF 123.456.789-09']], 'para' => [['Maria da Silva', 'CPF 529.982.247-25'], ['Pedro Lima', null]], 'observacao' => null]]);
});

it('o valor da ação sai igual, venha a origem como vier', function (mixed $valor, ?string $esperado) {
    expect(LaudoImovel::processo(['numero' => '1', 'valor' => $valor])['valor'])->toBe($esperado);
})->with([
    ['R$ 1.234,56', 'R$'.NB.'1.234,56'], ['1.234,56', 'R$'.NB.'1.234,56'], ['1234.56', 'R$'.NB.'1.234,56'], [1234.5, 'R$'.NB.'1.234,50'], ['R$ 1.000', 'R$'.NB.'1.000,00'], ['1.000', 'R$'.NB.'1.000,00'], ['12.500.000', 'R$'.NB.'12.500.000,00'],
    ['', null], [null, null], ['R$ 0,00', null], ['0', null], ['segredo de justiça', null],
]);

it('antes de assinar: todo item da lista oficial tem título de uma linha, explicação e a quem pedir', function () {
    foreach ([...MontarRelatorioImovel::CHECKLIST, ...MontarRelatorioImovel::CHECKLIST_ANUNCIAR] as $item) {
        $i = LaudoImovel::itemDaLista($item);
        // Texto trocado na lista sem passar pelo laudo cai aqui: o título curto é ligado ao item exato.
        expect($i['curto'])->toBeTrue($item[0])->and(mb_strlen($i['titulo']))->toBeLessThanOrEqual(48)->and(mb_strlen($i['apoio']))->toBeLessThanOrEqual(165, $i['titulo'])->and($i['quem'])->not->toBe('');
    }
    // Item novo, ainda sem título curto, sai como está: nunca some nem herda a explicação de outro.
    expect(LaudoImovel::itemDaLista(['Habite-se de outra coisa', 'Motivo']))->toBe(['titulo' => 'Habite-se de outra coisa', 'apoio' => 'Motivo', 'quem' => null, 'curto' => false]);
});

it('antes de assinar: o que a lista afirma é o que a lei diz', function () {
    $lista = collect(MontarRelatorioImovel::CHECKLIST)->mapWithKeys(fn ($i) => [$i[0] => $i[1]]);
    $de = fn (string $trecho) => $lista->first(fn ($porque, $item) => str_contains($item, $trecho));

    // CC art. 1.647, I: só a separação absoluta dispensa, e na obrigatória isso é discutido. Nunca "separação total" seca.
    expect($de('cônjuge'))->toContain('pacto antenupcial')->toContain('união estável')
        // Provimento CNJ 188/2024: quem consulta é o cartório, antes da escritura.
        ->and($de('CNIB'))->toContain('cartório de notas')
        // Lei 4.591/64 e CC art. 1.345: só existe em condomínio.
        ->and($de('condomínio'))->toContain('Se o imóvel fica em condomínio')
        // Prefeitura dá o habite-se; quem averba é o cartório de imóveis.
        ->and($de('Habite-se'))->toContain('prefeitura')->toContain('cartório de imóveis')
        ->and($lista->keys()->first(fn ($i) => str_contains($i, 'inteiro teor')))->toContain('30 dias');
});

it('antes de assinar: não pede ata de empresa a quem é pessoa física, nem cônjuge a empresa; na dúvida, pede os dois', function () {
    $itens = fn (array $docs) => collect(MontarRelatorioImovel::checklist('compra', false, $docs))->pluck(0)->implode(' | ');

    expect($itens(['52998224725', '11144477735']))->not->toContain('contrato social')->toContain('cônjuge')
        ->and($itens(['11222333000181']))->toContain('contrato social')->not->toContain('cônjuge')
        ->and($itens(['52998224725', '11222333000181']))->toContain('contrato social')->toContain('cônjuge')
        ->and($itens(['52998224725', '']))->toContain('contrato social')->toContain('cônjuge')
        ->and($itens([]))->toContain('contrato social')->toContain('cônjuge');
});

it('quem recebe o direito não é chamado de credor quando não há dívida', function () {
    $rotulo = fn (string $tipo) => LaudoMatricula::onus(['onus_vigentes' => [['tipo' => $tipo, 'credor' => 'FULANO DE TAL']]])[0]['campos'][0][0];

    expect($rotulo('hipoteca'))->toBe('Credor')->and($rotulo('penhora'))->toBe('Credor')->and($rotulo('usufruto'))->toBe('Em favor de')->and($rotulo('compromisso_compra_venda'))->toBe('Em favor de');
});

it('nome longo de consulta perde só o parêntese do fim, e só quando não confunde com outra', function () {
    $longo = 'TJMS / e-SAJ: Processos do 1º grau (Mato Grosso do Sul)';
    expect(LaudoImovel::fonte($longo))->toBe('TJMS / e-SAJ: Processos do 1º grau')
        ->and(LaudoImovel::fonte('CND Federal (Receita e PGFN)'))->toBe('CND Federal (Receita e PGFN)')
        ->and(LaudoImovel::fonte($longo, [$longo, 'TJMS / e-SAJ: Processos do 1º grau (outra comarca distante)']))->toBe($longo);
});

it('consultas sem resposta aparecem agrupadas por pessoa, uma linha para cada', function () {
    $pontos = LaudoImovel::pontos(['leituraDados' => ['onus_vigentes' => []], 'vendedores' => [['nome' => 'MARIA DA SILVA', 'linhas' => []]], 'achadosMatricula' => [['nome' => 'PEDRO LIMA', 'linhas' => []]],
        'semResposta' => ['CNDT (MARIA DA SILVA)', 'CND Federal (MARIA DA SILVA)', 'CNDT (PEDRO LIMA)', 'Certidão de IPTU']]);

    expect($pontos[0]['detalhe'])->toBe(['Maria da Silva: CNDT, CND Federal', 'Pedro Lima: CNDT', 'Certidão de IPTU']);
});
