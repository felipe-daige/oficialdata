<?php

namespace App\Support\Pagamentos;

use App\Models\MercadoPagoPayment;

/**
 * O que o checkout de saldo recebe ao criar e ao acompanhar um pagamento, nos dois gateways.
 *
 * O JS do checkout é um só: QR Pix em `point_of_interaction.transaction_data` (formato do Mercado
 * Pago, que o Asaas reaproveita), `status_url` para o polling e o `comprovante` quando o saldo foi
 * liberado. `invoice_url` só existe no Asaas (página com boleto e cartão).
 */
final class RespostaPagamento
{
    private const FORMAS = ['pix' => 'Pix', 'boleto' => 'Boleto', 'credit_card' => 'Cartão', 'debit_card' => 'Cartão de débito'];

    /** @return array<string, mixed> */
    public static function de(MercadoPagoPayment $payment): array
    {
        $liberado = $payment->isApproved() && $payment->jaCreditado();
        $asaas = $payment->gateway === MercadoPagoPayment::GATEWAY_ASAAS;

        return [
            'id' => $payment->id,
            'gateway' => $payment->gateway,
            'mp_payment_id' => $payment->mp_payment_id,
            'status' => $payment->status,
            'status_detail' => $payment->status_detail,
            'status_url' => \App\Support\Api\PortalApi::rota($asaas ? 'app.pagamento.asaas.status' : 'app.pagamento.mercadopago.status', ['pagamento' => $payment->id]),
            'saldo_liberado' => $liberado,
            'pacote' => $payment->pacote,
            'saldo_adicionado_reais' => round($payment->creditos, 2),
            'valor' => $payment->valor,
            'invoice_url' => $asaas && ! $liberado ? data_get($payment->payload, 'cobranca.invoiceUrl') : null,
            // Depósito por boleto (etapa de pagamento de `/app/saldo`): linha digitável e PDF na tela.
            'boleto' => $asaas && ! $liberado && data_get($payment->payload, 'cobranca.billingType') === 'BOLETO' ? [
                'linha_digitavel' => data_get($payment->payload, 'boleto.identificationField'),
                'pdf_url' => data_get($payment->payload, 'cobranca.bankSlipUrl'),
            ] : null,
            // 1ª recarga automática no Asaas: paga sem cartão de crédito, o saldo entra e a recarga não liga.
            'recarga' => $payment->tipo === 'recarga_ativacao'
                ? ['ativada' => data_get($payment->payload, 'recarga_ativada')]
                : null,
            'point_of_interaction' => $liberado ? null : [
                'transaction_data' => $asaas ? [
                    'qr_code' => data_get($payment->payload, 'pix.payload'),
                    'qr_code_base64' => data_get($payment->payload, 'pix.encodedImage'),
                ] : [
                    'qr_code' => data_get($payment->payload, 'point_of_interaction.transaction_data.qr_code'),
                    'qr_code_base64' => data_get($payment->payload, 'point_of_interaction.transaction_data.qr_code_base64'),
                ],
            ],
            'comprovante' => $liberado ? [
                'valor_pago' => (float) $payment->valor,
                'saldo_adicionado' => (float) $payment->creditos,
                'saldo_atual' => (float) $payment->user->credits,
                'forma' => $asaas
                    ? (self::FORMAS[$payment->payment_method] ?? 'Asaas')
                    : ($payment->payment_method === 'pix' ? 'Pix' : 'Cartão'),
                'confirmado_em' => $payment->credited_at->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'referencia' => $payment->mp_payment_id,
            ] : null,
        ];
    }
}
