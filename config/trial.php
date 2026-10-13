<?php

return [
    // Trial apenas após formulário e aprovação manual; sem concessão de saldo.
    'saldo_reais' => 0.0,
    'plano_codigo' => 'enterprise', // Código interno; perfil comercial Empresarial R$ 1.299.
    'validade_dias' => 7,
    'aprovacao_manual' => true,
    'aviso_admin_whatsapp' => '5567999844366',
    'limite_consultas_gratuito' => (int) env('TRIAL_LIMITE_GRATUITO', 5),
];
