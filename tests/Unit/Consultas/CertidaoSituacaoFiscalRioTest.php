<?php

use App\Services\Consultas\PrefeituraRio\CertidaoSituacaoFiscalRio;

/**
 * Certidão de Situação Fiscal e Enfitêutica do Rio, medida em 30/11/2026 com três emissões reais
 * (inscrições de editais de leilão da JFRJ). Fixtures em ISO-8859-1, como o portal serve, com o
 * nome e o endereço do contribuinte trocados.
 */
function rioFixture(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/'.$nome));
}

it('lê a certidão sem débito como Negativa, com número, CIB, inscrição e validade de 90 dias', function () {
    $certidao = CertidaoSituacaoFiscalRio::deHtml(rioFixture('rio_certidao_negativa.html'));

    expect($certidao->ehCertidao())->toBeTrue()
        ->and($certidao->numero())->toBe('00-9.237.754/2026-3')
        ->and($certidao->cib())->toBe('VQ9GCFQ-1')
        ->and($certidao->inscricao())->toBe('1721285-3')
        ->and($certidao->emissao())->toBe('30/11/2026')
        ->and($certidao->validade())->toBe('28/02/2027')
        ->and($certidao->dividaAtiva())->toBeFalse()
        ->and($certidao->cotasVencidas())->toBe(0)
        ->and($certidao->cotasEmAberto())->toBe(0)
        ->and($certidao->situacaoEnfiteutica())->toBe('IMÓVEL NÃO FOREIRO (não será necessário pagar laudêmio)')
        ->and($certidao->status())->toBe('Negativa')
        ->and($certidao->texto())->toContain('CERTIDÃO DE SITUAÇÃO FISCAL E ENFITÊUTICA DO IMÓVEL');
});

it('lê débito inscrito em dívida ativa (Quadro I) como Positiva, com o total a pagar', function () {
    $certidao = CertidaoSituacaoFiscalRio::deHtml(rioFixture('rio_certidao_divida_ativa.html'));

    expect($certidao->ehCertidao())->toBeTrue()
        ->and($certidao->inscricao())->toBe('0764018-8')
        ->and($certidao->dividaAtiva())->toBeTrue()
        ->and($certidao->totalDividaAtiva())->toBe('1.554,81')
        ->and($certidao->cotasVencidas())->toBe(0)
        ->and($certidao->status())->toBe('Positiva');
});

it('conta as cotas do carnê vencidas antes da emissão (Quadro II) e lê como Positiva', function () {
    $certidao = CertidaoSituacaoFiscalRio::deHtml(rioFixture('rio_certidao_cotas_vencidas.html'));

    expect($certidao->inscricao())->toBe('0680440-5')
        ->and($certidao->dividaAtiva())->toBeTrue()
        ->and($certidao->totalDividaAtiva())->toBe('17.535,67')
        ->and($certidao->cotasEmAberto())->toBe(10)
        ->and($certidao->cotasVencidas())->toBe(10)
        ->and($certidao->status())->toBe('Positiva');
});

it('dá Positiva só pelas cotas vencidas, mesmo sem dívida ativa', function () {
    $html = str_replace('QUADRO I - DÉBITOS INSCRITOS', 'QUADRO I - NÃO HÁ DÉBITOS INSCRITOS',
        mb_convert_encoding(rioFixture('rio_certidao_cotas_vencidas.html'), 'UTF-8', 'ISO-8859-1'));

    $certidao = CertidaoSituacaoFiscalRio::deHtml($html);

    expect($certidao->dividaAtiva())->toBeFalse()
        ->and($certidao->cotasVencidas())->toBe(10)
        ->and($certidao->status())->toBe('Positiva');
});

it('não dá veredito quando só há cotas a vencer (não medido)', function () {
    $html = mb_convert_encoding(rioFixture('rio_certidao_cotas_vencidas.html'), 'UTF-8', 'ISO-8859-1');
    $html = str_replace('QUADRO I - DÉBITOS INSCRITOS', 'QUADRO I - NÃO HÁ DÉBITOS INSCRITOS', $html);
    // Só os vencimentos das cotas; a data da certidão (30/11/2026) fica.
    $html = preg_replace('#\b(?!30/11)(\d{2}/\d{2})/2026#', '$1/2027', $html);

    $certidao = CertidaoSituacaoFiscalRio::deHtml($html);

    expect($certidao->cotasEmAberto())->toBe(10)
        ->and($certidao->cotasVencidas())->toBe(0)
        ->and($certidao->status())->toBeNull();
});

it('não dá veredito quando o Quadro III traz informação complementar (não medido)', function () {
    $html = mb_convert_encoding(rioFixture('rio_certidao_negativa.html'), 'UTF-8', 'ISO-8859-1');
    $html = preg_replace('#(QUADRO III - INFORMAÇÕES COMPLEMENTARES</td>\s*</tr>\s*<tr>\s*<td[^>]*>)#u', '$1 GUIA INIBIDA ', $html);

    $certidao = CertidaoSituacaoFiscalRio::deHtml($html);

    expect($certidao->informacoesComplementares())->toBe('GUIA INIBIDA')
        ->and($certidao->status())->toBeNull();
});

it('reconhece as telas de recusa do portal pela mensagem em vermelho', function (string $fixture, string $mensagem) {
    $pagina = CertidaoSituacaoFiscalRio::deHtml(rioFixture($fixture));

    expect($pagina->ehCertidao())->toBeFalse()
        ->and($pagina->mensagem())->toBe($mensagem)
        ->and($pagina->status())->toBeNull();
})->with([
    ['rio_sessao_expirada.html', 'Sessão expirada! Favor refazer a consulta!'],
    ['rio_codigo_nao_confere.html', 'Código digitado não confere! Favor refazer a consulta!'],
    ['rio_inscricao_invalida.html', 'Inscrição Imobiliária Inválida!'],
]);

it('monta o HTML de impressão com o CSS do portal, as imagens embutidas e sem os botões da tela', function () {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $certidao = CertidaoSituacaoFiscalRio::deHtml(rioFixture('rio_certidao_negativa.html'));

    $html = $certidao->htmlParaImpressao(rioFixture('rio_certidao.css'), ['assinatura.png' => $png, 'BrasaoP.png' => $png]);

    expect($certidao->imagens())->toBe(['BrasaoG.jpg', 'BrasaoP.png', 'assinatura.png'])
        ->and($html)->toContain('.titcert')
        ->and($html)->toContain('@page')
        ->and($html)->toContain('src="data:image/png;base64,'.base64_encode($png).'"')
        ->and($html)->not->toContain('css/certidao.css')
        ->and($html)->not->toContain('src="imagens/')
        ->and($html)->not->toContain('Carregando...')
        ->and($html)->not->toContain('<script')
        ->and($html)->not->toContain('<style>'."\r\n\r\n".'div.break')
        ->and($html)->toContain('charset=utf-8')
        ->and($html)->toContain('CERTIDÃO DE SITUAÇÃO FISCAL E ENFITÊUTICA DO IMÓVEL');
});
