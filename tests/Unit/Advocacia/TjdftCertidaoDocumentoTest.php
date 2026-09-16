<?php

use App\Services\Consultas\Tjdft\CertidaoTjdftDocumento;

/**
 * Lê os PDFs REAIS que o NUCER emitiu em 2026-09-15.
 *
 * 🔴 As fixtures são documentos autênticos, não montagens: `civel_negativa.pdf` e
 * `falencia_positiva_efeitos_negativos.pdf` são os arquivos EXATOS que a origem entregou (inclusive
 * o stream de título NÃO comprimido, que é o detalhe que derruba extrator ingênuo).
 * `civel_positiva.pdf` é a PRIMEIRA PÁGINA da cível positiva do BRB — o original tem 313 páginas e
 * 699 KB; a página 1 carrega título, veredito e processos, que é o que este teste afirma.
 */
function pdfTjdft(string $nome): string
{
    return file_get_contents(__DIR__.'/../../Fixtures/Tjdft/'.$nome.'.pdf');
}

it('lê a certidão NEGATIVA real, campo a campo', function () {
    $doc = CertidaoTjdftDocumento::de(pdfTjdft('civel_negativa'));

    expect($doc->veredito())->toBe(CertidaoTjdftDocumento::NEGATIVA)
        ->and($doc->nadaConsta())->toBeTrue()
        ->and($doc->natureza())->toBe('A??ES C?VEIS')
        ->and($doc->codigo())->toBe('2026.CTD.DUAZ.BVT5.KGZW.NEZX.QQVJ')
        ->and($doc->emissao())->toBe('15/09/2026')
        ->and($doc->validadeDias())->toBe(30)
        ->and($doc->documento())->toBe('63112970000107')
        ->and($doc->duasInstancias())->toBeTrue()
        ->and($doc->quantidadeProcessos())->toBe(0);
});

it('lê a certidão POSITIVA real e conta os processos listados', function () {
    $doc = CertidaoTjdftDocumento::de(pdfTjdft('civel_positiva'));

    expect($doc->veredito())->toBe(CertidaoTjdftDocumento::POSITIVA)
        ->and($doc->nadaConsta())->toBeFalse()
        ->and($doc->natureza())->toBe('A??ES C?VEIS')
        ->and($doc->documento())->toBe('00000208000100')
        ->and($doc->quantidadeProcessos())->toBeGreaterThan(0);
});

it('🔴 separa POSITIVA COM EFEITOS NEGATIVOS da positiva pura', function () {
    // A armadilha do CNDT por outra origem: o título contém as DUAS palavras. Um
    // `str_contains('NEGATIVA')` inocentaria quem consta; um `str_contains('POSITIVA')` trataria
    // como impedimento uma certidão que não impede.
    $doc = CertidaoTjdftDocumento::de(pdfTjdft('falencia_positiva_efeitos_negativos'));

    expect($doc->veredito())->toBe(CertidaoTjdftDocumento::POSITIVA_EFEITOS_NEGATIVOS)
        ->and($doc->veredito())->not->toBe(CertidaoTjdftDocumento::POSITIVA)
        ->and($doc->nadaConsta())->toBeFalse()
        ->and($doc->natureza())->toContain('FAL')
        ->and($doc->quantidadeProcessos())->toBe(1);
});

it('lê as quatro naturezas que a origem emite, e elas se distinguem', function () {
    // As 4 do rádio externo do NUCER. A 5ª do enum (`ANTECEDENTES_PENAIS`) é interna: o POST
    // externo a recusa com `422 RecordInvalid` — medido em 2026-09-16.
    $naturezas = [
        'civel_negativa' => 'A??ES C?VEIS',
        'falencia_positiva_efeitos_negativos' => 'A??ES DE FAL?NCIAS E RECUPERA??ES JUDICIAIS',
        'criminal_negativa' => 'A??ES CRIMINAIS',
        'especial_negativa' => 'ESPECIAL - A??ES C?VEIS E CRIMINAIS',
    ];

    foreach ($naturezas as $fixture => $esperada) {
        expect(CertidaoTjdftDocumento::de(pdfTjdft($fixture))->natureza())->toBe($esperada);
    }

    // 🔴 As quatro são DIFERENTES entre si: é o que permite recusar documento de outra natureza.
    expect(array_unique(array_values($naturezas)))->toHaveCount(4);
});

it('a criminal e a especial reais são negativas e cobrem as duas instâncias', function () {
    foreach (['criminal_negativa', 'especial_negativa'] as $fixture) {
        $doc = CertidaoTjdftDocumento::de(pdfTjdft($fixture));

        expect($doc->veredito())->toBe(CertidaoTjdftDocumento::NEGATIVA)
            ->and($doc->nadaConsta())->toBeTrue()
            ->and($doc->duasInstancias())->toBeTrue()
            ->and($doc->validadeDias())->toBe(30)
            ->and($doc->documento())->toBe('63112970000107')
            ->and($doc->codigo())->toStartWith('2026.CTD.');
    }
});

it('o código de conferência vai SEM pontos — é como a origem o indexa', function () {
    // Medido: `?codigo=2026.CTD.DUAZ…` devolve `[]`; `?codigo=2026CTDDUAZ…` devolve o registro.
    $doc = CertidaoTjdftDocumento::de(pdfTjdft('civel_negativa'));

    expect($doc->codigoConferencia())->toBe('2026CTDDUAZBVT5KGZWNEZXQQVJ')
        ->and($doc->codigoConferencia())->not->toContain('.');
});

it('documento ilegível devolve null, nunca "nada consta"', function () {
    // Ausência de evidência não é evidência de ausência — a lição do `certidao_tcu` (2026-07-29).
    $doc = CertidaoTjdftDocumento::de('%PDF-1.3 sem stream nenhum');

    expect($doc->veredito())->toBeNull()
        ->and($doc->nadaConsta())->toBeNull()
        ->and($doc->natureza())->toBeNull();
});
