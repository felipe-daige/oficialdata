<?php

namespace App\Services\Consultas\Cartorio;

use App\Services\Provedores\SaldoProvedorService;
use Illuminate\Support\Facades\Log;

/**
 * O caixa da nossa conta no ONR cobre o emolumento desta venda?
 *
 * Decisão do Felipe (2026-09-25), com o saldo em R$ 51,30 e a matrícula de Campo Grande a R$ 21,92:
 * sem caixa, a venda é recusada ANTES do clique, e o cliente lê só que há um problema com o ONR e
 * que deve falar com o suporte — nada de saldo, depósito ou fila, que são assunto nosso. A fila de
 * crédito (`FilaCreditoService`) continua existindo por baixo para o que escapar deste gate.
 *
 * Lê o saldo DERIVADO (último marco conferido − gasto do ledger), que é grátis e instantâneo — o
 * `SaldoOnr` lê o portal numa corrida de browser e não serve para responder a uma tela. Saldo
 * desconhecido (sem marco) não bloqueia: recusar venda por falta de informação seria pior que
 * deixar a fila de crédito cuidar.
 */
class CaixaOnr
{
    public const MENSAGEM = 'Esta consulta está indisponível no momento por um problema com o Operador '
        .'Nacional do Registro Eletrônico de Imóveis (ONR). Entre em contato com o suporte.';

    public function __construct(private SaldoProvedorService $saldos) {}

    /** A mensagem para o cliente quando o caixa não cobre, ou `null` quando a venda pode seguir. */
    public function motivoSemCaixa(?float $emolumento): ?string
    {
        if ($emolumento === null || $emolumento <= 0) {
            return null;
        }

        $saldo = $this->saldos->situacao(SaldoProvedorService::RIDIGITAL)['saldo'] ?? null;

        if ($saldo === null || (float) $saldo >= $emolumento) {
            return null;
        }

        // O cliente não vê o motivo; o log é onde o operador descobre que precisa depositar.
        Log::warning('Venda de cartório recusada: caixa do ONR não cobre o emolumento', [
            'saldo_derivado' => (float) $saldo,
            'emolumento' => $emolumento,
        ]);

        return self::MENSAGEM;
    }
}
