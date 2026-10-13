<?php

use App\Services\Pgfn\ImportadorInscricoesPgfn;

/**
 * Layout dos dados abertos da PGFN, medido em 2026-09-25 na posição 06/2026. Os três sistemas têm
 * cabeçalhos DIFERENTES — o importador lê pelo nome da coluna, nunca pela posição.
 */
const PGFN_CAB_SIDA = 'CPF_CNPJ;TIPO_PESSOA;TIPO_DEVEDOR;NOME_DEVEDOR;UF_DEVEDOR;UNIDADE_RESPONSAVEL;NUMERO_INSCRICAO;TIPO_SITUACAO_INSCRICAO;SITUACAO_INSCRICAO;RECEITA_PRINCIPAL;DATA_INSCRICAO;INDICADOR_AJUIZADO;VALOR_CONSOLIDADO';
const PGFN_CAB_PREV = 'CPF_CNPJ;TIPO_PESSOA;TIPO_DEVEDOR;NOME_DEVEDOR;UF_DEVEDOR;UNIDADE_RESPONSAVEL;NUMERO_INSCRICAO;TIPO_SITUACAO_INSCRICAO;SITUACAO_INSCRICAO;TIPO_CREDITO;DATA_INSCRICAO;INDICADOR_AJUIZADO;VALOR_CONSOLIDADO';
const PGFN_CAB_FGTS = 'CPF_CNPJ;TIPO_PESSOA;TIPO_DEVEDOR;NOME_DEVEDOR;UF_DEVEDOR;UNIDADE_RESPONSAVEL;ENTIDADE_RESPONSAVEL;UNIDADE_INSCRICAO;NUMERO_INSCRICAO;TIPO_SITUACAO_INSCRICAO;SITUACAO_INSCRICAO;RECEITA_PRINCIPAL;DATA_INSCRICAO;INDICADOR_AJUIZADO;VALOR_CONSOLIDADO';

function pgfnLinha(ImportadorInscricoesPgfn $imp, string $cabecalho, string $linha, string $sistema): ?string
{
    return $imp->transformarLinha($imp->mapearCabecalho($cabecalho), $linha, $sistema);
}

it('projeta a inscrição de PJ com CNPJ inteiro e valor canônico', function () {
    $saida = pgfnLinha(
        new ImportadorInscricoesPgfn,
        PGFN_CAB_SIDA,
        '84.461.748/0001-81;Pessoa jurídica;PRINCIPAL;ACBR COMPUTADORES DA AMAZONIA LTDA;SP;AMAZONAS;2179900094488;Em cobrança;ATIVA AJUIZADA;Receita da dívida ativa - PIS;30/11/1999;SIM;136981.90',
        'SIDA',
    );

    expect(explode("\t", (string) $saida))->toBe([
        'SIDA', '84461748000181', 'J', 'PRINCIPAL', 'ACBR COMPUTADORES DA AMAZONIA LTDA', 'SP', 'AMAZONAS',
        '2179900094488', 'Em cobrança', 'ATIVA AJUIZADA', 'Receita da dívida ativa - PIS', '1999-11-30', 'S', '136981.90',
    ]);
});

it('guarda o CPF na máscara da origem e o nome na forma canônica', function () {
    $saida = pgfnLinha(
        new ImportadorInscricoesPgfn,
        PGFN_CAB_SIDA,
        mb_convert_encoding('XXX273.578XX;Pessoa física;CORRESPONSAVEL;José  Chiang;SP;AMAZONAS;2179900094488;Em cobrança;ATIVA AJUIZADA;Receita da dívida ativa - PIS;30/11/1999;NAO;.00', 'ISO-8859-1', 'UTF-8'),
        'SIDA',
    );
    $campos = explode("\t", (string) $saida);

    expect($campos[1])->toBe('***273578**')
        ->and($campos[2])->toBe('F')
        ->and($campos[3])->toBe('CORRESPONSAVEL')
        ->and($campos[4])->toBe('JOSE CHIANG')
        ->and($campos[8])->toBe('Em cobrança')
        ->and($campos[12])->toBe('N')
        ->and($campos[13])->toBe('0.00');
});

it('lê a receita do PREV em TIPO_CREDITO e o FGTS pelo cabeçalho de 15 colunas', function () {
    $imp = new ImportadorInscricoesPgfn;

    $prev = explode("\t", (string) pgfnLinha($imp, PGFN_CAB_PREV,
        '15.157.811/0001-78;Pessoa jurídica;Principal;EMPRESA LIBERDADE LTDA;BA;1ª REGIÃO;354880225;Em cobrança;INSCRICAO DE CREDITO EM DIVIDA ATIVA;Contribuição Segurados;01/02/2020;NAO;1500.10', 'PREV'));
    $fgts = explode("\t", (string) pgfnLinha($imp, PGFN_CAB_FGTS,
        '14.294.326/0001-83;Pessoa jurídica;Principal;IMOBILIARIA FORTALEZA LTDA;AC;ACRE;PGFN;1ª REGIÃO;FGAC202200129;Em cobrança;AJUIZADA;Contribuições FGTS;21/12/2022;SIM;56338.12', 'FGTS'));

    expect($prev[0])->toBe('PREV')->and($prev[3])->toBe('PRINCIPAL')->and($prev[10])->toBe('Contribuição Segurados')
        ->and($fgts[7])->toBe('FGAC202200129')->and($fgts[10])->toBe('Contribuições FGTS')->and($fgts[13])->toBe('56338.12');
});

it('não inventa data nem valor que a origem não deu', function () {
    $campos = explode("\t", (string) pgfnLinha(new ImportadorInscricoesPgfn, PGFN_CAB_PREV,
        '15.157.811/0001-78;Pessoa jurídica;Principal;X LTDA;BA;1ª REGIÃO;354880225;Em cobrança;CADASTRAMENTO;Não Informado;;NAO;abc', 'PREV'));

    expect($campos[11])->toBe('\\N')->and($campos[13])->toBe('\\N');
});

it('descarta linha com contagem de campos errada em vez de deslocar colunas', function () {
    expect(pgfnLinha(new ImportadorInscricoesPgfn, PGFN_CAB_SIDA, 'a;b;c', 'SIDA'))->toBeNull();
});

it('recusa cabeçalho sem as colunas que a busca usa', function () {
    expect(fn () => (new ImportadorInscricoesPgfn)->mapearCabecalho('CPF_CNPJ;NOME'))
        ->toThrow(RuntimeException::class, 'layout mudou');
});
