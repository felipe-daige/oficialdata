<?php

namespace App\Actions\MercadoPago;

use App\Mail\RecargaAutomaticaPausada;
use App\Models\MercadoPagoPayment;
use App\Models\RecargaAutomatica;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\CompraConfirmadaNotification;
use App\Notifications\CompraEstornadaAdmin;
use App\Notifications\RecargaAutomaticaConfirmadaNotification;
use App\Services\MercadoPago\MercadoPagoClient;
use App\Services\SaldoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * Processa uma notificação de pagamento do Mercado Pago.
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
    ) {}

    public function execute(string $mpPaymentId): ?MercadoPagoPayment
    {
        $dadosMp = $this->client->buscarPagamento($mpPaymentId);

        $status = $dadosMp['status'] ?? null;
        $externalReference = $dadosMp['external_reference'] ?? null;

        $emailPausado = null;
        $reciboCreditado = null;
        $estorno = null;

        $payment = DB::transaction(function () use ($mpPaymentId, $dadosMp, $status, $externalReference, &$emailPausado, &$reciboCreditado, &$estorno) {
            // Localiza nossa linha pelo id do MP ou pela external_reference (nosso id).
            $query = MercadoPagoPayment::query()->lockForUpdate();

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
                    'tipo' => $payment->tipo,
                    'pacote' => (string) $payment->pacote,
                    'valor' => (float) $payment->valor,
                ];
            }

            $estorno = $this->estornarDevolvido($payment, $dadosMp, $status);

            // Auto top-up por saldo: reflete o resultado na config de recarga (exclusiva).
            if ($payment->tipo === 'auto_topup') {
                $recarga = RecargaAutomatica::where('user_id', $payment->user_id)
                    ->where('gatilho', RecargaAutomatica::GATILHO_SALDO)
                    ->lockForUpdate()
                    ->first();

                if ($recarga !== null) {
                    if ($status === MercadoPagoPayment::STATUS_APPROVED) {
                        $recarga->update([
                            'status' => RecargaAutomatica::STATUS_ATIVA,
                            'cobranca_em_andamento' => false,
                            'ultima_cobranca_em' => now(),
                        ]);
                    } elseif (in_array($status, [MercadoPagoPayment::STATUS_REJECTED, MercadoPagoPayment::STATUS_CANCELLED], true)) {
                        $recarga->update([
                            'status' => RecargaAutomatica::STATUS_INADIMPLENTE,
                            'cobranca_em_andamento' => false,
                        ]);
                        $emailPausado = $payment->user;
                    }
                }
            }

            $payment->save();

            return $payment;
        });

        if ($estorno !== null) {
            $this->avisarAdmins($payment, $estorno);
        }

        if ($emailPausado !== null) {
            Mail::to($emailPausado->email)->queue(new RecargaAutomaticaPausada($emailPausado, 'cartão recusado'));
        }

        if ($reciboCreditado !== null && $reciboCreditado['user'] !== null) {
            $notificacao = $reciboCreditado['tipo'] === 'auto_topup'
                ? new RecargaAutomaticaConfirmadaNotification($reciboCreditado['pacote'], $reciboCreditado['valor'], $mpPaymentId)
                : new CompraConfirmadaNotification($reciboCreditado['pacote'], $reciboCreditado['valor'], $mpPaymentId);

            $reciboCreditado['user']->notify($notificacao);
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

        $jaEstornado = round(-(float) SaldoTransacao::where('type', 'purchase_refund')
            ->where('source_type', MercadoPagoPayment::class)
            ->where('source_id', $payment->id)
            ->sum('amount'), 2);

        $falta = round($alvo - $jaEstornado, 2);

        if ($falta <= 0) {
            return null;
        }

        $rotulo = $status === MercadoPagoPayment::STATUS_CHARGED_BACK ? 'Chargeback' : 'Reembolso';
        $transacao = $this->credits->estornarCompra(
            $payment->user,
            $falta,
            "{$rotulo} da compra de saldo (Mercado Pago #{$payment->mp_payment_id})",
            $payment,
        );

        if ($transacao === null) {
            return null;
        }

        return [
            'valor' => $falta,
            'saldo_apos' => (float) $transacao->balance_after,
            'status' => (string) $status,
        ];
    }

    /** @param array{valor: float, saldo_apos: float, status: string} $estorno */
    private function avisarAdmins(MercadoPagoPayment $payment, array $estorno): void
    {
        $admins = User::where('is_admin', true)->whereNotNull('email')->get();

        if ($admins->isEmpty()) {
            Log::error('Compra estornada no Mercado Pago e nenhum admin para avisar', [
                'payment_id' => $payment->id,
                'estorno' => $estorno,
            ]);

            return;
        }

        // Depois do commit e sem derrubar o webhook: o saldo já saiu, o aviso é o cutucão.
        try {
            Notification::send($admins, new CompraEstornadaAdmin(
                $payment,
                $estorno['valor'],
                $estorno['saldo_apos'],
                $estorno['status'],
            ));
        } catch (\Throwable $e) {
            Log::error('Falha ao avisar admins de compra estornada', [
                'payment_id' => $payment->id,
                'erro' => $e->getMessage(),
            ]);
        }
    }
}
