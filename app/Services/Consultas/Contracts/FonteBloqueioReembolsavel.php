<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que reconhece, no erro da ORIGEM, um bloqueio que não gastou nada e não entregou nada —
 * e por isso precisa ser ESTORNADO em vez de cobrado.
 *
 * O provedor fatura a chamada (`billable: true`, código `620`) porque tecnicamente falou com a
 * origem; a origem, porém, recusou de saída. Não há documento, não há protocolo para acompanhar e
 * não há emolumento debitado. Sem este contrato, o motor classifica como `erro_participante` —
 * que **não** é falha estornável (`ResultadoFonte::ehFalhaEstornavel` só cobre `fatal`/`retry`) —
 * e o cliente paga o preço cheio por nada.
 *
 * Dois casos já medidos, mesma forma:
 *
 * - **TJRJ**: "não é possível solicitar novas certidões" nos 30 dias seguintes à anterior.
 * - **RI Digital/ONR** (2026-08-11, lotes #298 e #299): "A matrícula já foi solicitada para o
 *   cartório selecionado." Aqui o dano é maior, porque o preço da fonte é quase todo emolumento
 *   repassado (R$ 23,08 dos R$ 44,00) — reter esse valor é ficar com dinheiro de um emolumento que
 *   o cartório nunca cobrou, e a própria resposta diz isso em letras: *"Não ocorreu nenhum desconto
 *   de créditos da sua conta do Registradores/ONR nesta operação."*
 *
 * 🔴 Casar por MENSAGEM, nunca pelo código. O `620` é o mesmo código de "portal sem saldo" e de
 * "cartório fora do ar", que têm tratamento oposto (represar e retentar, respectivamente).
 */
interface FonteBloqueioReembolsavel
{
    /**
     * Bloco a persistir no lugar do blob de erro quando a resposta é um bloqueio reembolsável,
     * ou `null` quando o erro é outro e a política padrão vale.
     *
     * A `mensagem` do bloco é o que o cliente lê no card: precisa dizer o que aconteceu, que o
     * valor voltou, e qual é o próximo passo — senão ele repete o pedido, que é exatamente o que
     * a origem está recusando.
     *
     * @param  array  $raw  resposta crua do provedor (`errors`, `code`, `data`)
     */
    public function blocoDedupReembolsavel(array $raw): ?array;
}
