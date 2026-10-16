<?php

/*
| Resumo diário e semanal da operação no WhatsApp do admin (`resumo:operacao`, 2026-10-16).
| O número é o mesmo WhatsApp administrativo dos avisos de trial. Editar exige `config:cache` em
| app, workers e scheduler.
*/
return [
    'whatsapp' => env('RESUMO_WHATSAPP', '5567999844366'),

    // Pedido de cartório parado em `vm_protocolando` (clique ambíguo) há mais que isto entra no "Atenção".
    'pendurado_minutos' => (int) env('RESUMO_PENDURADO_MINUTOS', 30),
];
