<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\MercadoPago\CriarPagamentoMercadoPago;
use App\Http\Controllers\Controller;
use App\Models\MercadoPagoPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Cria pagamentos para adicionar saldo via Mercado Pago (Checkout Bricks).
 *
 * O front (Payment Brick) coleta o meio de pagamento (token do cartão ou Pix) e
 * envia para cá. `pacote` só aceita `custom` (depósito livre): o valor vem do
 * usuário, mas quem valida o piso e monta a cobrança é o catálogo do backend.
 */
class PagamentoMercadoPagoController extends Controller
{
    public function __construct(
        private CriarPagamentoMercadoPago $criarPagamento = new CriarPagamentoMercadoPago,
    ) {}

    public function status(Request $request, int $pagamento): JsonResponse
    {
        $payment = MercadoPagoPayment::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($pagamento);

        return response()->json($this->respostaPagamento($payment))
            ->header('Cache-Control', 'no-store');
    }

    private function respostaPagamento(MercadoPagoPayment $payment): array
    {
        $liberado = $payment->isApproved() && $payment->jaCreditado();

        return [
            'id' => $payment->id,
            'mp_payment_id' => $payment->mp_payment_id,
            'status' => $payment->status,
            'status_detail' => $payment->status_detail,
            'status_url' => route('app.pagamento.mercadopago.status', ['pagamento' => $payment->id]),
            'saldo_liberado' => $liberado,
            'pacote' => $payment->pacote,
            'saldo_adicionado_reais' => round($payment->creditos, 2),
            'valor' => $payment->valor,
            'point_of_interaction' => $liberado ? null : [
                'transaction_data' => [
                    'qr_code' => data_get($payment->payload, 'point_of_interaction.transaction_data.qr_code'),
                    'qr_code_base64' => data_get($payment->payload, 'point_of_interaction.transaction_data.qr_code_base64'),
                ],
            ],
            'comprovante' => $liberado ? [
                'valor_pago' => (float) $payment->valor,
                'saldo_adicionado' => (float) $payment->creditos,
                'saldo_atual' => (float) $payment->user->credits,
                'forma' => $payment->payment_method === 'pix' ? 'Pix' : 'Cartão',
                'confirmado_em' => $payment->credited_at->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'referencia' => $payment->mp_payment_id,
            ] : null,
        ];
    }

    public function criar(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'pacote' => ['required', 'string', 'max:50'],
            'amount' => ['nullable', 'numeric'],
            'payment_data' => ['nullable', 'array'],
            'payment_data.token' => ['nullable', 'string'],
            'payment_data.payment_method_id' => ['nullable', 'string'],
            'payment_data.installments' => ['nullable', 'integer', 'min:1'],
            'payment_data.issuer_id' => ['nullable', 'string'],
            'payment_data.payer' => ['nullable', 'array'],
        ]);

        try {
            $payment = $this->criarPagamento->execute(
                $request->user(),
                $dados['pacote'],
                isset($dados['amount']) ? (float) $dados['amount'] : null,
                $dados['payment_data'] ?? [],
            );
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($this->respostaPagamento($payment));
    }
}
