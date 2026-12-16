<?php

use App\Services\Consultas\Contracts\FonteSemMovimentacoes;
use App\Services\Consultas\Fontes\Advocacia\TjprProjudiPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjprProjudiSegundoGrauFonte;
use App\Services\Monitoramento\TribunalRouter;

/**
 * TJPR (Projudi) fora do MONITORAMENTO, dentro da DESCOBERTA — decisão de 2026-10-01.
 *
 * A consulta pública do Projudi devolve só a RELAÇÃO (número, classe, partes): a ficha com os atos
 * não é completada. Medido no acervo de produção: 32 processos TJPR, ZERO movimentações. Vender
 * monitoramento ali é cobrar por uma trilha que nunca chega. A busca por CPF/CNPJ continua valendo —
 * ela acha processo, que é o que promete.
 * Estudo: docs/produtos/monitoramento-processos/estudo-cobertura-e-fila.md §achado 3.
 */
beforeEach(function () {
    foreach (['primeiro-grau' => '1', 'segundo-grau' => '2'] as $caderno => $opcao) {
        config()->set("consultas.providers.projudi.portais.tjpr.{$caderno}", [
            'habilitado' => true, 'url' => 'https://consulta.tjpr.jus.br', 'opcao' => $opcao, 'custo_captcha' => 0.03,
        ]);
    }
    config()->set('rpa.proxy_residencial', [
        'ativo' => true, 'host' => 'geo.iproyal.com', 'porta' => 12321,
        'usuario' => 'usuario', 'senha' => 'segredo', 'tipo' => 'http',
        'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);
    config()->set('advocacia.fontes_publicas_liberadas', ['tjpr_projudi_primeiro_grau', 'tjpr_projudi_segundo_grau']);
    // Em manutenção desde 15/12/2026. O que se testa aqui é a regra da fonte sem movimentações, não a venda dela.
    config()->set('advocacia.fontes_em_manutencao', []);
});

test('as duas fontes do TJPR se declaram sem movimentações', function () {
    expect(new TjprProjudiPrimeiroGrauFonte)->toBeInstanceOf(FonteSemMovimentacoes::class)
        ->and(new TjprProjudiSegundoGrauFonte)->toBeInstanceOf(FonteSemMovimentacoes::class);
});

test('o monitoramento recusa processo do TJPR dizendo o porquê', function () {
    $router = app(TribunalRouter::class);

    expect($router->cobre('00051153120248160069', 1))->toBeFalse()
        ->and($router->motivoNaoCobre('00051153120248160069', 1))->toContain('movimenta');
});

test('o TJPR sai da cobertura do monitoramento e fica na busca por documento', function () {
    $router = app(TribunalRouter::class);

    $monitoramento = array_column($router->coberturaDetalhada(), 'sigla');
    $documento = array_column($router->coberturaPorDocumento(), 'sigla');

    expect($monitoramento)->not->toContain('TJPR')
        ->and($documento)->toContain('TJPR');
});
