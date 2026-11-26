<?php

use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Support\Pdf\TextoPdf;

/**
 * `TextoPdf::de()` em PDF grande: o código do validador tem de sair mesmo quando a certidão traz
 * páginas escaneadas pesadas.
 *
 * 🔴 Nasceu do pedido #164 (26/11/2026, 1º RI de Valinhos/SP): certidão de 8,9 MB, 6 páginas
 * impressas pelo cartório com "Microsoft: Print To PDF". O `preg_match_all` lazy sobre o arquivo
 * inteiro estourou o `pcre.backtrack_limit` e devolveu `false`; nenhum stream foi inflado, o código
 * "não existia", e a certidão verdadeira ficou retida como provisória por 15 minutos, baixada a
 * cada 50 s, até a entrega manual.
 */
function pdfGrandeComValidador(string $codigo, bool $validadorAntes = false): string
{
    // ~2,6 MB de "imagem" que não infla e não contém `endstream`: é o que o lazy percorre byte a byte.
    $imagem = str_repeat("\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01", 200_000);
    $texto = gzcompress('BT (Valide este documento clicando no link a seguir: '
        ."https://assinador-web.onr.org.br/docs/{$codigo}) Tj ET");

    $objImagem = "1 0 obj\n<< /Filter /DCTDecode /Length ".strlen($imagem)." >>\nstream\n{$imagem}\nendstream\nendobj\n";
    $objTexto = "2 0 obj\n<< /Filter /FlateDecode /Length ".strlen($texto)." >>\nstream\n{$texto}\nendstream\nendobj\n";

    return "%PDF-1.4\n".($validadorAntes ? $objTexto.$objImagem : $objImagem.$objTexto).'%%EOF';
}

it('acha o código do validador depois de um stream de imagem grande', function () {
    $texto = TextoPdf::de(pdfGrandeComValidador('A3K6Q-YVB3L-QZNE9-MAPK7'));

    expect((new RegistradoresCertidaoFonte)->codigoValidador($texto))->toBe('A3K6Q-YVB3L-QZNE9-MAPK7');
});

it('acha o código do validador antes de um stream de imagem grande', function () {
    $texto = TextoPdf::de(pdfGrandeComValidador('A3K6Q-YVB3L-QZNE9-MAPK7', validadorAntes: true));

    expect((new RegistradoresCertidaoFonte)->codigoValidador($texto))->toBe('A3K6Q-YVB3L-QZNE9-MAPK7');
});

it('aceita a quebra de linha CRLF depois de stream', function () {
    $conteudo = gzcompress('https://assinador-web.onr.org.br/docs/GP4MD-3MDPV-HEDY6-L6XHN');
    $pdf = "%PDF-1.4\r\n1 0 obj\r\n<< /Filter /FlateDecode >>\r\nstream\r\n{$conteudo}\r\nendstream\r\nendobj\r\n%%EOF";

    expect((new RegistradoresCertidaoFonte)->codigoValidador(TextoPdf::de($pdf)))->toBe('GP4MD-3MDPV-HEDY6-L6XHN');
});

it('stream sem endstream não trava nem lança', function () {
    $pdf = "%PDF-1.4\n1 0 obj\n<< >>\nstream\n".str_repeat('x', 1000)."\n%%EOF";

    expect(TextoPdf::de($pdf))->toBe($pdf);
});
