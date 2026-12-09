<?php

use App\Support\Consultas\CustoFonte;

/**
 * Custo é o do caminho que RODA hoje. A certidão do STJ tem tabela da revenda (R$ 0,20), mas
 * desde 2026-09-28 sai pela `certidao_stj_direta`, por HTTP, a R$ 0.
 */
beforeEach(function () {
    config()->set('advocacia.custo_provedor.certidao_stj', 0.20);
    config()->set('advocacia.custo_provedor.certidao_stj_direta', null);
});

test('com a direta liberada, o custo é o da direta', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_stj_direta']);

    expect(CustoFonte::de('certidao_stj'))->toBe(0.0);
});

test('com a direta desligada, o custo continua o da revenda', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect(CustoFonte::de('certidao_stj'))->toBe(0.2);
});

test('a direta com captcha medido devolve o custo do captcha', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_stj_direta']);
    config()->set('advocacia.custo_provedor.certidao_stj_direta', 0.015);

    expect(CustoFonte::de('certidao_stj'))->toBe(0.015);
});

test('🔴 CND Federal com o robô comentado continua paga', function () {
    config()->set('advocacia.custo_provedor.cnd_federal', 0.30);
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect(CustoFonte::de('cnd_federal'))->toBe(0.3);
});

/**
 * Fonte de CICLO (pedido + conferências) com direta liberada: só a CONFERÊNCIA saiu para o
 * caminho próprio — o PEDIDO continua na revenda paga. `custo_provedor_ciclo.<chave>` já é o
 * custo do ciclo PARCIAL medido à mão (ex.: `certidao_tjsp` caiu de 0,52 para 0,28 em
 * 2026-09-18, exatamente quando a conferência saiu da revenda). O atalho do passo 0.5 não pode
 * pisar nesse número: ele foi desenhado para fonte de UMA etapa (`custo_provedor` simples), onde
 * "direta liberada" já significa "não sobra chamada paga nenhuma".
 */
test('fonte de ciclo com a direta liberada mantém o custo do ciclo (pedido ainda é pago)', function () {
    config()->set('advocacia.custo_provedor_ciclo.certidao_tjsp', 0.28);
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_direta']);

    expect(CustoFonte::de('certidao_tjsp'))->toBe(0.28);
});

test('tabela() de uma fonte de ciclo com a direta liberada continua apontando para o ciclo', function () {
    config()->set('advocacia.custo_provedor_ciclo.certidao_tjsp', 0.28);
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_direta']);

    expect(CustoFonte::tabela('certidao_tjsp'))->toBe('custo_provedor_ciclo');
});

/**
 * Exceção (2026-10-06): no SAJ (TJSP/TJMS) o PEDIDO também saiu da revenda — `protocolo_direto`
 * ligado desde 2026-09-11. Aí não sobra chamada paga: o custo é o da direta (reCAPTCHA v3 no
 * CapSolver, ~R$ 0,01). O eproc do TJSP NÃO entra: o pedido dele depende da sessão gov.br viva
 * e cai na revenda quando ela morre, então o ciclo pago continua sendo o custo honesto.
 */
test('fonte de ciclo do SAJ com o pedido direto ligado custa o da direta', function () {
    config()->set('advocacia.custo_provedor_ciclo.certidao_tjsp_civel', 0.44);
    config()->set('advocacia.custo_provedor.certidao_tjsp_civel_direta', 0.01);
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_civel_direta']);
    config()->set('advocacia.email_solicitante', 'teste@exemplo.com');
    config()->set('consultas.providers.saj_certidoes.protocolo_direto', true);

    expect(CustoFonte::de('certidao_tjsp_civel'))->toBe(0.01);

    config()->set('consultas.providers.saj_certidoes.protocolo_direto', false);

    expect(CustoFonte::de('certidao_tjsp_civel'))->toBe(0.44);
});

/**
 * TJMS cível (09/12/2026): desde 23/11/2026 o pedido sai pelo eproc do TJMS e não há revenda por
 * baixo (o modelo da InfoSimples sumiu do SAJ). Sem declarar o protocolo direto, a linha antiga de
 * `custo_provedor_ciclo` (R$ 0,44) seguia valendo: a certidão saía da cota diária e o assinante
 * pagava R$ 4,90, enquanto as irmãs do TJMS ficavam "na cota".
 */
test('TJMS cível pelo eproc com o pedido direto ligado custa o da direta e entra na cota', function () {
    config()->set('advocacia.custo_provedor_ciclo.certidao_tjms', 0.44);
    config()->set('advocacia.custo_provedor.certidao_tjms_direta', null);
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjms_direta']);
    config()->set('consultas.providers.eproc_certidoes.protocolo_direto', true);

    expect(CustoFonte::de('certidao_tjms'))->toBe(0.0)
        ->and(\App\Support\Planos\EscadaPlanos::ordinaria('certidao_tjms'))->toBeTrue();

    config()->set('consultas.providers.eproc_certidoes.protocolo_direto', false);

    expect(CustoFonte::de('certidao_tjms'))->toBe(0.44);
});
