<?php

return [
    // Abre o monitoramento por OAB para toda a base (hoje só admin). `MonitoramentoOab::janelaPublica()`
    // já lia esta chave, mas o arquivo não existia — era sempre false (achado de 2026-09-30).
    'publico' => (bool) env('MONITORAMENTO_OAB_PUBLICO', false),
];
