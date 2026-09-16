<?php

return [
    // Qual trilho paga a origem. `assistido` = pessoa paga no app; `btg` = API do BTG Empresas.
    // 🔴 O Mercado Pago NÃO é opção: a API pública dele é de recebimento (conferido 2026-09-16).
    'trilho' => env('PAGAMENTO_TRILHO', 'assistido'),

    // Teto que FREIA, não que avisa — molde do teto do Google Maps em /app/admin/mapas.
    'teto_dia_reais' => (float) env('PAGAMENTO_TETO_DIA_REAIS', 200.0),
];
