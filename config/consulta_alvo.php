<?php

return [
    /*
     * Consulta pelo alvo (etapa 1 em /app/consultas/alvos). Desligada = só admin vê (piloto).
     * Virada: true + `config:cache` em app/worker/scheduler. Volta: false.
     * docs/produtos/consulta-cnpj/fluxo-por-alvo.md
     */
    'publico' => (bool) env('CONSULTA_ALVO_PUBLICO', false),
];
