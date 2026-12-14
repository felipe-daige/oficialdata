<?php

namespace App\Actions\Asaas;

use App\Actions\Recarga\RegraRecargaSaldo;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\ClienteAsaas;
use App\Services\Asaas\PrefixoReferencia;
use App\Support\Dinheiro;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Liga (ou troca o cartão da) recarga automática por saldo no Asaas: abre a 1ª recarga como cobrança
 * `CREDIT_CARD`, paga pelo cliente na página do Asaas. O número do cartão nunca passa por nós.
 *
 * NADA muda na recarga aqui: a regra validada viaja no `payload.recarga` do depósito, e só quando a
 * cobrança é relida paga no cartão {@see AplicarRecargaAsaas} grava o `creditCardToken` e liga.
 * Fatura abandonada não desliga a recarga que já existia.
 *
 * Contrato: docs/provedores/asaas/recarga-automatica.md.
 */
class AtivarRecargaAsaas
{
    public function __construct(
        private ?AsaasClient $client = null,
        private ?ClienteAsaas $clientes = null,
        private RegraRecargaSaldo $regra = new RegraRecargaSaldo,
    ) {
        $this->client ??= AsaasClient::recebimento();
        $this->clientes ??= new ClienteAsaas($this->client);
    }

    public function execute(User $user, float $valorRecarga, float $limiteCreditos, ?string $documento = null): MercadoPagoPayment
    {
        $regra = $this->regra->validar($user, $valorRecarga, $limiteCreditos, cartaoAsaas: true);
        $cliente = $this->clientes->garantir($user, $documento);

        $payment = MercadoPagoPayment::create([
            'user_id' => $user->id,
            'gateway' => MercadoPagoPayment::GATEWAY_ASAAS,
            'tipo' => AplicarRecargaAsaas::TIPO_ATIVACAO,
            'pacote' => $regra['pacote'],
            'status' => MercadoPagoPayment::STATUS_PENDING,
            'valor' => $regra['valor'],
            'creditos' => $regra['creditos'],
            'idempotency_key' => (string) Str::uuid(),
            'payload' => ['recarga' => $regra],
        ]);

        try {
            $cobranca = $this->client->criarCobranca([
                'customer' => $cliente,
                // Só cartão: é dele que sai o token. Débito ainda aparece na página e credita o saldo,
                // mas não liga a recarga (não há token reutilizável).
                'billingType' => 'CREDIT_CARD',
                'value' => $regra['valor'],
                'dueDate' => Carbon::now('America/Sao_Paulo')->addDay()->toDateString(),
                'description' => 'OficialData: 1ª recarga automática '.Dinheiro::brl($regra['valor']),
                'externalReference' => PrefixoReferencia::com('deposito:'.$payment->id),
            ]);
        } catch (RequestException $e) {
            // Recusa do Asaas (400) vira a mensagem dele na tela, e não 500 com pagamento pendente órfão.
            $motivo = (string) ($e->response->json('errors.0.description') ?? 'O Asaas recusou a cobrança.');
            $payment->update(['status' => MercadoPagoPayment::STATUS_REJECTED, 'status_detail' => mb_substr($motivo, 0, 250)]);
            throw new RuntimeException($motivo);
        }

        $id = (string) ($cobranca['id'] ?? '');
        if ($id === '') {
            $payment->update(['status' => MercadoPagoPayment::STATUS_REJECTED, 'status_detail' => 'cobrança não criada']);
            throw new RuntimeException('O Asaas não criou a cobrança. Tente de novo em instantes.');
        }

        $payment->update([
            'mp_payment_id' => $id,
            'status_detail' => (string) ($cobranca['status'] ?? 'PENDING'),
            'payload' => ['recarga' => $regra, 'cobranca' => $cobranca],
        ]);

        return $payment->refresh();
    }
}
