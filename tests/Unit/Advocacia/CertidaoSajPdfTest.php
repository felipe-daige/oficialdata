<?php

use App\Services\Consultas\SajCertidoes\CertidaoSajPdf;

/**
 * Leitura da certidão de distribuição que o SAJ do TJSP entrega em `realizarDownload.do`.
 *
 * Fixtures = PDFs REAIS baixados por HTTP puro em 2026-09-11, todos da NOSSA empresa (pedidos
 * 100278979, 99947788, 100242980 e 100243044). A de inventários só existe para PF e traz dados
 * pessoais, por isso entra como texto e não como arquivo.
 */
$pdf = fn (string $natureza) => file_get_contents(base_path("tests/Fixtures/SajCertidoes/tjsp_certidao_{$natureza}_pj.pdf"));

test('lê número, pedido, natureza, data-base, emissão, documento e veredito do PDF real', function () use ($pdf) {
    $certidao = CertidaoSajPdf::de($pdf('falencias'));

    expect($certidao->numeroCertidao())->toBe('4593223')
        ->and($certidao->numeroPedido())->toBe('100278979')
        ->and($certidao->registros())->toBe('PEDIDOS DE FALÊNCIA, CONCORDATAS, RECUPERAÇÕES JUDICIAIS E EXTRAJUDICIAIS')
        ->and($certidao->dataBase())->toBe('09/09/2026')
        ->and($certidao->emissao())->toBe('10/09/2026')
        ->and($certidao->documento())->toBe('63112970000107')
        ->and($certidao->nadaConsta())->toBeTrue();
});

test('cada natureza sai com o texto do próprio documento', function () use ($pdf) {
    expect(CertidaoSajPdf::de($pdf('civel'))->registros())->toStartWith('AÇÕES CÍVEIS, FAMÍLIA E SUCESSÕES')
        ->and(CertidaoSajPdf::de($pdf('criminal'))->registros())->toBe('AÇÕES CRIMINAIS')
        ->and(CertidaoSajPdf::de($pdf('execucao_penal'))->registros())->toBe('EXECUÇÕES CRIMINAIS');
});

test('a certidão criminal escreve "contra:" no lugar de "em nome de:" e o veredito continua lido', function () use ($pdf) {
    $certidao = CertidaoSajPdf::de($pdf('criminal'));

    expect($certidao->nadaConsta())->toBeTrue()
        ->and($certidao->numeroCertidao())->toBe('4557964')
        ->and($certidao->documento())->toBe('63112970000107');
});

test('PF: o documento é o CPF, mesmo com RG no meio do texto', function () {
    $certidao = new CertidaoSajPdf(
        '30/08/2026 0099947820 P O D E R J U D I C I Á R I O CERTIDÃO Nº: 4276314 FOLHA: 1/1 '
        .'CERTIFICA E DÁ FÉ que, pesquisando os registros de distribuições de INVENTÁRIOS, '
        .'ARROLAMENTOS E TESTAMENTOS , anteriores a 29/08/2026, verificou NADA CONSTAR como '
        .'réu/requerido/interessado em nome de: ***** FULANO DE TAL , RG: 1234567, CPF: 111.444.777-35, '
        .'conforme indicação constante do pedido de certidão. São Paulo, 30 de agosto de 2026. 0099947820 PEDIDO N°:'
    );

    expect($certidao->documento())->toBe('11144477735')
        ->and($certidao->registros())->toBe('INVENTÁRIOS, ARROLAMENTOS E TESTAMENTOS')
        ->and($certidao->numeroPedido())->toBe('99947820')
        ->and($certidao->emissao())->toBe('30/08/2026');
});

/**
 * 🔴 Nenhuma certidão POSITIVA do SAJ foi vista até 2026-09-11. Ler a ausência de "NADA CONSTAR"
 * como "consta" acusaria o alvo com base num layout que ninguém conferiu — o erro do
 * `certidao_tcu` em 2026-07-29. Sem a frase, o veredito fica sem afirmação.
 */
test('sem "NADA CONSTAR" o veredito não é afirmado: nunca vira false', function () {
    $certidao = new CertidaoSajPdf(
        'CERTIFICA E DÁ FÉ que, pesquisando os registros de distribuições de AÇÕES CRIMINAIS , '
        .'anteriores a 09/09/2026, verificou CONSTAR contra: ***** FULANO , CPF: 111.444.777-35'
    );

    expect($certidao->nadaConsta())->toBeNull()
        ->and($certidao->registros())->toBe('AÇÕES CRIMINAIS');
});

test('PDF ilegível devolve tudo nulo, sem exceção nem warning', function () {
    $certidao = CertidaoSajPdf::de("%PDF-1.3\nstream\nnão é zlib\nendstream\n");

    expect($certidao->numeroCertidao())->toBeNull()
        ->and($certidao->numeroPedido())->toBeNull()
        ->and($certidao->registros())->toBeNull()
        ->and($certidao->documento())->toBeNull()
        ->and($certidao->nadaConsta())->toBeNull();
});

/**
 * 🔴 O TJMS escreve a MESMA certidão com outras palavras (certidão 596652, pedido 10678723, emitida
 * em 2026-09-11): "verifiquei" no lugar de "verificou", "até a data de" no lugar de "anteriores a",
 * e a natureza é "feitos cíveis". Com o leitor do TJSP, um NADA CONSTAR virava INDETERMINADO — o
 * cliente pagaria por uma certidão negativa e receberia "não deu para afirmar".
 */
test('lê a certidão do TJMS, que usa outras palavras que a do TJSP', function () {
    $certidao = CertidaoSajPdf::de(file_get_contents(base_path('tests/Fixtures/SajCertidoes/tjms_certidao_civel_pj.pdf')));

    expect($certidao->numeroCertidao())->toBe('596652')
        ->and($certidao->numeroPedido())->toBe('10678723')
        ->and($certidao->registros())->toBe('feitos cíveis')
        ->and($certidao->dataBase())->toBe('09/09/2026')
        ->and($certidao->emissao())->toBe('11/09/2026')
        ->and($certidao->documento())->toBe('63112970000107')
        ->and($certidao->nadaConsta())->toBeTrue();
});

/** O TJMS imprime "com validade de 30 dias"; o TJSP não declara validade nenhuma. */
test('lê a validade que o documento declara, e só ela', function () {
    expect(CertidaoSajPdf::de(file_get_contents(base_path('tests/Fixtures/SajCertidoes/tjms_certidao_civel_pj.pdf')))->validadeDias())->toBe(30)
        ->and(CertidaoSajPdf::de(file_get_contents(base_path('tests/Fixtures/SajCertidoes/tjsp_certidao_falencias_pj.pdf')))->validadeDias())->toBeNull();
});
