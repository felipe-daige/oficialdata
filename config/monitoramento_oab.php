<?php

return [
    // Abre o monitoramento por OAB para toda a base. ABERTO em 2026-10-01 (decisão do Felipe): é a
    // manchete da vitrine da escada 2026-10 e tem de abrir antes do checkout. O teto por plano mora
    // em `oabs_monitoradas` (Gratuito 0, Essencial 1, Pro 3, Escritório 10, Comercial 30, trial 3).
    // Fechar de novo sem deploy: MONITORAMENTO_OAB_PUBLICO=false no .env.
    'publico' => (bool) env('MONITORAMENTO_OAB_PUBLICO', true),
];
