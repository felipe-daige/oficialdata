<?php

/*
|--------------------------------------------------------------------------
| Caixa nos provedores externos
|--------------------------------------------------------------------------
|
| Saldo pré-pago NOSSO em cada fornecedor, o ledger de custo e o alerta.
| Não confundir com `config/consultas.php` (como consultamos) nem com o saldo
| do CLIENTE (`SaldoService`): aqui é o dinheiro que sai da OficialData.
|
| Painel: /app/admin/provedores
*/

return [

    /*
    | Abaixo deste valor, em R$, o provedor entra em alerta. Continua vendendo —
    | quem trava a venda é o breaker de saúde, não o caixa. A escolha é
    | deliberada: um saldo baixo ainda atende os próximos pedidos, e tirar a
    | fonte da vitrine cedo demais perde venda que daria para entregar.
    |
    | O limiar é por provedor porque o ticket é MUITO diferente: uma consulta
    | InfoSimples custa centavos, um emolumento do ONR passa de R$ 16 — R$ 30
    | ali é uma consulta, aqui é menos de dois pedidos.
    */
    'limiar_alerta_padrao' => (float) env('PROVEDOR_LIMIAR_ALERTA', 30),

    'limiar_alerta' => [
        'infosimples' => (float) env('PROVEDOR_LIMIAR_INFOSIMPLES', 30),
        'ridigital' => (float) env('PROVEDOR_LIMIAR_RIDIGITAL', 50),
    ],

    /*
    | Rótulo humano de cada provedor. Fonte única do nome que aparece na tela —
    | o identificador técnico (`ridigital`) é o que viaja no ledger e nunca muda.
    */
    'rotulos' => [
        'infosimples' => 'InfoSimples',
        'ridigital' => 'RI Digital (ONR)',
        'minhareceita' => 'Minha Receita (grátis)',
        'rpa_onr' => 'RI Digital — RPA',
    ],

    /*
    | Quantos dias sem conferir antes de a tela pedir uma conferência.
    |
    | Vale só para saldo DERIVADO: ele envelhece a cada chamada, e a estimativa
    | é sempre otimista (só desconta o que o ledger viu). O do ONR é lido no
    | portal e não envelhece.
    */
    'conferencia_valida_dias' => (int) env('PROVEDOR_CONFERENCIA_DIAS', 7),

];
