<?php

return [
    // Trial apenas após formulário e aprovação manual; sem concessão de saldo.
    'saldo_reais' => 0.0,
    // Plano dos trials LEGADOS (anteriores a 30/09/2026), preservados até o vencimento.
    'plano_codigo' => 'enterprise',
    // Trial manual aprovado pelo admin = o Comercial (R$ 899) por 7 dias (Felipe, 2026-10-13).
    'plano_manual_codigo' => 'corporativo',
    'validade_dias' => 7,
    'aprovacao_manual' => true,
    'aviso_admin_whatsapp' => '5567999844366',
    'limite_consultas_gratuito' => (int) env('TRIAL_LIMITE_GRATUITO', 5),
];
