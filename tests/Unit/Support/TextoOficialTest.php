<?php

use App\Support\Consultas\MotivoCepim;
use App\Support\TextoOficial;

/**
 * Todos os valores de entrada aqui foram MEDIDOS na API oficial da CGU em 2026-09-04 (CEIS, CNEP,
 * CEPIM e acordos de leniência) ou no campo `forma_de_tributacao` da RFB — nenhum é inventado.
 */
it('devolve nome gritado em forma de gente', function (string $bruto, string $esperado) {
    expect(TextoOficial::nomeProprio($bruto))->toBe($esperado);
})->with([
    'razão social simples' => ['INSTITUTO DE ESTUDOS SOCIO AMBIENTAIS', 'Instituto de Estudos Socio Ambientais'],
    'sufixo societário sobrevive' => ['BANCO DO NORDESTE DO BRASIL S.A.', 'Banco do Nordeste do Brasil S.A.'],
    'EIRELI não vira Eireli' => ['ÁGIL EIRELI', 'Ágil EIRELI'],
    'acento por dicionário' => ['MINISTERIO PUBLICO DA UNIAO', 'Ministério Público da União'],
    'composto com hífen capitaliza dos dois lados' => ['CONTROLADORIA-GERAL DA UNIAO', 'Controladoria-Geral da União'],
    'UF no fim continua sigla' => ['PREFEITURA DE RENASCENÇA - PR', 'Prefeitura de Renascença - PR'],
    'travessão abre outra oração' => ['NOVONOR S.A - EM RECUPERACAO JUDICIAL', 'Novonor S.A - Em Recuperação Judicial'],
    'ligação no meio fica minúscula' => ['ODEBRECHT COMERCIALIZADORA DE ENERGIA S.A. EM LIQUIDACAO', 'Odebrecht Comercializadora de Energia S.A. em Liquidação'],
    'sigla de tributo veio do CadastroFonte' => ['ISENTO DO IRPJ', 'Isento do IRPJ'],
    'o valor mais comum da RFB' => ['LUCRO PRESUMIDO', 'Lucro Presumido'],
]);

it('não toca em texto que já tem minúscula', function (string $bruto) {
    expect(TextoOficial::nomeProprio($bruto))->toBe($bruto);
})->with([
    'Ministério do Meio Ambiente e Mudança do Clima - Unidades com vínculo direto',
    'Controladoria-Geral da União',
    'Impedimento/proibição de contratar com prazo determinado',
]);

it('é idempotente — a 2ª passada não muda nada', function (string $bruto) {
    $uma = TextoOficial::nomeProprio($bruto);

    expect(TextoOficial::nomeProprio($uma))->toBe($uma);
})->with([
    'PREFEITURA DE RENASCENÇA - PR',
    'CONTROLADORIA-GERAL DA UNIAO',
    'NOVONOR S.A - EM RECUPERACAO JUDICIAL; OEC S.A.',
    'MINISTERIO PUBLICO DA UNIAO',
]);

it('não inventa acento em nome próprio fora do dicionário', function () {
    // `SOCIO` e `AMBIENTAIS` não estão no dicionário e saem sem acento de propósito: a regra 2 vale
    // para qualquer palavra desconhecida, e é o que impede `MAZAGAO` de virar um Mazagão chutado.
    expect(TextoOficial::nomeProprio('FLORESTA NACIONAL DO AMAPA'))->toBe('Floresta Nacional do Amapa');
    expect(TextoOficial::nomeProprio('ASSENTAMENTO PIQUIAZAL'))->toBe('Assentamento Piquiazal');
});

it('UF de 2 letras só é sigla no fim ou depois de travessão', function () {
    // `SE` no meio é a palavra, não Sergipe — por isso as UFs têm regra de posição em vez de
    // entrarem na lista de siglas.
    expect(TextoOficial::nomeProprio('SE ASSOCIACAO DE MORADORES SE'))->toBe('Se Associação de Moradores SE');
});

it('transcrição só colapsa espaço e nunca reescreve', function () {
    $bruto = "PRESTACAO DE SERVICOS DE ASSISTENCIA TECNICA E EXTENSAO RURAL DE   210FAMILIAS,\n"
        .'DE DOIS PROJETOS DE ASSENTAMENTOS DA REFORMA AGRARIA  PANCADADO CAMAIPI';

    $saida = TextoOficial::transcricao($bruto);

    expect($saida)->toContain('210FAMILIAS')          // truncamento da origem, preservado
        ->toContain('PANCADADO CAMAIPI')              // idem — não vira "Pancada do Camaipi"
        ->not->toContain('  ')                        // espaço repetido colapsado
        ->not->toContain("\n");
});

it('devolve null para vazio, nunca string vazia', function () {
    expect(TextoOficial::nomeProprio(null))->toBeNull();
    expect(TextoOficial::nomeProprio('   '))->toBeNull();
    expect(TextoOficial::transcricao(''))->toBeNull();
    expect(MotivoCepim::rotulo(null))->toBeNull();
});

it('traduz os motivos do CEPIM e devolve o que a origem truncou', function (string $bruto, string $esperado) {
    expect(MotivoCepim::rotulo($bruto))->toBe($esperado);
})->with([
    'o mais frequente' => ['INSTAURACAO DE TOMADA DE CONTAS ESPECIAL', 'Instauração de tomada de contas especial'],
    'o do lote 557' => ['NAO APRESENTACAO DE DOCUMENTACAO COMPLEMENTAR', 'Não apresentação de documentação complementar'],
    'FIS. era FÍSICA' => ['IRREGULARIDADE NA EXECUCAO FIS. E FINANCEIRA', 'Irregularidade na execução física e financeira'],
    'INSTR. era INSTRUMENTO' => ['DESCUMPRIMENTO DE CLAUSULA/CONDICAO DO INSTR.', 'Descumprimento de cláusula ou condição do instrumento'],
    'C/PROG TRAB era o programa de trabalho' => ['UTILIZOU OS RECURSOS EM DESACORDO C/PROG TRAB', 'Utilizou os recursos em desacordo com o programa de trabalho'],
    'sigla com ponto vira sigla limpa' => ['INSCRICAO POR DECISAO DO T.C.U.', 'Inscrição por decisão do TCU'],
    'o único que a CGU já manda acentuado' => ['MOTIVO NÃO ESPECIFICADO', 'Motivo não especificado'],
]);

it('motivo fora do mapa cai na regra genérica e nunca é inventado', function () {
    // A regra do desconhecido: quem vir isto na tela está vendo o que a CGU mandou. O caminho de
    // deixá-lo bonito é medir de novo e acrescentar a linha na tabela.
    expect(MotivoCepim::rotulo('MOTIVO QUE A CGU CRIOU DEPOIS'))->toBe('Motivo que a CGU criou depois');
});

it('a tabela do CEPIM cobre os 21 motivos medidos em 2026-09-04', function () {
    // 600 registros amostrados na API oficial (40 páginas, sem filtro de alvo). Se a CGU acrescentar
    // vocabulário, este número muda — e a mudança tem de ser deliberada, com nova medição.
    expect(MotivoCepim::total())->toBe(21);
});
