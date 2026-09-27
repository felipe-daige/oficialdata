<?php

/**
 * Nó de jurisprudência (banco `juris` + API de busca).
 *
 * Spec: docs/produtos/jurisprudencia/README.md · Plano da F0: docs/produtos/jurisprudencia/plano-f0.md
 *
 * Na F0 o nó roda provisoriamente na VPS, na rede `postgres-internal` (`http://juris-api:8080`).
 * Mudar para a máquina dedicada = trocar JURIS_BASE_URL, nada mais.
 */
return [
    'base_url' => env('JURIS_BASE_URL'),
    'token' => env('JURIS_API_TOKEN'),
    'timeout' => (int) env('JURIS_TIMEOUT', 10),
];
