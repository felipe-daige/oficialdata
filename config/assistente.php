<?php

return [
    // Usa a infraestrutura e credencial existentes. Gate: `AcessoAssistente::permitidoPara`.
    // Aberto a toda pessoa autenticada desde 21/11/2026; `false` volta ao piloto (admin + contas liberadas
    // na ficha, `accounts.assistente_liberado_em`) — config:cache em app/workers/scheduler + restart dos workers.
    'aberto_para_todos' => (bool) env('ASSISTENTE_ABERTO_PARA_TODOS', true),
    'modelo' => env('ASSISTENTE_MODELO', env('ANALISTA_MODELO', 'gpt-6-luna')),
    // Orçamento de um turno: o que passar disso encerra o turno com os resultados já lidos.
    'rodadas_max' => 3,
    // Teto REAL do turno: vira o timeout de cada chamada ao provedor (o que resta do orcamento).
    // O timeout do job e segundos_max + 60 e e o backstop externo. 240 e o mesmo teto que
    // `services.openai.timeout` sempre usou — abaixo disso, chamada de modelo de raciocinio
    // legitima morre em ConnectionException e o usuario leva 503.
    'segundos_max' => 240,
    // 6 porque o turno típico de orientação já gasta 4 leituras gratuitas (panorama do catálogo,
    // detalhe de um grupo, busca de alvo e o botão da tela) e não sobrava margem para errar uma.
    'ferramentas_max' => 6,
    // Quantos cartões de DETALHE de grupo do catálogo um turno pode pintar. 1 porque o cartão de um
    // grupo é a peça mais longa da tela e quatro deles numa resposta viram rolagem morta (09/11/2026).
    // O panorama segue listando todos os grupos; os demais a pessoa abre clicando, sem turno de IA.
    'catalogo_grupos_por_turno' => (int) env('ASSISTENTE_CATALOGO_GRUPOS_TURNO', 1),
    // Quanto o canal de streaming de um turno (texto parcial, etapas) fica no cache para o navegador ler.
    'turno_ttl' => 900,
    // SSE do turno: intervalo de leitura do canal e teto de uma conexão (o navegador reconecta pelo offset).
    'stream_intervalo_ms' => 400,
    'stream_segundos' => 300,
    // Retenção do corpus de pedidos (texto digitado por pessoas, mesmo mascarado). Imposta por analista:podar-eventos.
    'pedidos_retencao_dias' => (int) env('ASSISTENTE_PEDIDOS_RETENCAO_DIAS', 180),
    // Fila do worker-assistente (a sonda api:sonda-fila a vigia).
    'fila' => 'assistente',
    // Freios de uso e gasto (PoliticaUso). `ativo` e o kill switch: false = nenhum turno comeca, nada e
    // enfileirado, a pessoa le o motivo. Vale por config, sem deploy (config:cache + reciclar workers).
    'ativo' => (bool) env('ASSISTENTE_ATIVO', true),
    // Execucao paga (faixa 3) e do Plano 2: nasce desligada, e autorizarGasto recusa a faixa enquanto estiver.
    'faixa3_ativa' => (bool) env('ASSISTENTE_FAIXA3_ATIVA', false),
    'mensagens_dia' => (int) env('ASSISTENTE_MENSAGENS_DIA', 40),
    'tokens_dia' => (int) env('ASSISTENTE_TOKENS_DIA', 200000),
    // Limite POR PLANO para a abertura geral (decisão de 18/11/2026: não vender cota de mensagem;
    // Gratuito com teto pequeno de porta de entrada, pagos "ilimitado com uso justo"). LIGADO na abertura
    // geral de 21/11/2026; com `false` valem `mensagens_dia`/`tokens_dia` acima, iguais para todos.
    // Custo medido no piloto (gpt-6-luna, 10 turnos): média R$ 0,008, máx R$ 0,011, ~12,5 mil tokens por
    // turno — Gratuito ≈ R$ 0,08/dia por pessoa no pior caso, pago ≈ R$ 0,80. A chave é o `codigo` do plano
    // (EntitlementService::planFor, da CONTA); `*` = qualquer outro. O contador é por pessoa (ator).
    'limites_por_plano_ativo' => (bool) env('ASSISTENTE_LIMITES_POR_PLANO', true),
    'limites_por_plano' => [
        'free' => ['mensagens' => 10, 'tokens' => 200000],
        '*' => ['mensagens' => 100, 'tokens' => 1500000],
    ],
    // Turnos abertos ao mesmo tempo: por conta e no total.
    'em_voo_conta' => (int) env('ASSISTENTE_EM_VOO_CONTA', 3),
    'em_voo_total' => (int) env('ASSISTENTE_EM_VOO_TOTAL', 10),
    'balde_por_minuto' => (int) env('ASSISTENTE_BALDE_POR_MINUTO', 12),
    // Teto de gasto por conta e dia comercial (America/Sao_Paulo), em R$, por faixa.
    'gasto_dia_faixa2' => (float) env('ASSISTENTE_GASTO_DIA_FAIXA2', 20.0),
    'gasto_dia_faixa3' => (float) env('ASSISTENTE_GASTO_DIA_FAIXA3', 100.0),
    // Quantos alvos (CNPJ/CPF/processos) uma unica operacao pode tocar.
    'alvos_por_operacao' => (int) env('ASSISTENTE_ALVOS_POR_OPERACAO', 10),
    // Vigia (assistente:vigiar-gasto): janela, em horas, em que um registro de gasto ainda conta como recente.
    // Aviso do vigia ao operador: no máximo um por janela (min), para condição sustentada não virar spam.
    'vigia_janela_aviso_minutos' => (int) env('ASSISTENTE_VIGIA_JANELA_AVISO', 60),
    'vigia_horas' => (int) env('ASSISTENTE_VIGIA_HORAS', 6),
];
