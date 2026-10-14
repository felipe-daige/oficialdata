<?php

return [
    // Oferta B2B negociada por acordo personalizado, sem checkout automático.
    'empresarial' => [
        'rotulo' => 'Empresarial',
        'mensalidade' => 1299,
        'consultas' => 480, // 2026-10-14: era 300; acima do Comercial (320) para fechar a escada.
        'certidoes' => 0,
        'protesto_divida' => 0,
        'oabs' => 15,
        'processos' => 0,
        'partes' => 10,
        'essencial' => 1,
        'completo' => 1,
        'desconto_relatorios' => 80,
        'extraordinarias_margem_centavos' => 10,
    ],
    'parceiro_brasil_salomao' => [
        'rotulo' => 'Plano Parceiro · Brasil Salomão',
        'mensalidade' => 699,
        'consultas' => 480, // 2026-10-14: era 300; acima do Comercial (320) para fechar a escada.
        'certidoes' => 0,
        'protesto_divida' => 0,
        'oabs' => 15, // 2026-10-08: igual ao Empresarial (era 10).
        'processos' => 0,
        'partes' => 10,
        'essencial' => 1,
        'completo' => 1,
        'desconto_relatorios' => 80,
        'extraordinarias_margem_centavos' => 10,
    ],
];
