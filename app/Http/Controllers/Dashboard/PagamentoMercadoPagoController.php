<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\MercadoPago\CriarPagamentoMercadoPago;
use App\Http\Controllers\Controller;
use App\Models\MercadoPagoPayment;
use App\Support\Pagamentos\RespostaPagamento;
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

        return response()->json(RespostaPagamento::de($payment))
            ->header('Cache-Control', 'no-store');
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

        return response()->json(RespostaPagamento::de($payment));
    }
}
