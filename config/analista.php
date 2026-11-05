<?php

/*
| Analista de uso (docs/plataforma/analista-de-uso.md). Valores comerciais ficam aqui, nunca
| escritos no código de quem concede: o SaldoService recebe valor e validade por parâmetro.
*/
return [
    // Modelo do parecer. O preço por modelo e o câmbio vêm de `config/cartorio.php`
    // (`leitura_matricula.precos_usd` / `cambio_usd_brl`), o mesmo ledger da leitura de matrícula.
    'modelo' => env('ANALISTA_MODELO', 'gpt-6-luna'),

    // Crédito de campanha oferecido por padrão e sua validade.
    'credito_valor' => (float) env('ANALISTA_CREDITO_VALOR', 20.00),
    'credito_dias' => (int) env('ANALISTA_CREDITO_DIAS', 30),

    // ORÇAMENTO da campanha: soma histórica de `users.credito_campanha_concedido`, que nunca diminui.
    // Não mede crédito em aberto: gastar ou expirar o crédito não devolve orçamento.
    'teto_campanha' => (float) env('ANALISTA_TETO_CAMPANHA', 1400.00),

    // Aprovações por dia e pareceres novos por dia: a atenção do dono do produto é o recurso escasso.
    'aprovacoes_dia' => (int) env('ANALISTA_APROVACOES_DIA', 20),
    'recomendacoes_dia' => (int) env('ANALISTA_RECOMENDACOES_DIA', 3),

    // No máximo isto por resumo diário (o resto do teto do dia fica para o aviso imediato).
    'recomendacoes_resumo' => (int) env('ANALISTA_RECOMENDACOES_RESUMO', 2),

    // Retenção do rastro de uso. Ninguém lê além disto: o classificador olha 30 dias, a derivação
    // de desistência 7 e o agregado por fonte 30. Navegação de pessoa nomeada guardada além da
    // utilidade é passivo, não ativo — por isso a poda é curta e diária (`analista:podar-eventos`).
    'eventos_retencao_dias' => (int) env('ANALISTA_EVENTOS_RETENCAO_DIAS', 180),

    // 🔴 Interruptor do aviso AUTOMÁTICO (bloco no resumo das 08:00 e `analista:avisar` agendado).
    // Nasce desligado: o primeiro envio real é decisão do dono depois de ver o texto
    // (`resumo:operacao diario --analista` e `analista:avisar` imprimem sem enviar).
    'aviso_ativo' => (bool) env('ANALISTA_AVISO_ATIVO', false),

];
