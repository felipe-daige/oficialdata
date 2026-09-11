<?php

use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\Fontes\Advocacia\CartorioPjCertidaoFonte;

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cartorio_pj_certidao']);
    config()->set('advocacia.cartorio_pj_certidao.taxa_reais', 45.00);
    config()->set('advocacia.cartorio_pj_certidao.margem_piso_reais', 12.00);
});

test('sem emolumento medido a fonte NÃO vende — nem com a chave liberada', function () {
    // 🔴 A regra que a CETESB estabeleceu: num produto de REPASSE, cobrar sem saber o custo é
    // apostar dinheiro nosso. O emolumento do RCPJ não é público (medido em 2026-09-09: as páginas
    // abertas da central não o publicam), então a fonte nasce com `taxa_reais = 0` e fica invisível
    // até alguém entrar lá e ler.
    config()->set('advocacia.cartorio_pj_certidao.taxa_reais', 0);

    $f = new CartorioPjCertidaoFonte;

    expect($f->pronta())->toBeFalse()
        ->and($f->precoPara(['documento' => '63112970000107']))->toBeNull()
        ->and($f->aplicavelPara(['documento' => '63112970000107']))->toBeFalse()
        ->and($f->motivoIndisponivel([]))->toContain('não vendemos repasse sem saber o custo');
});

test('com emolumento medido, o preço é repasse + margem do tier', function () {
    $f = new CartorioPjCertidaoFonte;

    expect($f->pronta())->toBeTrue();

    // 45,00 de emolumento + margem; o piso de R$ 12 garante que o trabalho HUMANO seja pago mesmo
    // quando o percentual do tier renderia menos.
    expect($f->precoPara(['documento' => '63112970000107']))->toBeGreaterThanOrEqual(57.00);
});

test('é PJ only: não existe certidão de RCPJ sobre CPF', function () {
    // Um CPF aqui não devolveria "nada consta" — devolveria um pedido impossível, PAGO.
    $f = new CartorioPjCertidaoFonte;

    expect($f->aceitaPessoa())->toBe(['PJ'])
        ->and($f->aplicavelPara(['documento' => '23004658844']))->toBeFalse()
        ->and($f->aplicavelPara(['documento' => '63112970000107']))->toBeTrue();
});

test('não gateia por UF — a certidão sai do cartório do REGISTRO, não da sede', function () {
    // A central atende o país inteiro, e a PJ pode estar registrada fora da UF que o cadastro diz.
    // Gatear por UF recusaria pedido legítimo.
    $f = new CartorioPjCertidaoFonte;

    expect($f->aplicavelPara(['documento' => '63112970000107', 'uf' => 'MS']))->toBeTrue()
        ->and($f->aplicavelPara(['documento' => '63112970000107', 'uf' => 'AM']))->toBeTrue();
});

test('o pedido nasce EM_EMISSAO, nunca "Sucesso" sobre certidão que não existe', function () {
    $f = new CartorioPjCertidaoFonte;
    $mapear = (new ReflectionClass($f))->getMethod('mapearSucesso');
    $mapear->setAccessible(true);

    $bloco = $mapear->invoke($f, []);

    // Sem `EM_EMISSAO` o card perde o painel de acompanhamento e o lote se carimba concluído sobre
    // um documento que ainda está na fila do cartório.
    expect($bloco['status_consulta'])->toBe('EM_EMISSAO')
        ->and($bloco['certidao_codigo'])->toBeNull()
        ->and($f)->toBeInstanceOf(FonteEntregaEmail::class);
});

test('a correlação de e-mail carrega documento e endereço único do pedido', function () {
    // É o endereço único que desambigua DOIS pedidos do mesmo alvo — sem ele o ingestor IMAP não
    // sabe a qual pedido o PDF pertence e o documento cai em quarentena.
    $c = (new CartorioPjCertidaoFonte)->correlacaoEmail(['documento' => '63.112.970/0001-07'], []);

    expect($c['orgao'])->toBe('onrtdpj')
        ->and($c['documento'])->toBe('63112970000107')
        ->and($c['email_envio'])->not->toBeEmpty();

    // Sem documento não há correlação possível — melhor vazio que um match errado.
    expect((new CartorioPjCertidaoFonte)->correlacaoEmail(['documento' => ''], []))->toBe([]);
});
