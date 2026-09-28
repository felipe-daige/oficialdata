<?php

/*
 * Egresso — por qual saída cada consulta fala com a origem. Spec: docs/plataforma/egresso-e-proxies.md §5.
 *
 * A saída DECLARADA (a medida) NÃO mora aqui: continua nas flags de cada portal
 * (`via_proxy_residencial`, `via_proxy`, `RPA_CNDT_VIA_PROXY_RESIDENCIAL`…). Aqui mora só a
 * alavanca de OPERAÇÃO, em três níveis — o mais específico vence:
 *
 *   EGRESSO_SOBREPOR="cndt=direto;@trts=residencial;*=direto"
 *
 * Valores: direto · residencial · mobile · isp · oracle · bloqueado. Entrada inválida é ignorada
 * com log. Mudar: .env + config:cache em app/scheduler/worker-1..3 + queue:restart (PID novo).
 */
return [
    'sobrepor' => (string) env('EGRESSO_SOBREPOR', ''),
    'contador' => [
        'ativo' => (bool) env('EGRESSO_CONTADOR', true),
        'dias' => 40,
    ],
];
