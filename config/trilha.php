<?php

/**
 * Trilha de atividade das contas (`account_activity_logs`).
 *
 * Duas retenções porque são dois tipos de registro com valor de vida diferente: navegação e
 * download respondem "o que andou acontecendo" e envelhecem em semanas; convite, papel, remoção,
 * teto de gasto e consumo são prova de autorização e de para onde foi o dinheiro.
 *
 * Poda: `php artisan trilha:podar` (scheduler diário — ver routes/console.php).
 */
return [
    'retencao_navegacao_dias' => (int) env('TRILHA_RETENCAO_NAVEGACAO_DIAS', 120),
    'retencao_auditoria_dias' => (int) env('TRILHA_RETENCAO_AUDITORIA_DIAS', 730),
];
