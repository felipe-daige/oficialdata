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
 * Depósito avulso de saldo pelo Asaas: UMA cobrança `UNDEFINED`, com o QR Pix mostrado na nossa
 * tela e a página do Asaas para boleto ou cartão. O saldo só entra quando a cobrança é relida paga
 * ({@see ProcessarDepositoAsaas}).
 *
 * Mesmas regras do checkout do Mercado Pago: valor livre com piso (`PricingCatalogService`), linha
 * pendente gravada ANTES da chamada (o `externalReference` é o id dela), e o front nunca diz quanto
 * entra no saldo.
 */
class CriarDepositoAsaas
{
    public function __construct(
        private ?AsaasClient $client = null,
        private ?ClienteAsaas $clientes = null,
        private PricingCatalogService $catalog = new PricingCatalogService,
    ) {
        $this->client ??= AsaasClient::recebimento();
        $this->clientes ??= new ClienteAsaas($this->client);
    }

    public function execute(User $user, ?float $amount, ?string $documento): MercadoPagoPayment
    {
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
            'billingType' => 'UNDEFINED',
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

        // Sem QR o boleto/cartão pela página do Asaas ainda funcionam: falha aqui não derruba o depósito.
        try {
            $pix = $this->client->qrPix($id);
        } catch (\Throwable $e) {
            report($e);
            $pix = null;
        }

        $payment->update([
            'mp_payment_id' => $id,
            'status_detail' => (string) ($cobranca['status'] ?? 'PENDING'),
            'payload' => ['cobranca' => $cobranca, 'pix' => $pix],
        ]);

        return $payment->refresh();
    }
}
