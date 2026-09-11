<?php

use App\Services\Consultas\Fontes\Advocacia\CetesbCndFonte;
use App\Support\CertidaoBadge;

/**
 * Certidão Negativa de Débitos Financeiros da CETESB — atendimento assistido, emolumento em UFESP.
 * Contrato medido em 2026-09-09 (R$ 0) na página do serviço no SIGAM (`idPagina=16623`) e na
 * tabela oficial da UFESP da SEFAZ-SP.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cetesb_cnd']);
    config()->set('advocacia.cetesb_cnd.taxa_ufesp', 4);
    config()->set('advocacia.cetesb_cnd.ufesp_valor', 38.42);
    config()->set('advocacia.cetesb_cnd.margem_piso_reais', 12.00);
});

it('sem emolumento configurado não vende — repasse com custo desconhecido é apostar nosso caixa', function () {
    expect((new CetesbCndFonte)->pronta())->toBeTrue();

    config()->set('advocacia.cetesb_cnd.taxa_ufesp', 0);
    $fonte = new CetesbCndFonte;

    expect($fonte->pronta())->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '60872504000123']))->toBeFalse()
        ->and($fonte->precoPara(['documento' => '60872504000123']))->toBeNull()
        ->and($fonte->motivoIndisponivel([]))->toContain('não vendemos repasse sem saber o custo');
});

it('o preço sai da UFESP do exercício, nunca de reais gravados', function () {
    // 4 UFESP × R$ 38,42 = R$ 153,68 de emolumento; a vitrine mostra com a margem mais cara (25%).
    expect((new CetesbCndFonte)->precoReferencia())->toBe(192.10);

    // 🔴 O ponto do teste: virou o ano, mudou a UFESP, o preço acompanha SOZINHO. Foi por não
    // fazer isso que a carta de serviço do estado ficou exibindo R$ 138,00 — 4 × a UFESP de 2023.
    config()->set('advocacia.cetesb_cnd.ufesp_valor', 41.00);
    expect((new CetesbCndFonte)->precoReferencia())->toBe(205.00);
});

it('R$ 138,00 da carta de serviço é a UFESP de 2023 — a prova de por que não gravamos reais', function () {
    config()->set('advocacia.cetesb_cnd.ufesp_valor', 34.26); // UFESP 2023
    config()->set('advocacia.cetesb_cnd.margem_piso_reais', 0);

    // Sem margem, o emolumento de 2023 reproduz o número velho da carta (R$ 137,04 ≈ R$ 138,00).
    $emolumento = 4 * 34.26;

    expect(round($emolumento, 2))->toBe(137.04);
});

it('o piso da margem protege trabalho humano quando o percentual vira centavos', function () {
    // Emolumento minúsculo: 5% dele são R$ 0,02, e alguém ainda precisa entrar no SIGAM e pagar.
    config()->set('advocacia.cetesb_cnd.taxa_ufesp', 0.01);
    config()->set('advocacia.cetesb_cnd.ufesp_valor', 38.42);

    // 0,01 × 38,42 = R$ 0,38 de emolumento; o piso de R$ 12 entra no lugar do percentual.
    expect((new CetesbCndFonte)->precoReferencia())->toBe(12.38);
});

it('aceita CPF e CNPJ: quem precisa ser pessoa física é o REQUERENTE, não o alvo', function () {
    $fonte = new CetesbCndFonte;

    expect($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($fonte->aplicavelPara(['documento' => '08403652178']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '60872504000123']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '']))->toBeFalse();
});

it('não gateia pela UF: a multa é de quem operou em SP, não de quem tem sede aqui', function () {
    // Empresa mineira com operação em São Paulo é justamente o caso que a due diligence procura.
    expect((new CetesbCndFonte)->aplicavelPara(['documento' => '60872504000123', 'uf' => 'MG']))
        ->toBeTrue();
});

it('a etapa 1 devolve pedido EM EMISSÃO, não certidão pronta', function () {
    $bloco = (new CetesbCndFonte)->normalizar(['data' => [[]]]);
    $dados = $bloco['cetesb_cnd'] ?? $bloco;

    // Sem `EM_EMISSAO` o lote se carimba "Sucesso" verde sobre certidão que ainda não existe.
    expect($dados['status'])->toBe(CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($dados['status_consulta'])->toBe('EM_EMISSAO')
        ->and($dados['certidao_codigo'])->toBeNull()
        ->and($dados['mensagem'])->toContain('Meus Arquivos');
});

it('a correlação de e-mail carrega órgão, documento e endereço único do pedido', function () {
    $correl = (new CetesbCndFonte)->correlacaoEmail(['documento' => '60.872.504/0001-23'], []);

    expect($correl['orgao'])->toBe('cetesb_sp')
        ->and($correl['documento'])->toBe('60872504000123')
        ->and($correl['email_envio'])->not->toBeEmpty();

    // Sem documento não há como casar o PDF que chega: melhor não gravar correlação nenhuma.
    expect((new CetesbCndFonte)->correlacaoEmail([], []))->toBe([]);
});

it('o prazo é o do PAGAMENTO, com folga — não os 10 minutos da emissão', function () {
    // Encurtar faz o pedido falhar e estornar enquanto o emolumento ainda compensa.
    expect((new CetesbCndFonte)->prazoEmailDias())->toBe(7);
});

it('é a CERTIDÃO da CETESB, distinta das duas fontes de DADO do mesmo órgão', function () {
    $fonte = new CetesbCndFonte;

    expect($fonte->chave())->toBe('cetesb_cnd')
        ->and($fonte->provider())->toBe('assistido')
        ->and($fonte->slug())->toBe('cetesb/sp/cnd-debitos-financeiros')
        ->and($fonte->chave())->not->toBe('cetesb_licenciamento')
        ->and($fonte->chave())->not->toBe('cetesb_areas_contaminadas');
});
