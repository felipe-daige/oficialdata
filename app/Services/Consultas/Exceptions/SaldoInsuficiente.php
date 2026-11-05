<?php

namespace App\Services\Consultas\Exceptions;

/**
 * O comprador não tem saldo para o lote. Recusa ANTES de qualquer efeito — nada foi debitado e
 * nenhum job foi despachado.
 *
 * Carrega os dois números porque as duas portas precisam deles: a tela mostra "faltam R$ X" e a
 * API devolve `valor_necessario`/`saldo_disponivel` no envelope. Sem eles, "saldo insuficiente"
 * manda o cliente adivinhar quanto recarregar.
 */
class SaldoInsuficiente extends \RuntimeException
{
    public function __construct(public readonly float $valorNecessario, public readonly float $saldoDisponivel, public readonly ?string $motivo = null)
    {
        parent::__construct($motivo ?? 'Saldo insuficiente.');
    }
}
