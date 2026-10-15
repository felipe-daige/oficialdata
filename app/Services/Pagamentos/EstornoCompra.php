<?php

namespace App\Services\Pagamentos;

use App\Models\MercadoPagoPayment;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\CompraEstornadaAdmin;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Tira do saldo a compra que voltou ao pagador (reembolso ou chargeback), em qualquer gateway.
 *
 * Quem chama diz o ALVO — quanto desta compra deve ter saído do saldo até agora — e aqui sai só a
 * diferença para o que o ledger já tirou (`purchase_refund` com este pagamento de origem). Assim a
 * re-entrega do webhook não tira duas vezes, e um parcial seguido do total completa em vez de somar.
 *
 * Pode deixar o saldo NEGATIVO, de propósito ({@see SaldoService::estornarCompra()}).
 */
class EstornoCompra
{
    public function __construct(private SaldoService $saldo = new SaldoService) {}

    /** @return array{valor: float, saldo_apos: float, status: string}|null */
    public function ate(MercadoPagoPayment $payment, float $alvo, string $status): ?array
    {
        if (! $payment->jaCreditado() || $payment->user === null) {
            return null;
        }

        $jaEstornado = round(-(float) SaldoTransacao::where('type', 'purchase_refund')
            ->where('source_type', MercadoPagoPayment::class)
            ->where('source_id', $payment->id)
            ->sum('amount'), 2);

        $falta = round(min($alvo, (float) $payment->creditos) - $jaEstornado, 2);
        if ($falta <= 0) {
            return null;
        }

        $rotulo = $status === MercadoPagoPayment::STATUS_CHARGED_BACK ? 'Chargeback' : 'Reembolso';
        $transacao = $this->saldo->estornarCompra(
            $payment->user,
            $falta,
            "{$rotulo} da compra de saldo ({$payment->gatewayNome()} #{$payment->mp_payment_id})",
            $payment,
        );

        return $transacao === null ? null : [
            'valor' => $falta,
            'saldo_apos' => (float) $transacao->balance_after,
            'status' => $status,
        ];
    }

    /**
     * Depois do commit e sem derrubar o webhook: o saldo já saiu, o aviso é o cutucão.
     *
     * @param  array{valor: float, saldo_apos: float, status: string}  $estorno
     */
    public function avisarAdmins(MercadoPagoPayment $payment, array $estorno): void
    {
        $admins = User::where('is_admin', true)->whereNotNull('email')->get();

        if ($admins->isEmpty()) {
            Log::error('Compra estornada e nenhum admin para avisar', ['payment_id' => $payment->id, 'estorno' => $estorno]);

            return;
        }

        try {
            Notification::send($admins, new CompraEstornadaAdmin($payment, $estorno['valor'], $estorno['saldo_apos'], $estorno['status']));
        } catch (\Throwable $e) {
            Log::error('Falha ao avisar admins de compra estornada', ['payment_id' => $payment->id, 'erro' => $e->getMessage()]);
        }
    }
}
