<?php

use App\Services\Consultas\EprocCertidoes\CertidaoEprocDocumento;
use App\Services\Consultas\Pdf\TextoPdf;

it('preserva texto Unicode em fontes simples e compostas do mesmo PDF', function () {
    $pdf = <<<'PDF'
%PDF-1.4
1 0 obj
<< /Resources << /Font << /F1 2 0 R /F2 3 0 R >> >> >>
endobj
2 0 obj
<< /Type /Font /Subtype /TrueType /ToUnicode 4 0 R >>
endobj
3 0 obj
<< /Type /Font /Subtype /Type0 /Encoding /Identity-H /ToUnicode 5 0 R >>
endobj
4 0 obj
stream
2 beginbfchar
<41> <0041>
<42> <00C7>
endbfchar
endstream
endobj
5 0 obj
stream
2 beginbfchar
<0001> <0041>
<0002> <00C7>
endbfchar
endstream
endobj
6 0 obj
stream
BT /F1 12 Tf <4142> Tj /F2 12 Tf <00010002> Tj ET
endstream
endobj
%%EOF
PDF;

    expect(TextoPdf::identityH($pdf))->toBe('AÇ AÇ');
});

/**
 * As TRÊS certidões REAIS do eproc do TJSP, baixadas do portal público em 2026-09-18 com o CNPJ da
 * casa — pedidos 2502822 (cível 1º grau), 2515707 (criminal) e 2488753 (cível 2º grau), todas
 * negativas. Foram protocoladas pela REVENDA em setembro e baixadas pelo caminho direto: o mesmo
 * documento, sem intermediário.
 */
function pdfRealEproc(string $nome): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/EprocCertidoes/{$nome}.pdf"));
}

/**
 * PDF sintético no modelo do eproc, com o texto em literais — permite escrever os desfechos que a
 * origem ainda não nos deu (positiva, natureza trocada) sem inventar bytes de fonte.
 */
function pdfModeloEproc(string $corpo): string
{
    $linhas = implode("\n", array_map(
        fn (string $t) => '('.addcslashes($t, '()\\').') Tj',
        explode('|', $corpo),
    ));

    return "%PDF-1.4\n1 0 obj\nstream\nBT\n".$linhas."\nET\nendstream\nendobj\n%%EOF";
}

it('lê a certidão CÍVEL de 1º grau real, campo a campo', function () {
    $doc = CertidaoEprocDocumento::de(pdfRealEproc('tjsp_civel_1grau_pj_negativa'));

    expect($doc->nadaConsta())->toBeTrue()
        ->and($doc->numeroCertidao())->toBe('2502822')
        ->and($doc->registros())->toBe('AÇÕES CÍVEIS EM GERAL')
        ->and($doc->instancia())->toBe('Comarcas e Turmas Recursais (Primeiro Grau)')
        ->and($doc->emissao())->toBe('10/09/2026')
        ->and($doc->documento())->toBe('63112970')
        ->and($doc->nome())->toBe('F. D. D. SERVICOS LTDA');
});

it('lê a certidão CRIMINAL real, e ela declara a natureza dela', function () {
    $doc = CertidaoEprocDocumento::de(pdfRealEproc('tjsp_criminal_1grau_pj_negativa'));

    expect($doc->nadaConsta())->toBeTrue()
        ->and($doc->numeroCertidao())->toBe('2515707')
        ->and($doc->registros())->toBe('AÇÕES CRIMINAIS')
        ->and($doc->instancia())->toBe('Comarcas e Turmas Recursais (Primeiro Grau)')
        ->and($doc->emissao())->toBe('10/09/2026')
        ->and($doc->documento())->toBe('63112970');
});

/**
 * 🔴 O 2º grau escreve o veredito com OUTRO verbo e OUTRA fórmula — e a ligadura tipográfica `ﬁ`
 * de "veriﬁcou-se" não é a letra `f` seguida de `i`. Um leitor escrito só sobre o 1º grau devolve
 * INDETERMINADO em toda 2ª instância limpa, que é exatamente o bug que o TJMS causou em 2026-09-11.
 */
it('lê a certidão de 2º GRAU real, que fala outra língua', function () {
    $doc = CertidaoEprocDocumento::de(pdfRealEproc('tjsp_civel_2grau_pj_negativa'));

    expect($doc->nadaConsta())->toBeTrue()
        ->and($doc->numeroCertidao())->toBe('2488753')
        ->and($doc->instancia())->toBe('Tribunal de Justiça (Segundo Grau)')
        ->and($doc->emissao())->toBe('08/09/2026')
        ->and($doc->documento())->toBe('63112970')
        ->and($doc->nome())->toBe('F. D. D. SERVICOS LTDA');
});

it('🔴 distingue as duas instâncias, que é o que separa os dois produtos', function () {
    expect(CertidaoEprocDocumento::de(pdfRealEproc('tjsp_civel_1grau_pj_negativa'))->ehSegundoGrau())->toBeFalse()
        ->and(CertidaoEprocDocumento::de(pdfRealEproc('tjsp_criminal_1grau_pj_negativa'))->ehSegundoGrau())->toBeFalse()
        ->and(CertidaoEprocDocumento::de(pdfRealEproc('tjsp_civel_2grau_pj_negativa'))->ehSegundoGrau())->toBeTrue();
});

it('🔴 o documento do eproc traz a RAIZ do CNPJ, nunca o número inteiro', function () {
    // O PDF imprime "Raiz do CNPJ: 63.112.970". Ler isso como CNPJ completo devolveria 8 dígitos
    // num campo de 14 e toda conferência de documento acusaria divergência contra o alvo.
    $doc = CertidaoEprocDocumento::de(pdfRealEproc('tjsp_civel_1grau_pj_negativa'));

    expect($doc->documento())->toBe('63112970')
        ->and($doc->documentoEhRaiz())->toBeTrue()
        ->and($doc->confereCom('63112970000107'))->toBeTrue()
        ->and($doc->confereCom('63112970000288'))->toBeTrue()   // mesma raiz, outra filial
        ->and($doc->confereCom('11222333000181'))->toBeFalse();
});

it('lê como positiva a certidão que diz CONSTAR, sem inventar o contrário', function () {
    $doc = CertidaoEprocDocumento::de(pdfModeloEproc(
        'CERTIDÃO CRIMINAL Nº: 999 Comarcas e Turmas Recursais (Primeiro Grau)'
        .'CERTIFICAMOS que, pesquisando os registros de distribuições de AÇÕES CRIMINAIS no sistema'
        .'eproc, verificamos CONSTAR em nome de: NOME: FULANO Raiz do CNPJ: 63.112.970',
    ));

    expect($doc->nadaConsta())->toBeFalse();
});

it('🔴 devolve null — nunca um veredito — quando não reconhece a fórmula', function () {
    $doc = CertidaoEprocDocumento::de(pdfModeloEproc(
        'CERTIDÃO CÍVEL Nº: 999 Comarcas e Turmas Recursais (Primeiro Grau) lista de feitos em anexo',
    ));

    expect($doc->nadaConsta())->toBeNull();
});

/**
 * ⚠️ O eproc NÃO declara validade: os 90 dias que ele imprime são o prazo de **conferência de
 * autenticidade**, contado da emissão, não a vigência do documento. Confundir os dois poria
 * `valida_ate` no acervo com base numa frase que fala de outra coisa — a mesma disciplina que
 * mantém `validadeDias()` nulo no TJSP do SAJ, que também não declara.
 */
it('não promete validade que o documento não declara', function () {
    expect(CertidaoEprocDocumento::de(pdfRealEproc('tjsp_civel_1grau_pj_negativa'))->validadeDias())->toBeNull()
        ->and(CertidaoEprocDocumento::de(pdfRealEproc('tjsp_civel_1grau_pj_negativa'))->conferenciaDias())->toBe(90);
});

it('lixo não quebra a leitura: devolve null em vez de estourar', function () {
    $doc = CertidaoEprocDocumento::de('nem PDF isso é');

    expect($doc->nadaConsta())->toBeNull()
        ->and($doc->numeroCertidao())->toBeNull()
        ->and($doc->documento())->toBeNull()
        ->and($doc->confereCom('63112970000107'))->toBeFalse();
});

/** O TJMS escreve "nos sistemas EPROC/SAJ" onde o TJSP escreve "no sistema eproc" (PDFs 13763, 13765 e 13767). */
it('lê a natureza na grafia do TJMS', function (string $natureza) {
    $doc = CertidaoEprocDocumento::de(pdfModeloEproc('Comarcas e Turmas Recursais (Primeiro Grau) CERTIFICAMOS que, pesquisando os registros de '
        .'distribuições de '.$natureza.' nos sistemas EPROC/SAJ, verificamos NADA CONSTAR em nome de: NOME: FULANO'));

    expect($doc->registros())->toBe($natureza)->and($doc->nadaConsta())->toBeTrue();
})->with(['FALENCIA, RECUPERACAO JUDICIAL E EXTRAJUDICIAL', 'INVENTARIOS E ARROLAMENTOS']); // sem acento: o PDF sintético não os carrega

/**
 * 🔴 Criminal do TJSP vista em 24/11/2026 (pedido 3233867, CPF do dono, negativa): soma o SEEU, que o
 * PDF de CNPJ de 09/2026 não somava ("AÇÕES CRIMINAIS – SISTEMA EPROC e EXECUÇÕES CRIMINAIS - SISTEMA SEEU") e a linha do
 * PDF quebra entre "nome" e "de:". O extrator junta trechos do mesmo stream sem espaço ("nomede:"),
 * e o leitor devolvia INDETERMINADO numa certidão limpa, com a natureza engolindo nome e CPF. O PDF
 * sintético separa trechos com espaço, então "nomede" vai escrito como o extrator o entrega do PDF
 * real; travessão e acento não viajam nele, daí o hífen e o "ACOES".
 */
it('🔴 lê o modelo criminal com SEEU, com a quebra de linha colando "nomede"', function () {
    $doc = CertidaoEprocDocumento::de(pdfModeloEproc(
        'CERTIDAO CRIMINAL E EXECUCOES CRIMINAIS N: 3233867|Comarcas e Turmas Recursais (Primeiro Grau)|'
        .'CERTIFICAMOS que, pesquisando os registros de distribuicoes de ACOES CRIMINAIS -|'
        .'SISTEMA EPROC e EXECUCOES CRIMINAIS - SISTEMA SEEU , verificamos NADA CONSTAR em nomede:|'
        .'NOME: FULANO DE TAL|CPF: 111.444.777-35|Finalidade: Diligencia|'
        .'Certidao emitida as 17:43 de 24/11/2026.|ESTA CERTIDAO NAO VALE PARA FINS ELEITORAIS. Ela abrange os feitos '
        .'criminais cadastrados no sistema eproc referentes a todas as Comarcas',
    ));

    expect($doc->nadaConsta())->toBeTrue()
        ->and($doc->registros())->toBe('ACOES CRIMINAIS (eproc) e EXECUCOES CRIMINAIS (SEEU)');
});

it('lê o modelo criminal com SEEU quando a positiva diz CONSTAR', function () {
    $doc = CertidaoEprocDocumento::de(pdfModeloEproc(
        'Comarcas e Turmas Recursais (Primeiro Grau)|CERTIFICAMOS que, pesquisando os registros de distribuicoes de '
        .'ACOES CRIMINAIS - SISTEMA EPROC e EXECUCOES CRIMINAIS - SISTEMA SEEU , verificamos CONSTAR em nomede:|NOME: FULANO',
    ));

    expect($doc->nadaConsta())->toBeFalse()
        ->and($doc->registros())->toBe('ACOES CRIMINAIS (eproc) e EXECUCOES CRIMINAIS (SEEU)');
});
