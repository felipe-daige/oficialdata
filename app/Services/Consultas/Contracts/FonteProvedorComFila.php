<?php

namespace App\Services\Consultas\Contracts;

use App\Support\CertidaoBadge;

/**
 * Fonte cujo custo real sai de um SALDO PRÉ-PAGO NOSSO no provedor de origem — não dos créditos da
 * InfoSimples, e não do bolso do cliente no ato.
 *
 * É o caso do RI Digital do ONR (`registradores/*`), onde o emolumento do cartório é debitado da
 * conta do OficialData por decisão de produto (modelo de intermediação, 2026-08-07). A consequência
 * que obriga a existir este contrato: quando o NOSSO caixa acaba, o pedido do cliente está correto e
 * mesmo assim não pode ser protocolado. Falhar seria mentir sobre de quem é o problema — e o cliente
 * refaria, gastando outra chamada paga que também falharia.
 *
 * Implementar isto faz o `ProcessarConsultaJob` represar o pedido na `FilaCreditoService` em vez de
 * falhá-lo, avisando o cliente ("seu pedido está na fila") e o admin ("deposite").
 *
 * ⚠️ Só implemente em fonte que **realmente** gasta saldo nosso na origem. Numa fonte comum, um
 * "sem saldo" é problema de crédito da InfoSimples e tem outro tratamento.
 */
interface FonteProvedorComFila
{
    /** Chave do provedor na fila (agrupa pedidos e o aviso de depósito ao admin). Ex.: `ridigital`. */
    public function provedorDeCredito(): string;

    /** Frase que o admin lê na fila para saber o que será protocolado quando houver saldo. */
    public function descricaoPedidoRepresado(array $alvo): string;

    /**
     * Custo estimado EM REAIS do que ficou represado — serve para o admin somar quanto precisa
     * depositar. Estimativa: o emolumento varia por município e só o cartório sabe o valor final
     * (medido em 2026-08-11: cobrado R$ 23,08 onde a tabela pública dizia R$ 22,67).
     */
    public function custoEstimadoReais(array $alvo): float;

    /**
     * Bloco exibido no card enquanto o pedido espera caixa. Precisa deixar claro que o dinheiro do
     * cliente não sumiu e que ninguém precisa refazer nada.
     *
     * Status `EM ANDAMENTO` de propósito: `CertidaoRegistro` o ignora, então nada disso vira
     * registro canônico nem dispara alerta de vencimento.
     */
    public function blocoRepresado(): array;

    /** Rótulo padrão do estado represado, para as fontes não repetirem a string. */
    public const STATUS_REPRESADO = CertidaoBadge::STATUS_EM_ANDAMENTO;
}
