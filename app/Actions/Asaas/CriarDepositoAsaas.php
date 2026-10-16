<?php

namespace App\Actions\Asaas;

use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\ClienteAsaas;
use App\Services\PricingCatalogService;
use App\Support\Dinheiro;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Depósito avulso de saldo pelo Asaas. O saldo só entra quando a cobrança é relida paga
 * ({@see ProcessarDepositoAsaas}).
 *
 * A forma escolhida na etapa de pagamento de `/app/saldo` decide o `billingType` (2026-10-16): `pix`
 * gera cobrança PIX com o QR na nossa tela; `cartao` gera CREDIT_CARD, cuja página do Asaas abre
 * direto no formulário do cartão (sem QR — o Asaas não emite QR para cobrança de cartão); `boleto`
 * gera BOLETO, com a linha digitável na tela e o PDF (`bankSlipUrl`). Sem forma
 * (checkout legado `/app/checkout/custom`), UMA cobrança `UNDEFINED`: QR na tela + página com boleto
 * e cartão.
 *
 * Mesmas regras do checkout do Mercado Pago: valor livre com piso (`PricingCatalogService`), linha
 * pendente gravada ANTES da chamada (o `externalReference` é o id dela), e o front nunca diz quanto
 * entra no saldo.
 */
class CriarDepositoAsaas
{
    /** Formas aceitas da tela → `billingType` da cobrança. */
    public const FORMAS = ['pix', 'cartao', 'boleto'];

    private const BILLING_TYPE = ['pix' => 'PIX', 'cartao' => 'CREDIT_CARD', 'boleto' => 'BOLETO'];

    public function __construct(
        private ?AsaasClient $client = null,
        private ?ClienteAsaas $clientes = null,
        private PricingCatalogService $catalog = new PricingCatalogService,
    ) {
        $this->client ??= AsaasClient::recebimento();
        $this->clientes ??= new ClienteAsaas($this->client);
    }

    public function execute(User $user, ?float $amount, ?string $documento, ?string $forma = null): MercadoPagoPayment
    {
        if ($forma !== null && ! isset(self::BILLING_TYPE[$forma])) {
            throw new RuntimeException('Escolha Pix, cartão ou boleto para pagar.');
        }
        $billingType = self::BILLING_TYPE[$forma] ?? 'UNDEFINED';

        $pacote = $this->catalog->resolveCheckoutSelection('custom', $amount, $user);
        if ($pacote === null) {
            throw new RuntimeException('Valor mínimo de recarga: '.Dinheiro::brl($this->catalog->minimoPara($user)).'.');
        }

        $cliente = $this->clientes->garantir($user, $documento);
        $valor = round((float) $pacote['preco'], 2);

        $payment = MercadoPagoPayment::create([
            'user_id' => $user->id,
            'gateway' => MercadoPagoPayment::GATEWAY_ASAAS,
            'tipo' => 'avulso',
            'pacote' => $pacote['slug'],
            'status' => MercadoPagoPayment::STATUS_PENDING,
            'valor' => $valor,
            'creditos' => round((float) $pacote['creditos'], 2),
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $cobranca = $this->client->criarCobranca([
            'customer' => $cliente,
            'billingType' => $billingType,
            'value' => $valor,
            // Vencimento curto: Pix e cartão caem na hora; o boleto ganha o dia seguinte.
            'dueDate' => Carbon::now('America/Sao_Paulo')->addDay()->toDateString(),
            'description' => 'OficialData — saldo '.Dinheiro::brl($valor),
            'externalReference' => 'deposito:'.$payment->id,
        ]);

        $id = (string) ($cobranca['id'] ?? '');
        if ($id === '') {
            $payment->update(['status' => MercadoPagoPayment::STATUS_REJECTED, 'status_detail' => 'cobrança não criada', 'payload' => $cobranca]);
            throw new RuntimeException('O Asaas não criou a cobrança. Tente de novo em instantes.');
        }

        // QR (Pix/UNDEFINED) e linha digitável (boleto) são extras da tela: sem eles a página do Asaas e
        // o PDF ainda cobram, então falha aqui não derruba o depósito.
        $pix = null;
        $boleto = null;
        try {
            if ($billingType === 'BOLETO') {
                $boleto = $this->client->linhaDigitavel($id);
            } elseif ($billingType !== 'CREDIT_CARD') {
                $pix = $this->client->qrPix($id);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $payment->update([
            'mp_payment_id' => $id,
            'status_detail' => (string) ($cobranca['status'] ?? 'PENDING'),
            'payload' => ['cobranca' => $cobranca, 'pix' => $pix, 'boleto' => $boleto],
        ]);

        return $payment->refresh();
    }
}
