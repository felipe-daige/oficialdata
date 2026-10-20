<?php

namespace App\Services\MercadoPago;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP da API do Mercado Pago — só leitura, para o webhook de estorno/contestação dos
 * pagamentos antigos (o MP saiu do sistema em 2026-10-20; nada novo é criado lá).
 *
 * Chamadas diretas (sem SDK) porque `vendor/` não é montado do host.
 */
class MercadoPagoClient
{
    public function __construct(
        private ?string $accessToken = null,
        private ?string $baseUrl = null,
    ) {
        $this->accessToken ??= (string) config('services.mercadopago.access_token');
        $this->baseUrl ??= rtrim((string) config('services.mercadopago.base_url', 'https://api.mercadopago.com'), '/');
    }

    /**
     * Consulta um pagamento por id (fonte de verdade após o webhook).
     *
     * @return array<string, mixed>
     */
    public function buscarPagamento(string $paymentId): array
    {
        $response = $this->request()
            ->get($this->baseUrl.'/v1/payments/'.$paymentId);

        return $response->json() ?? [];
    }

    /**
     * Consulta um chargeback por id. O webhook `chargebacks` traz o id da CONTESTAÇÃO, não do
     * pagamento; os pagamentos contestados vêm em `payments`.
     *
     * @return array<string, mixed>
     */
    public function buscarChargeback(string $chargebackId): array
    {
        return $this->request()->get($this->baseUrl.'/v1/chargebacks/'.$chargebackId)->json() ?? [];
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->accessToken)
            ->acceptJson()
            ->timeout(20);
    }
}
