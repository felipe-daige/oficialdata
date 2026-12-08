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
    /** @param  string|null  $ambienteFixo  `producao`/`sandbox`; nulo segue `services.asaas.ambiente` (guias). */
    public function __construct(private ?string $ambienteFixo = null) {}

    /** Cliente do RECEBIMENTO (assinaturas): ambiente próprio, independente do pagamento de guias. */
    public static function recebimento(): self
    {
        return new self((string) config('services.asaas.recebimento_ambiente', 'producao'));
    }

    public function configurado(): bool
    {
        return $this->chave() !== '';
    }

    public function ambiente(): string
    {
        return ($this->ambienteFixo ?? config('services.asaas.ambiente')) === 'producao' ? 'producao' : 'sandbox';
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

    // ── Recebimento ──────────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    /** @return array<string, mixed>|null o cliente criado com este `externalReference` */
    public function clientePorReferencia(string $referencia): ?array
    {
        $r = $this->http()->get('/v3/customers', ['externalReference' => $referencia, 'limit' => 1])->throw()->json();

        return $r['data'][0] ?? null;
    }

    public function clientePorDocumento(string $cpfCnpj): ?array
    {
        $r = $this->http()->get('/v3/customers', ['cpfCnpj' => $cpfCnpj, 'limit' => 100])->throw()->json();

        // 🔴 O da Ficha fica de fora: lá qualquer visitante digita o CPF de outra pessoa com o próprio
        // e-mail, e o Asaas lista o mais novo primeiro. Sem o filtro, a fatura da conta da OficialData
        // iria para o e-mail do visitante.
        // O tomador de nota fiscal (`nfse:`) também fica de fora: é cadastro do admin, sem aviso
        // automático, com o nome digitado na nota. Cobrança de cliente nunca pode cair nele.
        return collect($r['data'] ?? [])->first(function (array $c) {
            $referencia = (string) ($c['externalReference'] ?? '');

            return ! str_starts_with($referencia, PrefixoReferencia::FICHA) && ! str_starts_with($referencia, PrefixoReferencia::NFSE);
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function criarCliente(array $dados): array
    {
        return $this->http()->post('/v3/customers', $dados)->throw()->json();
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function criarAssinatura(array $dados): array
    {
        return $this->http()->post('/v3/subscriptions', $dados)->throw()->json();
    }

    /** @return array<string, mixed> */
    public function assinatura(string $id): array
    {
        return $this->http()->get('/v3/subscriptions/'.rawurlencode($id))->throw()->json();
    }

    /** Cancela uma cobrança avulsa ainda não paga. */
    public function removerCobranca(string $id): array
    {
        return $this->http()->delete('/v3/payments/'.rawurlencode($id))->throw()->json();
    }

    /** Remove a assinatura; o Asaas apaga junto as cobranças pendentes e vencidas dela. */
    public function removerAssinatura(string $id): array
    {
        return $this->http()->delete('/v3/subscriptions/'.rawurlencode($id))->throw()->json();
    }

    /**
     * Altera a assinatura (ex.: `billingType`). Para pôr o cartão salvo, o `billingType` precisa virar
     * `CREDIT_CARD` ANTES de {@see cartaoNaAssinatura()} — senão `400 invalid_object` (sandbox, 2026-10-21).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function atualizarAssinatura(string $id, array $dados): array
    {
        return $this->http()->put('/v3/subscriptions/'.rawurlencode($id), $dados)->throw()->json();
    }

    /**
     * Põe o cartão salvo na assinatura, sem cobrar na hora: vale para as próximas mensalidades. A já
     * gerada continua na forma dela (cobrar agora = {@see pagarComToken()}).
     *
     * @return array<string, mixed>
     */
    public function cartaoNaAssinatura(string $id, string $creditCardToken, string $remoteIp): array
    {
        return $this->http()->put('/v3/subscriptions/'.rawurlencode($id).'/creditCard', [
            'creditCardToken' => $creditCardToken,
            'remoteIp' => $remoteIp,
        ])->throw()->json();
    }

    /**
     * Paga AGORA uma cobrança já existente (ex.: a mensalidade em aberto no boleto) pelo cartão salvo.
     * `CONFIRMED` na resposta (sandbox, 2026-10-21); recusa = `400`.
     *
     * @return array<string, mixed>
     */
    public function pagarComToken(string $cobrancaId, string $creditCardToken): array
    {
        return $this->http()->post('/v3/payments/'.rawurlencode($cobrancaId).'/payWithCreditCard', [
            'creditCardToken' => $creditCardToken,
        ])->throw()->json();
    }

    /**
     * Cobranças geradas pela assinatura (a 1ª nasce com ela; as seguintes, 40 dias antes do vencimento).
     *
     * @return list<array<string, mixed>>
     */
    public function cobrancasDaAssinatura(string $id): array
    {
        $r = $this->http()->get('/v3/subscriptions/'.rawurlencode($id).'/payments', ['limit' => 100])->throw()->json();

        return array_values((array) ($r['data'] ?? []));
    }

    /**
     * Cobrança avulsa. `billingType: UNDEFINED` deixa o cliente escolher e ainda tem QR Pix
     * ({@see qrPix()}) — medido no sandbox em 2026-10-15.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function criarCobranca(array $dados): array
    {
        return $this->http()->post('/v3/payments', $dados)->throw()->json();
    }

    /** @return array{encodedImage?: string, payload?: string, expirationDate?: string} */
    public function qrPix(string $cobrancaId): array
    {
        return $this->http()->get('/v3/payments/'.rawurlencode($cobrancaId).'/pixQrCode')->throw()->json();
    }

    /**
     * Linha digitável do boleto (`identificationField`, 47 dígitos) — medido no sandbox em 2026-10-16.
     *
     * @return array{identificationField?: string, nossoNumero?: string, barCode?: string}
     */
    public function linhaDigitavel(string $cobrancaId): array
    {
        return $this->http()->get('/v3/payments/'.rawurlencode($cobrancaId).'/identificationField')->throw()->json();
    }

    /** @return array<string, mixed> */
    public function cobranca(string $id): array
    {
        return $this->http()->get('/v3/payments/'.rawurlencode($id))->throw()->json();
    }

    /** @return list<array<string, mixed>> */
    public function webhooks(): array
    {
        return array_values((array) ($this->http()->get('/v3/webhooks')->throw()->json('data') ?? []));
    }

    /**
     * Cria (sem `$id`) ou atualiza o webhook.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function salvarWebhook(array $dados, ?string $id = null): array
    {
        return ($id === null
            ? $this->http()->post('/v3/webhooks', $dados)
            : $this->http()->put('/v3/webhooks/'.rawurlencode($id), $dados))->throw()->json();
    }

    // ── Notas fiscais (NFS-e) ─────────────────────────────────────────────────────────────────
    // Emitidas sob pedido pelo console: docs/produtos/admin/notas-fiscais.md. A configuração fiscal
    // da conta (`/v3/fiscalInfo`, Portal Nacional) foi feita uma vez, em 08/12/2026.

    /**
     * @param  array<string, mixed>  $filtro  `externalReference`, `status`, `limit`, `offset`
     * @return array<string, mixed> corpo paginado (`data`, `hasMore`, `totalCount`)
     */
    public function notas(array $filtro = []): array
    {
        return $this->http()->get('/v3/invoices', $filtro)->throw()->json();
    }

    /**
     * Agenda a nota. Agendar não é emitir: quem emite na hora é {@see autorizarNota()}.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function criarNota(array $dados): array
    {
        return $this->http()->post('/v3/invoices', $dados)->throw()->json();
    }

    /** @return array<string, mixed> */
    public function autorizarNota(string $id): array
    {
        return $this->http()->post('/v3/invoices/'.rawurlencode($id).'/authorize')->throw()->json();
    }

    /** @return array<string, mixed> */
    public function cancelarNota(string $id): array
    {
        return $this->http()->post('/v3/invoices/'.rawurlencode($id).'/cancel')->throw()->json();
    }

    /** @return array<string, mixed> */
    public function cliente(string $id): array
    {
        return $this->http()->get('/v3/customers/'.rawurlencode($id))->throw()->json();
    }
}
