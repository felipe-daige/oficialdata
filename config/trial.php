<?php

return [
    // Trial apenas após formulário e aprovação manual; sem concessão de saldo.
    'saldo_reais' => 0.0,
    // Plano dos trials LEGADOS (anteriores a 30/09/2026), preservados até o vencimento.
    'plano_codigo' => 'enterprise',
    // Trial manual aprovado pelo admin = o Escritório por 3 dias (prazo de 3 dias desde 16/12/2026, era 7;
    // o Escritório desde 09/12/2026, de
    // 13/10 a 09/12/2026 era o Comercial). O plano é lido na hora de cada pergunta, não gravado na
    // conta: trocar este código troca também os trials já em curso.
    'plano_manual_codigo' => 'escritorio',
    'validade_dias' => 3,
    'aprovacao_manual' => true,
    'aviso_admin_whatsapp' => '5567999844366',
    // Consultas grátis por dia (dia de São Paulo) de quem não assina, com ou sem depósito (24/12/2026).
    // Assinante, acordo vigente, trial e admin não têm limite. `PricingCatalogService::gratuitoCapStatus`.
    'limite_gratuitas_dia' => 15,
];
