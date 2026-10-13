<?php

return [
    /*
     * Consulta pelo alvo (etapa 1 em /app/consultas/alvos). Desligada = só admin vê (piloto).
     * Virada: true + `config:cache` em app/worker/scheduler. Volta: false.
     * docs/produtos/consulta-cnpj/fluxo-por-alvo.md
     */
    'publico' => (bool) env('CONSULTA_ALVO_PUBLICO', false),

    /*
     * Quando o "Consultar agora" do piloto pede confirmação. O total já aparece no rodapé antes de
     * liberar o botão, então modal em todo lote seria só um clique a mais — e o hábito de fechar sem
     * ler. Ele aparece quando o erro custa caro: emolumento de cartório (dinheiro de terceiro, sem
     * estorno), total a partir de `valor_minimo`, total que consome `fracao_saldo` do saldo, ou
     * lote com `execucoes_minimas` consultas (kit marcado para muitos alvos).
     */
    'confirmacao' => [
        'valor_minimo' => (float) env('CONSULTA_ALVO_CONFIRMAR_VALOR', 50),
        'fracao_saldo' => (float) env('CONSULTA_ALVO_CONFIRMAR_FRACAO_SALDO', 0.5),
        'execucoes_minimas' => (int) env('CONSULTA_ALVO_CONFIRMAR_EXECUCOES', 20),
    ],
];
