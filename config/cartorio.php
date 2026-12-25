<?php

/*
|--------------------------------------------------------------------------
| Produtos sobre documento de cartório já arquivado
|--------------------------------------------------------------------------
|
| Leitura da matrícula por IA — docs/produtos/leitura-matricula.md. Trabalha só sobre o PDF que a
| conta já comprou (`registradores_matricula`/`registradores_certidao`); nunca chama cartório.
*/

return [
    'leitura_matricula' => [
        // Preço único (decisão de 2026-10-08). Sem desconto por plano nesta versão: o custo de IA
        // é nosso, não repasse, então o Corporativo assinado paga o mesmo.
        'preco' => (float) env('LEITURA_MATRICULA_PRECO', 14.90),

        // 'admin' = só administradores (gate de lançamento, §8); 'todos' = aberto.
        'liberado_para' => env('LEITURA_MATRICULA_LIBERADO_PARA', 'admin'),

        // Acima disso a matrícula é longa demais para uma leitura confiável: `ilegivel` sem chamar
        // o modelo (e estorno integral).
        'max_bytes' => (int) env('LEITURA_MATRICULA_MAX_BYTES', 15 * 1024 * 1024),
        'max_paginas' => (int) env('LEITURA_MATRICULA_MAX_PAGINAS', 40),

        // `gpt-*` usa a OpenAI, o resto o Gemini. Escolhido pelo gabarito de 2026-10-08 (3 matrículas
        // conferidas à mão, 20 itens): gpt-6-luna 20/20 a ~R$ 0,02 e ~50 s; gpt-5.5 19/20 a ~R$ 2;
        // gemini-3.5-flash 16/20. Trocar exige rodar o gabarito de novo (§7).
        'modelo' => env('LEITURA_MATRICULA_MODELO', 'gpt-6-luna'),
        'thinking' => env('LEITURA_MATRICULA_THINKING', 'low'),
        // Leituras independentes em paralelo, fundidas (só OpenAI). 2 = cada uma cobre o que a
        // outra esqueceu; o tempo é o da mais lenta e o custo dobra (~R$ 0,06). Ver gabarito.
        'leituras' => (int) env('LEITURA_MATRICULA_LEITURAS', 2),
        // Esforço de raciocínio dos modelos da OpenAI ('' = não enviar).
        'esforco' => env('LEITURA_MATRICULA_ESFORCO', 'medium'),

        // Preço do Gemini para gravar `custo_reais` (margem no admin). ⚠️ Tabela pública do
        // Flash; conferir contra a fatura do Google Cloud quando houver volume.
        'usd_por_milhao_entrada' => (float) env('LEITURA_MATRICULA_USD_ENTRADA', 0.50),
        'usd_por_milhao_saida' => (float) env('LEITURA_MATRICULA_USD_SAIDA', 3.00),
        // Por família, entrada/saída em USD por milhão (tabela pública, ≤200k tokens). ⚠️ Conferir
        // na fatura do Google Cloud. A primeira chave contida no nome do modelo vence.
        'precos_usd' => [
            // Tarifa Standard conferida em 11/10/2026: ai.google.dev/gemini-api/docs/pricing.
            // Gemini 3.6 não usa a tarifa genérica do antigo Flash; saída inclui thinking.
            'gemini-3.6-flash' => [0.75, 3.75],
            // OpenAI, preço padrão ≤272K tokens (developers.openai.com/api/docs/pricing, 2026-10-08).
            'gpt-6.1-sol' => [2.00, 10.00],
            'gpt-6-sol' => [2.00, 10.00],
            'gpt-6-luna' => [0.10, 0.50],
            'gpt-6-astra' => [10.00, 50.00],
            'gpt-5.5' => [5.00, 30.00],
            'gpt-5.4-mini' => [0.75, 4.50],
            'gpt-5.4' => [2.50, 15.00],
            'pro' => [2.00, 12.00],
            'flash-lite' => [0.10, 0.40],
            'flash' => [0.50, 3.00],
        ],
        'cambio_usd_brl' => (float) env('LEITURA_MATRICULA_CAMBIO', 5.40),

        // Meta do smoke (§7). Passou disso, rever o modelo antes de publicar.
        'meta_custo_reais' => 0.50,
        'meta_segundos' => 90,

        // Estimativa exibida na espera: base + por página. Medido em 2026-10-08 (gpt-6-luna, 3
        // matrículas): 45 s com 2 páginas, 58 s com 7. Remedir ao trocar de modelo.
        'tempo_estimado' => ['base_s' => 40, 'por_pagina_s' => 3],

        // Polling do card (sem SSE novo): a cada 5 s, até 3 min.
        'polling_ms' => 5000,
        'polling_max_s' => 180,
    ],

    // Serventia de um CNS pela API pública do Justiça Aberta da CNJ (sem login, R$ 0; medido em
    // 25/12/2026): nome, atribuições e cidade. Serve para endereçar a matrícula de uma parcela do
    // SIGEF, que só traz o CNS. Ver docs/provedores/cnj/README.md.
    'cnj_serventias' => [
        'base_url' => env('CNJ_SERVENTIAS_URL', 'https://justicaabertaapi.cnj.jus.br/v1/api/serventias'),
        'timeout_s' => 6,
        'cache_dias' => 30,
    ],
];
