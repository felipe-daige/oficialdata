<?php

use App\Services\Consultas\Rffp\RelatorioRffp;

/**
 * Leitor do PDF de representações fiscais para fins penais (RFFP), sobre o texto do `pdftotext
 * -layout`. A fixture copia o layout do relatório real (recon de 22/12/2026), com nomes e números
 * inventados: colunas que encolhem na última página e quebra de página no meio de um bloco.
 */
$texto = fn () => file_get_contents(base_path('tests/Fixtures/Rffp/relatorio-raiz.txt'));

it('lê o cabeçalho e uma representação por bloco, com processo, unidade e data do envio', function () use ($texto) {
    $r = RelatorioRffp::ler($texto());

    expect($r['pesquisa'])->toBe('CNPJ RAIZ: 11.222.333/xxxx-xx')
        ->and($r['periodo'])->toBe('14/11/2018 a 22/12/2026')
        ->and($r['emitido_em'])->toBe('22/12/2026 16:38:28')
        ->and($r['registros'])->toHaveCount(3);

    $primeiro = $r['registros'][0];
    expect($primeiro['contribuinte'])->toBe('EMPRESA EXEMPLO DE OLEO S A')
        ->and($primeiro['documento'])->toBe('11.222.333/0643-47')
        ->and($primeiro['processo'])->toBe('10530.111111/2023-53')
        ->and($primeiro['area'])->toBe('FISCALIZAÇÃO')
        ->and($primeiro['unidade_receita'])->toBe('DRF-FEIRA DE SANTANA')
        ->and($primeiro['encaminhamento'])->toBe('Encaminhado ao MPF')
        ->and($primeiro['data_encaminhamento'])->toBe('06/08/2025')
        ->and($primeiro['responsaveis'])->toBe('FULANO DE TAL NETO (DIRETOR)')
        ->and($primeiro['responsaveis_lista'][0])->toBe(['nome' => 'FULANO DE TAL NETO', 'cargo' => 'DIRETOR', 'documento' => 'xxx.109.897-xx'])
        ->and($primeiro['tipificacao'])->toBe('CÓDIGO PENAL, ART. 337-A, INCISO III, COM REDAÇÃO DADA PELA LEI Nº 9.983/2000')
        ->and($primeiro['ilicito'])->toStartWith('Suprimir ou reduzir contribuição social previdenciária')
        ->and($primeiro['ilicito'])->toEndWith('contribuições sociais previdenciárias.');
});

it('separa várias tipificações e vários responsáveis, e o encaminhamento longo antes da data', function () use ($texto) {
    $segundo = RelatorioRffp::ler($texto())['registros'][1];

    expect($segundo['encaminhamento'])->toBe('ENCAMINHADO AO MPF MINISTERIO PUBLICO FEDERAL - RJ')
        ->and($segundo['data_encaminhamento'])->toBe('15/02/2023')
        ->and($segundo['responsaveis'])->toBe('BELTRANO SOUZA (DIRETOR); CICRANA DAS GRACAS (PRESIDENTE)')
        ->and($segundo['tipificacoes'])->toHaveCount(2)
        ->and($segundo['tipificacoes'][1])->toBe(['artigo' => 'LEI Nº 8.137/90, ART. 1°, INCISO I', 'descricao' => 'Omitir informação, ou prestar declaração falsa as autoridades fazendárias.'])
        ->and($segundo['tipificacao'])->toContain('; LEI Nº 8.137/90, ART. 1°, INCISO I');
});

it('lê o bloco que atravessa a quebra de página com as colunas estreitas', function () use ($texto) {
    $terceiro = RelatorioRffp::ler($texto())['registros'][2];

    expect($terceiro['area'])->toBe('TRIBUTAÇÃO')
        ->and($terceiro['responsaveis'])->toBe('JOAO DA SILVA (SÓCIO ADMINISTRADOR); MARIA PEREIRA (SÓCIO ADMINISTRADOR)')
        ->and($terceiro['tipificacoes'])->toHaveCount(1)
        ->and($terceiro['ilicito'])->toEndWith('equiparado que lhe prestem serviços.');
});

it('texto sem bloco de contribuinte não inventa registro', function () {
    expect(RelatorioRffp::ler('')['registros'])->toBe([])
        ->and(RelatorioRffp::ler("MINISTÉRIO DA FAZENDA\nqualquer coisa")['registros'])->toBe([]);
});

it('confere o documento pelos dígitos visíveis do cabeçalho', function () {
    expect(RelatorioRffp::documentoConfere('CNPJ RAIZ: 11.222.333/xxxx-xx', '11222333'))->toBeTrue()
        ->and(RelatorioRffp::documentoConfere('CNPJ RAIZ: 11.222.333/xxxx-xx', '99222333'))->toBeFalse()
        ->and(RelatorioRffp::documentoConfere('CPF: xxx.109.897-xx', '12310989700'))->toBeTrue()
        ->and(RelatorioRffp::documentoConfere('CPF: xxx.109.897-xx', '12310989800'))->toBeFalse()
        ->and(RelatorioRffp::documentoConfere(null, '11222333'))->toBeTrue();
});
