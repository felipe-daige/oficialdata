<?php

use App\Services\Consultas\Cndt\CndtPdf;
use App\Services\Consultas\Dto\CndtClasse;

/**
 * O leitor do PDF da CNDT — onde o VEREDITO nasce.
 *
 * A fixture `cndt-positiva-com-efeito-negativa.pdf` não é inventada: é o stream de conteúdo REAL
 * que o TST devolveu em 2026-09-05 (certidão 74662334/2026, BANCO DO BRASIL), recortado na
 * identificação do alvo e reembalado num PDF mínimo. Preserva a compressão, o encoding de byte
 * único e a quebra de operadores da origem — que é justamente onde as duas armadilhas moram.
 */
$pdfReal = fn () => file_get_contents(base_path('tests/Fixtures/Consultas/cndt-positiva-com-efeito-negativa.pdf'));

/**
 * 🔴 O caso que motivou o conserto. A grafia registrada no contrato antigo era "COM EFEITOS DE
 * NEGATIVA" (plural); o documento traz "COM EFEITO DE NEGATIVA" (singular). Com o plural, este PDF
 * caía no ramo "CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS" e um alvo REGULAR era acusado de
 * "consta" — num parecer de due diligence, sobre uma fonte paga.
 */
it('classifica o PDF real do TST como positiva COM EFEITO de negativa, que é REGULAR', function () use ($pdfReal) {
    $leitor = new CndtPdf;
    $classe = $leitor->classe($leitor->texto($pdfReal()));

    expect($classe)->toBe(CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA)
        ->and($classe->regular())->toBeTrue();
});

it('extrai o texto do PDF real em UTF-8 válido', function () use ($pdfReal) {
    // O jsonb de `resultado_dados` passa por `json_encode`, que devolve `false` em string não-UTF-8.
    // O texto sai do PDF em WinAnsi: sem a conversão, o veredito chegaria à tela como bloco vazio.
    $texto = (new CndtPdf)->texto($pdfReal());

    expect(mb_check_encoding($texto, 'UTF-8'))->toBeTrue()
        ->and($texto)->toContain('CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS')
        ->and($texto)->toContain('74662334/2026');
});

it('aceita as duas grafias de "efeito de negativa"', function (string $frase) {
    // A singular é a medida na origem; a plural cobre uma volta atrás do TST sem exigir deploy.
    expect((new CndtPdf)->classe("CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS {$frase}"))
        ->toBe(CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA);
})->with(['COM EFEITO DE NEGATIVA', 'COM EFEITOS DE NEGATIVA']);

it('classifica negativa e positiva pura', function (string $texto, CndtClasse $esperada) {
    expect((new CndtPdf)->classe($texto))->toBe($esperada);
})->with([
    ['PODER JUDICIÁRIO CERTIDÃO NEGATIVA DE DÉBITOS TRABALHISTAS Nome: ACME', CndtClasse::NEGATIVA],
    ['PODER JUDICIÁRIO CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS Nome: ACME', CndtClasse::POSITIVA],
]);

it('devolve null quando o texto não permite concluir — nunca chuta negativa', function () {
    // Layout novo do TST, PDF ilegível, download truncado: tudo cai aqui, e o provider trata como
    // `fatal` (estorna). "Negativa por omissão" é o desfecho que não pode existir.
    expect((new CndtPdf)->classe('PODER JUDICIÁRIO JUSTIÇA DO TRABALHO documento sem veredito'))->toBeNull()
        ->and((new CndtPdf)->classe(''))->toBeNull()
        ->and((new CndtPdf)->texto(''))->toBe('');
});

/**
 * 🔴 Lote #1155 (20/11/2026): CNDT emitida, PDF do mesmo tamanho dos que liam bem, e o texto saiu
 * "1 1" — só o stream do número da página. O stream do conteúdo não inflou porque o `trim("\r\n")`
 * do binário comprimido comia o último byte do adler32 quando ele era 0x0A/0x0D (~1 em 128
 * emissões), e o `gzuncompress` recusa checksum truncado. O disjuntor abriu na 1ª (CLASSE_ILEGIVEL)
 * e a CNDT sumiu da venda para todo mundo por 10 minutos.
 */
it('lê o stream cujo zlib termina em quebra de linha — o byte faz parte do checksum', function (string $fimDeLinha, string $byteFinal) {
    $conteudo = null;
    for ($i = 0; $i < 20000 && $conteudo === null; $i++) {
        $candidato = gzcompress("BT /F1 12 Tf (CERTID\xC3O NEGATIVA DE D\xC9BITOS TRABALHISTAS) Tj ET % ".str_repeat('x', $i % 400).chr(65 + intdiv($i, 400) % 26));
        if (substr($candidato, -1) === $byteFinal) {
            $conteudo = $candidato;
        }
    }
    expect($conteudo)->not->toBeNull();

    $pagina = gzcompress('BT (1) Tj ET');
    $pdf = "%PDF-1.5\n1 0 obj<</Length ".strlen($conteudo)."/Filter/FlateDecode>>stream{$fimDeLinha}{$conteudo}{$fimDeLinha}endstream\nendobj\n"
        .'2 0 obj<</Length '.strlen($pagina)."/Filter/FlateDecode>>stream{$fimDeLinha}{$pagina}{$fimDeLinha}endstream\nendobj\n%%EOF";

    $leitor = new CndtPdf;
    $texto = $leitor->texto($pdf);

    expect($texto)->toContain('CERTIDÃO NEGATIVA DE DÉBITOS TRABALHISTAS')
        ->and($leitor->classe($texto))->toBe(CndtClasse::NEGATIVA);
})->with([
    'LF antes do endstream, dado termina em LF' => ["\n", "\n"],
    'CRLF antes do endstream, dado termina em CR' => ["\r\n", "\r"],
    'CRLF antes do endstream, dado termina em LF' => ["\r\n", "\n"],
]);
