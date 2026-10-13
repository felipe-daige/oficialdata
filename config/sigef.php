<?php

return [
    // Troca explícita, nunca fallback: uma tentativa própria não chama a revenda.
    'provider' => env('CONSULTAS_SIGEF_PARCELAS_PROVIDER', 'infosimples'),
    'habilitado' => (bool) env('RPA_SIGEF_HABILITADO', false),
    'base_url' => env('RPA_SIGEF_BASE_URL', 'http://rpa-sigef:3000'),
    'timeout' => (int) env('RPA_SIGEF_TIMEOUT', 180),
    // Referência operacional em USD, medida no ledger em 2026-10-07.
    // Não é preço de venda nem repasse homologado em reais; falhas também podem custar.
    'custo_captcha' => ['por_tarefa_usd' => 0.006, 'max_tarefas' => 4, 'medido_em' => '2026-10-07'],
    'detalhes' => [
        'provider' => env('CONSULTAS_SIGEF_DETALHES_PROVIDER', 'infosimples'),
        'habilitado' => (bool) env('RPA_SIGEF_DETALHES_HABILITADO', false),
    ],
];
