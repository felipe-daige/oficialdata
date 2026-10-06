<?php

return [
    // Troca explícita, nunca fallback: uma tentativa própria não chama a revenda.
    'provider' => env('CONSULTAS_SIGEF_PARCELAS_PROVIDER', 'infosimples'),
    'habilitado' => (bool) env('RPA_SIGEF_HABILITADO', false),
    'base_url' => env('RPA_SIGEF_BASE_URL', 'http://rpa-sigef:3000'),
    'timeout' => (int) env('RPA_SIGEF_TIMEOUT', 180),
];
