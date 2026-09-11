<?php

use App\Services\Consultas\Fontes\Advocacia\CertidaoAmbientalSvmaFonte;

/**
 * Certidão Ambiental da SVMA — a segunda fonte de atendimento assistido do catálogo, depois da
 * florestal do IEF. Números medidos no serviço 3587 do Portal SP156 em 2026-09-09.
 */
beforeEach(function () {
    config()->set('advocacia.svma.taxa_reais', 420.00);
    config()->set('advocacia.svma.margem_piso_reais', 0);
    config()->set('advocacia.svma.prazo_dias', 45);
});

it('não sai para a rede: quem atende é o operador', function () {
    expect((new CertidaoAmbientalSvmaFonte)->provider())->toBe('assistido');
});

it('recusa sem o imóvel, porque o balcão recusaria depois de cobrar', function () {
    $fonte = new CertidaoAmbientalSvmaFonte;
    $alvo = ['documento' => '63112970000107', 'tipo_pessoa' => 'PJ'];

    // 🔴 O SP156 exige IPTU ou matrícula no requerimento. Sem o SQL o pedido morre no balcão — e
    // aí o cliente já pagou a taxa da prefeitura.
    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->aplicavelPara($alvo + ['sql' => '012.345.6000-1']))->toBeTrue()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('Nada foi cobrado');
});

it('não vende quando a taxa não está configurada — repasse com custo desconhecido é aposta', function () {
    config()->set('advocacia.svma.taxa_reais', 0);
    $fonte = new CertidaoAmbientalSvmaFonte;

    expect($fonte->precoPara(['documento' => '63112970000107']))->toBeNull()
        ->and($fonte->pronta())->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'sql' => '01234560001']))->toBeFalse();
});

it('o preço é a taxa da prefeitura mais a margem do tier', function () {
    $fonte = new CertidaoAmbientalSvmaFonte;

    // Tier padrão (sem plano): 25% sobre os R$ 420,00 de repasse.
    expect($fonte->precoReferencia())->toBe(525.00)
        ->and($fonte->custoCreditos())->toBe(525.00);
});

it('o piso de margem cobre o trabalho humano quando o percentual é pequeno', function () {
    config()->set('advocacia.svma.margem_piso_reais', 150);
    // Percentual do tier daria menos que o piso; o piso vence. Quando o percentual supera, o piso
    // some — é rede, não pedágio.
    expect((new CertidaoAmbientalSvmaFonte)->precoReferencia())->toBe(570.00);
});

it('o pedido nasce EM_EMISSAO, senão o lote se carimba concluído sobre certidão que não existe', function () {
    $bloco = (new CertidaoAmbientalSvmaFonte)->normalizar(['data' => [[
        'protocolo_interno' => 'AS-123',
    ]]])['svma_certidao_ambiental'];

    expect($bloco['status'])->toBe(\App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($bloco['status_consulta'])->toBe('EM_EMISSAO')
        ->and($bloco['certidao_codigo'])->toBeNull();
});

it('o prazo é em dias CORRIDOS, com folga sobre os 30 ÚTEIS que a prefeitura promete', function () {
    // 🔴 30 úteis ≈ 42 corridos. Encurtar faz o pedido falhar e ESTORNAR antes de a prefeitura
    // estar atrasada — e o cliente perde a certidão que já estava em análise.
    expect((new CertidaoAmbientalSvmaFonte)->prazoEmailDias())->toBeGreaterThanOrEqual(42);
});
