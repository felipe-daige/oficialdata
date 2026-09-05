<?php

namespace App\Services\Consultas\Credito\Contracts;

use App\Models\ProvedorPedidoRepresado;
use App\Services\Consultas\Dto\RespostaProvider;

/**
 * Quem sabe reexecutar um pedido represado de um provedor.
 *
 * A fila é deliberadamente burra: guarda `provedor`, `operacao` e um payload opaco, e não sabe nada
 * sobre matrícula, cartório ou emolumento. Toda a especificidade mora no executor. É o que permite
 * o RI Digital de hoje e a InfoSimples de amanhã dividirem a mesma tabela, a mesma tela de admin e
 * o mesmo botão, sem que a fila cresça um `match` por provedor.
 */
interface ExecutorRepresado
{
    /** Chave do provedor que este executor atende (`ProvedorPedidoRepresado::PROVEDOR_*`). */
    public function provedor(): string;

    /**
     * Saldo disponível na NOSSA conta do provedor, em reais, ou `null` quando o provedor não expõe
     * saldo consultável (conta corporativa, provedor sem endpoint de saldo).
     *
     * Serve para o botão do admin avisar ANTES de processar que o depósito não cobre a fila — sem
     * isso, apertar o botão com saldo parcial protocola alguns pedidos e falha o resto, gastando
     * uma chamada paga por falha.
     */
    public function saldoDisponivel(): ?float;

    /**
     * Reexecuta o pedido. Não decide nada sobre estado nem sobre crédito — só chama o provedor e
     * devolve a resposta crua para a fila classificar.
     */
    public function executar(ProvedorPedidoRepresado $pedido): RespostaProvider;

    /**
     * Protocolo extraído de uma resposta de sucesso, ou `null` se não houver.
     *
     * É o que marca o pedido como pago: gravado, o pedido nunca mais é reprocessado.
     */
    public function numeroPedidoDe(RespostaProvider $resposta): ?string;
}
