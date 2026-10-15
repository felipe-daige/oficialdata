<?php

namespace App\Http\Controllers\Api;

use App\Actions\Asaas\CancelarAssinaturaAsaas;
use App\Actions\Asaas\ProcessarCobrancaAsaas;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook de RECEBIMENTO do Asaas (cobranças e assinaturas). Contrato: docs/provedores/asaas/README.md.
 *
 * Autenticidade: header `asaas-access-token` = {@see \App\Services\Asaas\TokenWebhook} (vazio nunca
 * autentica). NUNCA decide pelo corpo: a cobrança é relida na API por {@see ProcessarCobrancaAsaas}.
 *
 * Entrega é "at least once" e a fila do Asaas para depois de 15 falhas seguidas: evento que não nos
 * interessa responde 200, e só erro de verdade (API fora) devolve 5xx para o Asaas tentar de novo.
 */
class AsaasWebhookController extends Controller
{
    public function __invoke(Request $request, ProcessarCobrancaAsaas $processar, CancelarAssinaturaAsaas $cancelar): JsonResponse
    {
        $token = \App\Services\Asaas\TokenWebhook::valor();
        if ($token === '' || ! hash_equals($token, (string) $request->header('asaas-access-token'))) {
            return response()->json(['erro' => 'nao_autorizado'], 401);
        }

        $evento = (string) $request->input('event');

        if (str_starts_with($evento, 'PAYMENT_') && ($id = (string) $request->input('payment.id')) !== '') {
            $processar->execute($id);

            return response()->json(['status' => 'ok']);
        }

        if (in_array($evento, ['SUBSCRIPTION_DELETED', 'SUBSCRIPTION_INACTIVATED'], true)
            && ($id = (string) $request->input('subscription.id')) !== '') {
            $cancelar->registrarEncerramento($id);

            return response()->json(['status' => 'ok']);
        }

        return response()->json(['status' => 'ignorado']);
    }
}
