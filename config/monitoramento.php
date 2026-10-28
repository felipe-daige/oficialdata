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
];
