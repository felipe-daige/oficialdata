<?php

namespace App\Services\Asaas;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP da API v3 da Asaas. Só transporte: quem decide o que pagar é quem chama.
 *
 * Contrato: docs/provedores/asaas/README.md. Autenticação pelo header `access_token` (a chave começa
 * com `$aact_`; a do sandbox, com `$aact_hmlg_`). Chave de um ambiente não vale no outro.
 */
class AsaasClient
{
    public function configurado(): bool
    {
        return $this->chave() !== '';
    }

    public function ambiente(): string
    {
        return config('services.asaas.ambiente') === 'producao' ? 'producao' : 'sandbox';
    }

    private function chave(): string
    {
        return (string) ($this->ambiente() === 'producao'
            ? config('services.asaas.api_key')
            : config('services.asaas.api_key_sandbox'));
    }

    private function base(): string
    {
        $base = (string) config('services.asaas.base_url');

        return rtrim($base !== '' ? $base : ($this->ambiente() === 'producao'
            ? 'https://api.asaas.com'
            : 'https://api-sandbox.asaas.com'), '/');
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->base())
            ->withHeaders(['access_token' => $this->chave(), 'User-Agent' => 'OficialData'])
            ->acceptJson()
            ->timeout((int) config('services.asaas.timeout', 20));
    }

    /** @return array<string, mixed> */
    public function saldo(): array
    {
        return $this->http()->get('/v3/finance/balance')->throw()->json();
    }

    /**
     * Lê o QR sem pagar: valor, recebedor, se aceita valor livre. É a conferência antes do dinheiro sair.
     *
     * @return array<string, mixed>
     */
    public function decodificarQrPix(string $payload): array
    {
        return $this->http()->post('/v3/pix/qrCodes/decode', ['payload' => $payload])->throw()->json();
    }

    /**
     * Paga o QR. A resposta NÃO é confirmação (a própria Asaas avisa): conferir por {@see transacaoPix()}.
     *
     * @return array<string, mixed>
     */
    public function pagarQrPix(string $payload, float $valor, string $descricao): array
    {
        return $this->http()->post('/v3/pix/qrCodes/pay', [
            'qrCode' => ['payload' => $payload],
            'value' => $valor,
            'description' => mb_substr($descricao, 0, 140),
        ])->throw()->json();
    }

    /** @return array<string, mixed> */
    public function transacaoPix(string $id): array
    {
        return $this->http()->get('/v3/pix/transactions/'.rawurlencode($id))->throw()->json();
    }
}
