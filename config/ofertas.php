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
        // Processos acompanhados inclusos (2026-10-31). Acima do Comercial (100), como as 480
        // ordinarias ja ficam acima das 320 dele: o mesmo criterio que fecha a escada.
        'processos' => 150,
        'partes' => 10,
        'essencial' => 1,
        'completo' => 1,
        'desconto_relatorios' => 80,
        'extraordinarias_margem_centavos' => 10,
    ],
    // 09/12/2026 (Felipe): o Comercial da cota diária (175 consultas e 8 atos de cartório por dia)
    // com 15% de desconto de parceria. Era R$ 699 com 480 por MÊS, pior que o próprio Comercial de
    // R$ 599 depois da cota diária. As condições saem do plano `corporativo` (`AcordoComercial::
    // condicoesDaOferta`), e a mensalidade fica escrita porque o Asaas confere o valor ao centavo.
    'parceiro_brasil_salomao' => [
        'rotulo' => 'Plano Parceiro · Brasil Salomão',
        'mensalidade' => 509,
        'plano' => 'corporativo',
        'desconto_parceria' => 15,
    ],
];
