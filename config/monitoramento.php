<?php

return [
    /*
    | Freio de consumo do monitoramento (EntitlementService::consumptionCap).
    |
    | Aplicado só quando a assinatura NÃO tem `limite_consumo_automatico` gravado (null).
    | Um valor explícito vence sempre, inclusive 0, que segue significando "sem teto".
    | Teto derivado = max(piso, multiplicador x mensalidade do plano da assinatura).
    |
    | Calibragem (medida em produção em 2026-10-28): o maior consumo mensal de monitoramento
    | de um usuário foi R$ 70,40 e a maior cobrança isolada, R$ 4,40. Com 3x e piso de R$ 150
    | o teto fica folgado para o uso real e ainda barra descontrole. Reabrir sem deploy pelas envs.
    */
    'freio' => [
        'multiplicador_mensalidade' => (float) env('MONITORAMENTO_FREIO_MULTIPLICADOR', 3),
        'piso' => (float) env('MONITORAMENTO_FREIO_PISO', 150.00),
    ],

    /*
    | Gate de criação do monitoramento por frequência (CatalogoFontesAvulsas::motivoNaoMonitoravel).
    |
    | `excecoes`: chaves de fonte que o gate deve deixar entrar na frequência mesmo barradas por
    | `tem_vigilancia` ou `muda` (juízos de produto). Reabre sem deploy, como CONSULTAS_FONTES_PAUSADAS.
    | 🔴 NÃO alcança `repasse` (emolumento de cartório) nem `indisponivel`, e também não `sensivel`
    | (LGPD art. 11) nem `requer_dados` (ciclo falharia sempre): esses nunca reabrem por config.
    | Env: lista separada por vírgula, ex.: MONITORAMENTO_GATE_EXCECOES=ccc_ie,carf_processo
    */
    'gate' => [
        'excecoes' => array_values(array_filter(array_map('trim', explode(',', (string) env('MONITORAMENTO_GATE_EXCECOES', ''))))),
    ],

    /*
    | Janela do painel de Monitoramento do Estúdio (MudancasEstudio::carteira, 24/12/2026).
    |
    | O Que Mudou, o Histórico da gaveta e os indicadores leem só os ciclos destes últimos dias.
    | Antes da janela entra apenas o último ciclo de cada assinatura, como base da comparação e da
    | última leitura de cada fonte. O que é mais velho sai da tela, e o Histórico avisa o recorte.
    | Medido com 50 assinaturas e 2 anos de ciclos diários: sem janela, 405 consultas ao banco e
    | 19 s por abertura; com 90 dias, 86 consultas e 2 s. Sem env, de propósito.
    */
    'estudio' => [
        'janela_dias' => 90,
    ],
];
