<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Versões dos documentos legais
    |--------------------------------------------------------------------------
    |
    | Fonte única da versão vigente dos Termos de Uso e da Política de
    | Privacidade. Cada evento de consentimento (signup, opt-in) carimba a
    | versão vigente em `consent_logs.versao` — prova de qual texto o titular
    | aceitou. Subir uma versão aqui passa a carimbar a nova nos próximos
    | aceites. O re-aceite forçado quando a versão muda é fase 2.2.
    |
    | `*_vigente_desde` é a data que o texto passou a valer — aparece no
    | cabeçalho do leitor e no comprovante. Subir versão SEM subir a data
    | deixa o titular sem saber o que mudou; mexer nos dois é o rito.
    |
    */

    // 1.1 (2026-08-08): o texto passou a descrever o re-aceite dentro da plataforma e o
    // registro da trilha de consentimento. Texto mudou => versão sobe, e todo titular
    // re-aceita no próximo full-load. Para adiar o gate em produção sem mexer no código,
    // basta LEGAL_TERMS_VERSION=1.0 / LEGAL_PRIVACY_VERSION=1.0 no .env.
    'terms_version' => env('LEGAL_TERMS_VERSION', '1.2'),

    'privacy_version' => env('LEGAL_PRIVACY_VERSION', '1.1'),

    'terms_vigente_desde' => env('LEGAL_TERMS_VIGENTE_DESDE', '2026-10-16'),

    'privacy_vigente_desde' => env('LEGAL_PRIVACY_VIGENTE_DESDE', '2026-08-08'),

    /*
    |--------------------------------------------------------------------------
    | O que mudou na versão vigente
    |--------------------------------------------------------------------------
    |
    | Aparece no interstitial de re-aceite. Sem isto, "atualizamos os termos" é
    | um pedido de assinatura em branco: o titular não tem como saber o que está
    | aceitando sem reler todas as cláusulas. Ao subir a versão, TROCAR
    | estes itens — lista velha ao lado de texto novo é pior que lista nenhuma.
    | Lista vazia esconde o bloco.
    |
    */

    'terms_novidades' => [
        'Novos itens 5 a 10: planos e assinaturas, saldo pré-pago, recarga automática, cancelamento, reembolso e arrependimento (7 dias) e nota fiscal.',
        'Item 4 (Preços): mudança de preço só com aviso por e-mail 30 dias antes, a partir do ciclo seguinte; período pago e valor de recarga nunca mudam.',
        'Item 8 (Cancelamento): os benefícios do plano seguem até o fim do período já pago.',
        'Item 1 (Aceite) identifica a empresa responsável, e o novo item 15 trata de lei e foro.',
    ],

    'privacy_novidades' => [
        'Novo item 7 (Registro do consentimento): guardamos documento, versão, data, IP e navegador de cada aceite — e você baixa essa trilha quando quiser.',
        'Item 6 (Direitos do titular): os pedidos de acesso, correção e exclusão são feitos no Centro de Privacidade, dentro da sua conta.',
    ],
];
