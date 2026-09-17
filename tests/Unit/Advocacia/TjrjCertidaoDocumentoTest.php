<?php

use App\Services\Consultas\Tjrj\CertidaoTjrjDocumento;

/**
 * As duas certidões REAIS emitidas em 2026-09-17 com o CNPJ da casa, uma por ramo do CJE:
 * `2026.6932155.102-1` (cível, Comarca da Capital) e `2026.6932157.971-1` (falência e concordata,
 * Comarca de Petrópolis). Ambas NEGATIVAS, gratuitas, com CIC conferível no site do tribunal.
 */
function pdfRealTjrj(string $nome): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/Tjrj/{$nome}.pdf"));
}

/**
 * Um PDF sintético no MODELO do CJE, com o texto em literais e sem `ToUnicode` — exercita o
 * caminho de fallback do extrator e permite escrever desfechos que a origem ainda não nos deu.
 * Sem acento de propósito: sem mapa, byte não-ASCII vira `?`, como no documento de verdade.
 */
function pdfModeloTjrj(string $janela, string $extra = ''): string
{
    $texto = 'Modelo Civel CERTIDAO 2026.6932155.102-1 '
        .'(14/09/2006 a 14/09/2026) dele(s) -.-.-.-.- '.$janela.' .-.-.-.-. '
        .'no nome de F. DEVECCHI DAIGE E CIA LTDA e CNPJ: 63.112.970/0001-07 , pesquisado por semelhanca '.$extra;
    $linhas = implode("\n", array_map(fn ($t) => '('.addcslashes($t, '()\\').') Tj', explode('|', $texto)));

    return "%PDF-1.4\n1 0 obj\nstream\nBT\n".$linhas."\nET\nendstream\nendobj\n%%EOF";
}

it('lê a certidão CÍVEL real da Capital, campo a campo', function () {
    $doc = CertidaoTjrjDocumento::de(pdfRealTjrj('civel_capital_negativa'));

    expect($doc->nadaConsta())->toBeTrue()
        ->and($doc->janela())->toBe('NADA CONSTA')
        ->and($doc->natureza())->toBe('Cível')
        ->and($doc->comarca())->toBe('Capital')
        ->and($doc->codigo())->toBe('CADQ66207-ADK')
        ->and($doc->numeroRequerimento())->toBe('2026.6932155.102-1')
        ->and($doc->emissao())->toBe('17/09/2026')
        ->and($doc->documento())->toBe('63112970000107')
        ->and($doc->periodo())->toBe('14/09/2006 a 14/09/2026');
});

it('lê a certidão de FALÊNCIA real do interior, com a comarca e o modelo dela', function () {
    $doc = CertidaoTjrjDocumento::de(pdfRealTjrj('falencia_interior_negativa'));

    expect($doc->nadaConsta())->toBeTrue()
        ->and($doc->natureza())->toBe('Falência e Concordata')
        ->and($doc->comarca())->toBe('Petrópolis')
        ->and($doc->codigo())->toBe('CADF81839-YQH')
        ->and($doc->numeroRequerimento())->toBe('2026.6932157.971-1');
});

it('lê a certidão FAZENDÁRIA real e o modelo que ela declara', function () {
    // `2026.6936770.818-1` (Petrópolis, 2026-09-17). O cabeçalho diz "Modelo Fazendário" — não
    // "Fazendária" —, e é o que separa esta certidão da cível quando o tribunal devolve a errada.
    $doc = CertidaoTjrjDocumento::de(pdfRealTjrj('fazendaria_interior_negativa'));

    expect($doc->nadaConsta())->toBeTrue()
        ->and($doc->natureza())->toBe('Fazendário')
        ->and($doc->comarca())->toBe('Petrópolis')
        ->and($doc->codigo())->toBe('CADF81935-HCX')
        // 🔴 O menu do portal promete dívida ativa FEDERAL; o documento lista Estado e Municípios.
        ->and($doc->texto())->toContain('dívida ativa do Estado do Rio de Janeiro')
        ->and($doc->texto())->toContain('dívida ativa dos Municípios');
});

it('lê a certidão CRIMINAL real e a ressalva da Justiça Militar', function () {
    // `2026.6936764.950-1` (Capital, 2026-09-17) — o pedido que passou por "Pré Análise" e foi
    // liberado horas depois. O cabeçalho diz "Modelo Criminal".
    $doc = CertidaoTjrjDocumento::de(pdfRealTjrj('criminal_capital_negativa'));

    expect($doc->nadaConsta())->toBeTrue()
        ->and($doc->natureza())->toBe('Criminal')
        ->and($doc->comarca())->toBe('Capital')
        ->and($doc->codigo())->toBe('CADQ68136-BVL')
        // ⚠️ A ressalva está IMPRESSA na certidão, e é por isso que ela virou chip: a Justiça
        // Militar só é certificada na Capital — no interior a certidão não responde por ela.
        ->and($doc->texto())->toContain('somente pelo Distribuidor da Capital')
        ->and($doc->texto())->toContain('Violência Doméstica');
});

it('🔴 decodifica o ZERO — `mb_chr(48) ?: "?"` apagava só ele', function () {
    // `"0"` é falsy em PHP. O sintoma era um documento legível com `63.112.97?/???1-?7` no CNPJ e
    // `17/?9/2?26` na emissão: dado corrompido em silêncio, que é pior que erro.
    $doc = CertidaoTjrjDocumento::de(pdfRealTjrj('civel_capital_negativa'));

    expect($doc->documento())->toBe('63112970000107')
        ->and($doc->emissao())->toBe('17/09/2026')
        ->and($doc->texto())->not->toContain('?9/2?26');
});

it('🔴 sem o ToUnicode o documento seria ilegível — o texto sai em glifos', function () {
    // As 3 fontes são Type0/Identity-H: cada caractere viaja como glifo de 2 bytes. Um leitor que
    // só extraia `Tj` devolve `&?H?U?W?L?G?m?R` no lugar de "Certidão", e TODA certidão do TJRJ
    // sairia INDETERMINADA — inclusive a negativa mais limpa. Este teste trava a decodificação.
    $texto = CertidaoTjrjDocumento::de(pdfRealTjrj('civel_capital_negativa'))->texto();

    expect($texto)->toContain('PODER JUDICIÁRIO')
        ->and($texto)->toContain('Corregedoria Geral da Justiça')
        ->and($texto)->not->toContain('?H?U?W?L?G');
});

it('lê o veredito da JANELA do modelo, não do documento inteiro', function () {
    // "CONSTA" aparece em outros lugares do documento (aqui, no rodapé sintético). Procurar a
    // palavra solta inverteria o veredito da certidão mais limpa que existe.
    $doc = CertidaoTjrjDocumento::de(pdfModeloTjrj('NADA CONSTA', 'conforme CONSTA do pedido arquivado'));

    expect($doc->janela())->toBe('NADA CONSTA')
        ->and($doc->nadaConsta())->toBeTrue();
});

it('lê como positiva a janela que diz que CONSTA algo', function () {
    // ⚠️ Nenhuma positiva do CJE foi aberta: o padrão é o simétrico do medido, e a fonte trata
    // qualquer outro conteúdo como INDETERMINADO com o PDF anexo.
    expect(CertidaoTjrjDocumento::de(pdfModeloTjrj('CONSTAM os seguintes feitos'))->nadaConsta())->toBeFalse()
        ->and(CertidaoTjrjDocumento::de(pdfModeloTjrj('CONSTA distribuicao'))->nadaConsta())->toBeFalse();
});

it('🔴 devolve null — e não veredito — quando a janela não decide', function () {
    // Ausência de evidência não é evidência de ausência, nas duas direções.
    expect(CertidaoTjrjDocumento::de(pdfModeloTjrj('0001234-56.2026.8.19.0001'))->nadaConsta())->toBeNull()
        ->and(CertidaoTjrjDocumento::de(pdfModeloTjrj(''))->nadaConsta())->toBeNull()
        ->and(CertidaoTjrjDocumento::de('%PDF-1.4 sem stream nenhum')->nadaConsta())->toBeNull()
        ->and(CertidaoTjrjDocumento::de('')->nadaConsta())->toBeNull();
});

it('🔴 lê o documento PESQUISADO, não o do requerente impresso antes dele', function () {
    // O PDF traz "SOLICITADO POR CNPJ CNPJ: …" num stream anterior. Pegar o primeiro documento do
    // texto entregaria o do requerente — que só por acaso é o mesmo, no arranjo que usamos.
    $pdf = str_replace(
        'Modelo Civel',
        'SOLICITADO POR CNPJ CNPJ: 11.222.333/0001-81 Modelo Civel',
        pdfModeloTjrj('NADA CONSTA'),
    );

    expect(CertidaoTjrjDocumento::de($pdf)->documento())->toBe('63112970000107');
});

it('não confunde a comarca do cabeçalho com a citada no rodapé', function () {
    // O rodapé da certidão da Capital também diz "COMARCA DA CAPITAL", no aviso sobre a Justiça
    // Militar: sem a trava, a comarca saía com três frases do rodapé grudadas.
    expect(CertidaoTjrjDocumento::de(pdfRealTjrj('civel_capital_negativa'))->comarca())->toBe('Capital')
        ->and(CertidaoTjrjDocumento::VALIDADE_DIAS)->toBe(90);
});
