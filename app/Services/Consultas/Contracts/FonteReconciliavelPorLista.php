<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cuja falha AMBÍGUA pode ser resolvida perguntando à origem o que ela registrou.
 *
 * Nasce do outro lado do `FonteNaoIdempotente`. Aquele contrato responde "não retente sozinho,
 * porque repetir paga outro emolumento"; este responde a pergunta que sobrava: **e se o pedido
 * tiver sido protocolado?**
 *
 * O `605` de `registradores/matric/pedido` diz que a RESPOSTA não chegou, não que o cartório
 * deixou de processar. Sob esse código cabem dois mundos opostos:
 *
 * | | Nada protocolado | Protocolado e cobrado |
 * |---|---|---|
 * | Emolumento | não saiu | saiu do nosso saldo no portal |
 * | Certo a fazer | estornar o cliente | entregar o documento e reter o valor |
 * | Se errarmos | cliente pagou por nada | prejuízo nosso + documento órfão |
 *
 * Até 2026-08-21 o motor chutava sempre o primeiro: estornava e mandava o cliente pedir de novo —
 * o que, no mundo dois, custava dois emolumentos pelo mesmo documento. O
 * `ProbeRegistradoresListaCommand` já dizia, no próprio docblock, que a reconciliação era o
 * caminho e que **não existia código que a fizesse**.
 *
 * O preço de perguntar é 1 chamada barata que **não protocola ato nenhum** (`matric/lista`,
 * R$ 0,20, sem emolumento) — e ela só roda no caminho de falha ambígua, nunca no de sucesso.
 *
 * 🔴 A implementação tem que ser CONSERVADORA por construção: a conta no portal é uma só,
 * compartilhada por todos os clientes. Casar o pedido errado entrega o documento de um cliente a
 * outro e retém dinheiro por um ato que este lote não pagou. Na dúvida, devolver `[]` — o desfecho
 * é o estorno, que é o erro barato dos dois.
 */
interface FonteReconciliavelPorLista
{
    /**
     * O pedido deste alvo existe na origem, apesar da falha?
     *
     * 🔴 Devolve DOIS fatos, não um. "Não achei" e "não consegui perguntar" levam ao mesmo desfecho
     * de dinheiro (estorno) mas a frases opostas: só no primeiro caso podemos dizer ao cliente que
     * nada foi cobrado pelo cartório. Colapsar os dois num `[]` faria o produto afirmar, sobre o
     * bolso de alguém, algo que ninguém verificou.
     *
     * @param  array<string, mixed>  $alvo  o mesmo alvo passado a `params()`
     * @return array{respondeu: bool, correlacao: array<string, mixed>}
     *                                                                  `respondeu` = a origem foi consultada e disse o que tem;
     *                                                                  `correlacao` = formato de `extrairCorrelacao()`
     *                                                                  (ex.: `['numero_pedido' => 'VM030158741']`), ou `[]`
     */
    public function reconciliarPedido(array $alvo): array;

    /**
     * Frase para quando a origem CONFIRMOU que não protocolou nada.
     *
     * Diferente de `motivoSemReteste()`, que fala de um estado desconhecido: aqui a incerteza
     * acabou, e o texto pode dizer ao cliente que ele pode repetir sem risco de pagar duas vezes.
     */
    public function motivoNadaProtocolado(): string;

    /**
     * Bloco do card quando o pedido FOI achado: documento pago, a caminho.
     *
     * O valor não volta ao cliente aqui — o emolumento saiu de verdade —, então o card precisa
     * dizer o que ele comprou e o que acontece a seguir, senão a tela mostra uma cobrança sem
     * contrapartida visível.
     *
     * @param  array<string, mixed>  $correlacao  a mesma devolvida por `reconciliarCorrelacao()`
     * @return array<string, mixed> mapa `chave da fonte => bloco`, no formato de `normalizar()`
     */
    public function blocoReconciliado(array $correlacao): array;
}
