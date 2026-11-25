<?php

return [
    // Validade default em DIAS (contada da emissão) quando a resposta da fonte NÃO traz
    // `data_validade`. Só órgãos com prazo legal conhecido; null/ausente = certidão fica sem
    // valida_ate e não entra nos alertas de vencimento. Parse da resposta SEMPRE vence a regra.
    // Spec: docs/verticais/advocacia/certidoes.md (fases 2 e 5).
    'validade_default_dias' => [
        'cnd_federal' => 180,  // Portaria RFB/PGFN — 180 dias
        'cndt' => 180,         // Lei 12.440/2011 — 180 dias
        'crf_fgts' => 30,      // CRF Caixa — 30 dias
        // 🔴 A certidão de inteiro teor NÃO precisa deste fallback no caminho normal: o próprio ONR
        // publica a validade do documento (`metadata.validade`) na conferência pública, e ela entra
        // com origem "resposta". Os 30 dias ficam só para o caso de a conferência não ter respondido
        // — medido no documento real de 2026-08-13: emitida 13/08, válida até 12/09.
        'registradores_certidao' => 30,
        // Art. 13 da Portaria IEF 114/2017 — 120 dias da emissão. É FALLBACK de verdade aqui: quem
        // entrega a certidão florestal é uma pessoa na tela do atendimento assistido, e o campo
        // "válida até" é opcional. Sem esta linha, o operador que não digitasse a data deixava o
        // documento sem validade nenhuma no registro — e sem validade não há alerta de vencimento,
        // que é metade do que o cliente compra quando compra certidão.
        'certidao_florestal_mg' => 120,
        // A SVMA não publica validade no serviço do SP156; fica no default do sistema até que um
        // documento real diga outra coisa. Inventar prazo aqui geraria alerta de vencimento falso.
    ],

    // Rótulo curto no alerta de vencimento, quando o nome de catálogo é descritivo demais para
    // caber num título ("Certidão de inteiro teor da matrícula vence em 5 dias" não é frase).
    'rotulo_alerta' => [
        'registradores_certidao' => 'de inteiro teor do imóvel',
        'registradores_cadeia_dominial' => 'de cadeia dominial do imóvel',
    ],

    // Certidões cujo ALVO não é o CPF/CNPJ do dossiê. Não têm re-emissão em 1 clique: a de inteiro
    // teor é pedida por matrícula + cartório + município + UF, que não estão no registro canônico —
    // e cada tentativa custa emolumento de cartório, que não é estornável.
    'alvo_proprio' => [
        'registradores_certidao',
        'registradores_cadeia_dominial',
    ],

    // Faixas de aviso ANTES do vencimento (dias restantes). A cada faixa cruzada nasce um alerta
    // novo na Central (e e-mail) e o da faixa anterior auto-resolve no recalcular diário.
    // Default do produto — cada usuário pode trocar pela sua escada em /app/perfil/configuracoes
    // (`users.alertas_certidao_antecedencia`).
    'alerta_faixas' => [15, 7, 1],

    // Faixas de lembrete DEPOIS do vencimento (dias corridos desde que venceu). Mesmo mecanismo:
    // a faixa entra no hash, então cruzar +1/+7/+15 gera alerta e e-mail novos.
    //
    // Existiam zero: a certidão vencia, saía UM aviso e o assunto morria até a linha cair fora da
    // janela. Quem não re-emitiu no dia nunca mais era cobrado — e certidão vencida só atrapalha
    // quando alguém pede (licitação, contrato, financiamento), sempre depois.
    // Por usuário: `users.alertas_certidao_pos_vencimento` (vazio = não lembrar depois).
    'alerta_faixas_pos' => [1, 7, 15],

    // Piso de "vencida": certidão vencida há MAIS que a maior faixa pós escolhida para de alertar
    // (o usuário já sabe; re-emite quando quiser). Sem piso, uma certidão de um alvo abandonado
    // geraria alerta 'venceu em [data antiga]' para sempre no recalcular diário.
    //
    // Também é o TETO das escadas PÓS oferecidas no perfil, e isso é imposto de verdade em
    // `DashboardController::escadasCertidao()`: escada que peça além daqui não aparece no select
    // nem passa na validação. Sem essa trava o detector capava em silêncio (`min(max(pos), teto)`)
    // e um rótulo "Até 60 dias depois" entregaria 30. O lado ANTES não tem teto de propósito —
    // é janela de aviso, não alcance de lembrete, e olhar mais longe não custa nada.
    'alerta_vencida_ate_dias' => 30,

    // ── Escadas oferecidas no perfil ────────────────────────────────────────────────────────
    // Fonte ÚNICA do select e da validação do PATCH. A chave é o que vai gravado na coluna
    // (as faixas, em CSV), não o nome do preset: trocar o select por chips um dia é mudança de
    // view, sem migration nem backfill de enum.
    'alerta_escadas_antes' => [
        '1' => 'Só no dia do vencimento',
        '7,1' => '7 e 1 dia antes',
        '15,7,1' => '15, 7 e 1 dia antes',
        '30,15,7,1' => '30, 15, 7 e 1 dia antes',
    ],

    'alerta_escadas_pos' => [
        '' => 'Não lembrar depois de vencida',
        '1,7' => 'Até 7 dias depois',
        '1,7,15' => 'Até 15 dias depois',
        '1,7,15,30' => 'Até 30 dias depois',
    ],

    // Renovação automática (modo `vencimento` da assinatura de monitoramento, 2026-10-14).
    // docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md
    'renovacao' => [
        // Ligada para clientes em 2026-10-15, depois do e2e em produção (renovação, duas etapas,
        // agendador, apontamento, sem emissão). Desligada = sem botão, sem aba, rotas 404.
        'habilitada' => (bool) env('CERTIDOES_RENOVACAO_HABILITADA', true),
        // Dias ÚTEIS antes do vencimento. Assíncrona = FonteDuasEtapas | FonteEntregaEmail
        // (até 5 dias úteis de emissão + 3 de folga).
        'antecedencia_dias_uteis' => ['instantanea' => 3, 'assincrona' => 8],
        // Positivo = antes; negativo = depois do vencimento, em dias úteis. A CAIXA devolve
        // a mesma CRF enquanto vigente: tentar antes cobra segunda via sem renovar.
        'antecedencia_por_fonte' => ['crf_fgts' => -1],
        // A antecedência nunca passa desta fração da validade (dias corridos): sem o teto, uma
        // certidão de 30 dias com 8 dias úteis de antecedência renovaria a cada ~19 dias.
        'teto_fracao_validade' => 0.25,
        // Certidão COM APONTAMENTO (classificador canônico) não espera o vencimento: consulta de
        // novo N dias corridos depois da emissão, até sair sem apontamento — aí volta sozinha
        // para a antecedência acima. Vale para qualquer fonte, com ou sem validade (2026-10-15).
        'acompanhamento_dias' => 30,
        'hora' => '10:00',
        'expediente' => [
            'timezone' => 'America/Sao_Paulo',
            'inicio' => '09:00',
            'fim' => '17:00',
            'dias' => [1, 2, 3, 4, 5],
            'feriados' => [],
        ],
        'max_tentativas' => 3,
    ],
];
