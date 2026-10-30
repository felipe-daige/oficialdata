<?php

use App\Services\Consultas\Pdf\TextoPdf;

/**
 * `TextoPdf::melhorEsforco()` — o leitor nativo primeiro, o poppler só quando ele não deu conta.
 *
 * 🔴 Nasceu da primeira certidão da SEFAZ-BA (30/10/2026): PDF do Crystal Reports com fluxo de
 * objetos, em que `identityH()` lê ZERO caracteres. Sem o fallback, toda certidão daquela UF sairia
 * INDETERMINADA com o documento certinho anexado.
 *
 * ⚠️ O contêiner de teste NÃO tem `pdftotext` (a imagem de produção tem). Por isso o caso do PDF
 * ilegível afirma só o contrato que vale em qualquer ambiente: **não lança e não inventa texto**.
 */
it('devolve o texto do leitor nativo quando ele já é suficiente', function () {
    $pdf = (string) file_get_contents(base_path('tests/Fixtures/SefazBa/negativa.pdf'));

    $texto = TextoPdf::melhorEsforco($pdf, true);

    expect($texto)->toBe(TextoPdf::identityH($pdf, true))
        ->and($texto)->toContain('Certidão Negativa de Débitos Tributários')
        ->and($texto)->toContain('20265414051');
});

it('PDF que o leitor nativo não abre não lança nem inventa texto', function () {
    // Cabeçalho de PDF sem objeto de conteúdo nenhum: nada legível, em ambiente nenhum.
    $texto = TextoPdf::melhorEsforco("%PDF-1.7\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n", true);

    expect(trim($texto))->toBe('');
});

it('o fallback só entra quando o nativo fica abaixo do mínimo legível', function () {
    $pdf = (string) file_get_contents(base_path('tests/Fixtures/SefazGo/negativa.pdf'));

    // A certidão de GO é legível pelo nativo: o resultado tem de ser idêntico a ele, sem poppler.
    expect(TextoPdf::melhorEsforco($pdf, true))->toBe(TextoPdf::identityH($pdf, true))
        ->and(TextoPdf::identityH($pdf, true))->toContain('DIVIDA ATIVA');
});
