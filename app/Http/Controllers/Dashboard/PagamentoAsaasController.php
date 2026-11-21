<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Asaas\CriarDepositoAsaas;
use App\Http\Controllers\Controller;
use App\Models\MercadoPagoPayment;
use App\Support\Pagamentos\RespostaPagamento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Depósito avulso de saldo pelo Asaas: cria a cobrança e devolve o estado para o polling da tela.
 * `forma` vem da etapa de pagamento de `/app/saldo` (`pix` = QR na tela, `cartao` = página do cartão
 * no Asaas); sem ela, o checkout legado cria a cobrança `UNDEFINED` (QR + boleto e cartão). O valor
 * vem do usuário, mas só vira cobrança depois do piso do catálogo; o saldo só entra pelo webhook.
 */
class PagamentoAsaasController extends Controller
{
    public function criar(Request $request, CriarDepositoAsaas $criar): JsonResponse
    {
        $dados = $request->validate([
            'amount' => ['required', 'numeric'],
            'documento' => ['nullable', 'string', 'max:32'],
            'forma' => ['nullable', 'string', 'in:'.implode(',', CriarDepositoAsaas::FORMAS)],
            // Pix da primeira consulta (revisão da consulta): piso de R$ 5, conferido no serviço.
            'primeira_consulta' => ['nullable', 'boolean'],
        ]);

        try {
            $payment = $criar->execute($request->user(), (float) $dados['amount'], $dados['documento'] ?? null, $dados['forma'] ?? null, (bool) ($dados['primeira_consulta'] ?? false));
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(RespostaPagamento::de($payment));
    }

    public function status(Request $request, int $pagamento): JsonResponse
    {
        $payment = MercadoPagoPayment::query()
            ->where('user_id', $request->user()->id)
            ->where('gateway', MercadoPagoPayment::GATEWAY_ASAAS)
            ->findOrFail($pagamento);

        return response()->json(RespostaPagamento::de($payment))->header('Cache-Control', 'no-store');
    }
}
