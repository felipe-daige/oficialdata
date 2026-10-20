<?php

// Recarga automática por saldo baixo (cartão salvo no Asaas). Até 2026-10-20 morava em
// `services.mercadopago.auto_topup`; quem lê passa o mesmo default, então um `config:cache` antigo
// sem esta chave não muda o comportamento.
return [
    // Intervalo mínimo entre duas tentativas de cobrança da mesma recarga.
    'cooldown_minutos' => (int) env('RECARGA_AUTOMATICA_COOLDOWN_MIN', 5),

    // Teto de recargas por dia por usuário (defesa contra laço): passou disso, pausa e avisa.
    'max_por_dia' => (int) env('RECARGA_AUTOMATICA_MAX_DIA', 3),

    // Maior recarga que um cliente (não admin) pode programar, em centavos.
    'teto_centavos' => (int) env('RECARGA_AUTOMATICA_TETO_CENTAVOS', 400000),
];
