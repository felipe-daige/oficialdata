<?php

namespace App\Http\Controllers\Api;

use App\Actions\MercadoPago\ProcessarPagamentoMercadoPago;
use App\Http\Controllers\Controller;
use App\Services\MercadoPago\MercadoPagoClient;
use App\Services\MercadoPago\MercadoPagoSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook do Mercado Pago — só para os pagamentos ANTIGOS. O MP saiu do sistema em 2026-10-20
 * (nada novo é cobrado lá); o que ainda chega é estorno ou contestação de compra de saldo feita
 * antes, e é isso que este endpoint aplica. Desligar em ~2027-04-13 (180 dias da migração).
 *
 * Sem auth de sessão (endpoint público) — a autenticidade vem da assinatura HMAC
 * `x-signature`. NUNCA credita pelo corpo do webhook: delega ao action que consulta
 * o pagamento na API do MP (fonte de verdade). Preapproval e cobrança recorrente
 * (`subscription_authorized_payment`) não existem mais: respondem `ignorado`.
 */
class MercadoPagoWebhookController extends Controller
{
    public function __construct(
        private MercadoPagoSignature $signature = new MercadoPagoSignature,
        private ProcessarPagamentoMercadoPago $processar = new ProcessarPagamentoMercadoPago,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->signature->isValid($request)) {
            return response()->json(['error' => 'assinatura inválida'], 401);
        }

        $type = (string) ($request->input('type')
            ?? $request->query('type')
            ?? $request->query('topic')
            ?? '');

        // PHP troca `data.id` por `data_id` no query string; checamos corpo + as formas + `id` (IPN legado).
        $resourceId = (string) ($request->input('data.id')
            ?? $request->query('data_id')
            ?? $request->query('data.id')
            ?? $request->query('id')
            ?? '');

        if ($resourceId === '') {
            return response()->json(['error' => 'id do recurso ausente'], 422);
        }

        return match (true) {
            $type === 'payment' => tap(
                response()->json(['status' => 'ok'], 200),
                fn () => $this->processar->execute($resourceId),
            ),
            // Contestação no cartão (o painel envia `topic_chargebacks_wh`; o IPN legado, `chargebacks`).
            // O recurso é o chargeback; quem decide o saldo é o status de cada
            // pagamento contestado, consultado de novo na API (mesmo caminho do `payment`).
            in_array($type, ['chargebacks', 'topic_chargebacks_wh'], true) => tap(
                response()->json(['status' => 'ok'], 200),
                function () use ($resourceId) {
                    $chargeback = (new MercadoPagoClient)->buscarChargeback($resourceId);
                    foreach ((array) ($chargeback['payments'] ?? []) as $paymentId) {
                        $this->processar->execute((string) $paymentId);
                    }
                },
            ),
            default => response()->json(['status' => 'ignorado'], 200),
        };
    }
}
