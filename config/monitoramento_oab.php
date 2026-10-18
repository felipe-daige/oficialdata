<?php

return [
    // Abre o monitoramento por OAB para toda a base. ABERTO em 2026-10-01 (decisão do Felipe): é a
    // manchete da vitrine da escada 2026-10 e tem de abrir antes do checkout. O teto por plano mora
    // em `oabs_monitoradas` (Gratuito 1 só de alertas, Essencial 1, Profissional 3, Escritório 5, Comercial 10, trial 3; mais as OABs extras).
    // Fechar de novo sem deploy: MONITORAMENTO_OAB_PUBLICO=false no .env.
    'publico' => (bool) env('MONITORAMENTO_OAB_PUBLICO', true),
    'tjgo_incluir_arquivados' => (bool) env('TJGO_CARTEIRA_INCLUIR_ARQUIVADOS', true),
    'tjba_militancia' => (bool) env('TJBA_MILITANCIA_HABILITADA', false),
    // OAB extra acima do teto do plano PAGO (2026-10-08): add-on mensal cobrado do saldo pelo
    // `AddonService`, como o assento extra. Override comercial: `oab_extra_preco_centavos`.
    'extra' => [
        'preco_centavos' => (int) env('MONITORAMENTO_OAB_EXTRA_PRECO_CENTAVOS', 1900),
    ],
];
