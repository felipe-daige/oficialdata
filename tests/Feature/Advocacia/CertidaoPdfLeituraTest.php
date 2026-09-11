<?php

use App\Services\Consultas\Inbox\CertidaoPdf;

test('lê código de validação, titular e classe do PDF da certidão', function () {
    $pdf = CertidaoPdf::de(pdfComTexto(textoCertidaoCjf()));

    expect($pdf->codigoValidacao())->toBe('EIFG.KDLN.Q83K.6K91.ZSX9')
        ->and($pdf->titular())->toBe('SERGIO WILLIAM NASCIMENTO PINTO')
        ->and($pdf->classe())->toBe('civel');
});

test('classe criminal é reconhecida e o desconhecido devolve null (nunca palpite)', function () {
    expect(CertidaoPdf::de(pdfComTexto(textoCertidaoCjf(classe: 'CRIMINAIS')))->classe())->toBe('criminal')
        ->and(CertidaoPdf::de(pdfComTexto('certidao sem mencao de classe alguma'))->classe())->toBeNull();
});

test('titular do layout sem linha de veredito (CERTIFICAMOS NOME OU)', function () {
    $texto = 'consultando os sistemas processuais abaixo indicados, CERTIFICAMOS'
        .'PETROLEO BRASILEIRO S A PETROBRASOUa) A autenticidade desta certido '
        .'https://certidao-unificada.cjf.jus.br/#/validacao-certidao/YOBA.XVQA.U29H.LGOC.LMLZ';

    $pdf = CertidaoPdf::de(pdfComTexto($texto));

    expect($pdf->titular())->toBe('PETROLEO BRASILEIRO S A PETROBRAS')
        ->and($pdf->codigoValidacao())->toBe('YOBA.XVQA.U29H.LGOC.LMLZ');
});

test('lixo não quebra a leitura: devolve vazio em vez de estourar', function () {
    foreach (['', 'nao sou pdf', '%PDF-1.7 sem stream nenhum', "%PDF-1.7\nstream\nbytes que nao inflam\nendstream"] as $bytes) {
        $pdf = CertidaoPdf::de($bytes);
        expect($pdf->codigoValidacao())->toBe('')
            ->and($pdf->titular())->toBe('')
            ->and($pdf->classe())->toBeNull();
    }
});
