<?php

namespace App\Actions\MercadoPago;

use App\Models\MercadoPagoPayment;
use App\Notifications\CompraConfirmadaNotification;
use App\Services\MercadoPago\MercadoPagoClient;
use App\Services\Pagamentos\EstornoCompra;
use App\Services\SaldoService;
use Illuminate\Support\Facades\DB;

/**
 * Processa uma notificação de pagamento do Mercado Pago — só de compras ANTIGAS: o MP saiu do sistema
 * em 2026-10-20 e nada novo é cobrado lá. Fica para aplicar estorno/contestação até ~2027-04-13.
 *
 * Fonte de verdade: consulta o pagamento na API do MP (nunca confia no corpo do
 * webhook). Se `approved` e ainda não processado, libera o saldo da oferta
 * de forma IDEMPOTENTE — o webhook pode chegar N vezes e movimenta o saldo 1×.
 *
 * O caminho de volta mora aqui também: pagamento creditado que vira `refunded`/`charged_back` (ou
 * recebe reembolso parcial) tira da conta o saldo devolvido ao cartão. Até 2026-10-08 nada disso
 * existia, e o saldo de uma compra contestada continuava gastável.
 */
class ProcessarPagamentoMercadoPago
{
    public function __construct(
        private MercadoPagoClient $client = new MercadoPagoClient,
        private SaldoService $credits = new SaldoService,
        private ?EstornoCompra $estornos = null,
    ) {
        $this->estornos ??= new EstornoCompra($this->credits);
    }

    public function execute(string $mpPaymentId): ?MercadoPagoPayment
    {
        $dadosMp = $this->client->buscarPagamento($mpPaymentId);

        $status = $dadosMp['status'] ?? null;
        $externalReference = $dadosMp['external_reference'] ?? null;

        $reciboCreditado = null;
        $estorno = null;

        $payment = DB::transaction(function () use ($mpPaymentId, $dadosMp, $status, $externalReference, &$reciboCreditado, &$estorno) {
            // Localiza nossa linha pelo id do MP ou pela external_reference (nosso id) — só entre os
            // pagamentos do Mercado Pago: a mesma tabela guarda os do Asaas, e um id numérico de
            // external_reference casaria com um depósito do Asaas.
            $query = MercadoPagoPayment::query()->where('gateway', MercadoPagoPayment::GATEWAY_MERCADOPAGO)->lockForUpdate();

            $payment = (clone $query)->where('mp_payment_id', $mpPaymentId)->first()
                ?? ($externalReference ? (clone $query)->whereKey($externalReference)->first() : null);

            if ($payment === null) {
                return null;
            }

            $payment->fill([
                'mp_payment_id' => $mpPaymentId,
                'status' => $status ?? $payment->status,
                'status_detail' => $dadosMp['status_detail'] ?? $payment->status_detail,
                'payment_method' => $dadosMp['payment_method_id'] ?? $payment->payment_method,
                'payload' => $dadosMp,
            ]);

            // Libera saldo só uma vez, somente quando aprovado.
            if ($status === MercadoPagoPayment::STATUS_APPROVED && ! $payment->jaCreditado()) {
                $this->credits->add(
                    $payment->user,
                    (float) $payment->creditos,
                    'purchase',
                    "Compra de saldo — pacote {$payment->pacote} (Mercado Pago #{$mpPaymentId})",
                    $payment,
                );

                $payment->credited_at = now();

                // Marca o recibo p/ disparar DEPOIS do commit (só quando creditamos nesta
                // execução — idempotente: re-entrega do webhook não reenvia e-mail).
                $reciboCreditado = [
                    'user' => $payment->user,
                    'pacote' => (string) $payment->pacote,
                    'valor' => (float) $payment->valor,
                ];
            }

            $estorno = $this->estornarDevolvido($payment, $dadosMp, $status);

            $payment->save();

            return $payment;
        });

        if ($estorno !== null) {
            $this->estornos->avisarAdmins($payment, $estorno);
        }

        if ($reciboCreditado !== null && $reciboCreditado['user'] !== null) {
            $reciboCreditado['user']->notify(
                new CompraConfirmadaNotification($reciboCreditado['pacote'], $reciboCreditado['valor'], $mpPaymentId, 'Mercado Pago')
            );
        }

        return $payment;
    }

    /**
     * Tira da conta o que o Mercado Pago devolveu ao pagador e ainda não saiu do saldo.
     *
     * O alvo é o TOTAL devolvido até agora (tudo, em `refunded`/`charged_back`; a fração
     * `transaction_amount_refunded / valor` no reembolso parcial, que mantém o status
     * `approved`), e o débito é só a diferença para o que o ledger já tirou deste pagamento.
     * Assim a re-entrega do webhook não tira duas vezes, e um parcial seguido do total completa
     * em vez de somar.
     *
     * Pagamento que nunca creditou não tem o que tirar. Um chargeback que o MP reverte a nosso
     * favor (status volta a `approved`) não recredita sozinho: fica para o admin, que recebeu o
     * aviso.
     *
     * @return array{valor: float, saldo_apos: float, status: string}|null
     */
    private function estornarDevolvido(MercadoPagoPayment $payment, array $dadosMp, ?string $status): ?array
    {
        if (! $payment->jaCreditado() || $payment->user === null) {
            return null;
        }

        $creditado = round((float) $payment->creditos, 2);

        if (in_array($status, [MercadoPagoPayment::STATUS_REFUNDED, MercadoPagoPayment::STATUS_CHARGED_BACK], true)) {
            $alvo = $creditado;
        } else {
            $devolvido = (float) ($dadosMp['transaction_amount_refunded'] ?? 0);
            $valor = (float) $payment->valor;
            $alvo = $devolvido > 0 && $valor > 0 ? round($creditado * min(1.0, $devolvido / $valor), 2) : 0.0;
        }

        return $this->estornos->ate($payment, $alvo, (string) $status);
    }
}
