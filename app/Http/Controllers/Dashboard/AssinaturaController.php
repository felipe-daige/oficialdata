<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Asaas\CancelarAssinaturaAsaas;
use App\Actions\Asaas\CriarAssinaturaAsaas;
use App\Actions\MercadoPago\CancelarAssinaturaMercadoPago;
use App\Actions\MercadoPago\CriarAssinaturaMercadoPago;
use App\Actions\MercadoPago\TrocarPlanoMercadoPago;
use App\Http\Controllers\Controller;
use App\Models\AccountSubscription;
use App\Support\Pagamentos\GatewayRecebimento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Assinar, trocar e cancelar. Com o Asaas como gateway ({@see GatewayRecebimento}), assinar e trocar abrem a
 * fatura do Asaas (boleto, Pix ou cartão) e a troca só acontece quando ela é paga; sem ela, segue o
 * preapproval do Mercado Pago (só cartão). Cancelar segue o gateway da assinatura vigente.
 */
class AssinaturaController extends Controller
{
    public function criar(Request $request, CriarAssinaturaMercadoPago $action): JsonResponse
    {
        if (GatewayRecebimento::asaas()) {
            return $this->checkoutAsaas($request);
        }

        $dados = $request->validate([
            'plano' => ['required', 'string'],
            'ciclo' => ['required', 'in:mensal,anual'],
            'token' => ['required', 'string'],
        ]);

        try {
            $sub = $action->execute(Auth::user(), $dados['plano'], $dados['ciclo'], $dados['token']);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => $sub->status,
            'assinatura_id' => $sub->id,
            'mensagem' => 'Assinatura criada. Aguardando confirmação do pagamento.',
        ]);
    }

    public function trocar(Request $request, TrocarPlanoMercadoPago $action): JsonResponse
    {
        if (GatewayRecebimento::asaas()) {
            return $this->checkoutAsaas($request);
        }

        $dados = $request->validate([
            'plano' => ['required', 'string'],
            'ciclo' => ['required', 'in:mensal,anual'],
            'token' => ['required', 'string'],
        ]);

        try {
            $sub = $action->execute(Auth::user(), $dados['plano'], $dados['ciclo'], $dados['token']);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => $sub->status,
            'assinatura_id' => $sub->id,
            'mensagem' => 'Troca de plano registrada. Aguardando confirmação do pagamento.',
        ]);
    }

    public function cancelar(CancelarAssinaturaMercadoPago $mercadoPago, CancelarAssinaturaAsaas $asaas): JsonResponse
    {
        $user = Auth::user();
        $noAsaas = AccountSubscription::where('user_id', $user->id)->whereNotNull('asaas_subscription_id')->exists();

        try {
            $sub = $noAsaas ? $asaas->execute($user) : $mercadoPago->execute($user);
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
