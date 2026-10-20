<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Asaas\CancelarAssinaturaAsaas;
use App\Actions\Asaas\CriarAssinaturaAsaas;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Assinar, trocar e cancelar, só no Asaas desde 2026-10-20. Assinar e trocar abrem a fatura do
 * Asaas (boleto, Pix ou cartão) e o plano só muda quando ela é paga ({@see CriarAssinaturaAsaas}).
 */
class AssinaturaController extends Controller
{
    public function criar(Request $request): JsonResponse
    {
        return $this->checkoutAsaas($request);
    }

    public function trocar(Request $request): JsonResponse
    {
        return $this->checkoutAsaas($request);
    }

    public function cancelar(CancelarAssinaturaAsaas $asaas): JsonResponse
    {
        try {
            $sub = $asaas->execute(Auth::user());
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $ate = $sub->cancelamentoAgendado() ? $sub->cancela_em : null;

        return response()->json([
            'status' => 'cancelada',
            'cancela_em' => $ate?->toDateString(),
            'mensagem' => $ate
                ? 'Assinatura cancelada. Os benefícios do plano seguem até '.$ate->format('d/m/Y').'.'
                : 'Assinatura cancelada.',
        ]);
    }

    private function checkoutAsaas(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'plano' => ['required', 'string'],
            'ciclo' => ['required', 'in:mensal,anual'],
            'documento' => ['nullable', 'string', 'max:32'],
        ]);

        try {
            $fatura = app(CriarAssinaturaAsaas::class)->execute(Auth::user(), $dados['plano'], $dados['ciclo'], $dados['documento'] ?? null);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'invoice_url' => $fatura['invoice_url'],
            'mensagem' => 'Fatura gerada. O plano muda assim que o pagamento for confirmado.',
        ]);
    }
}
