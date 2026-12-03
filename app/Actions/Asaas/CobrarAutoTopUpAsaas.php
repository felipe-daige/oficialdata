<?php

namespace App\Actions\Asaas;

use App\Models\MercadoPagoPayment;
use App\Models\RecargaAutomatica;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\PrefixoReferencia;
use App\Support\Dinheiro;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Cobra uma recarga automática por saldo no Asaas pelo `creditCardToken` da 1ª recarga: cobrança
 * `CREDIT_CARD` sem CVV e sem dados do cartão. Medido no sandbox em 2026-10-16: `CONFIRMED` na própria
 * resposta (~1,4 s), sem `remoteIp`; o token só vale para o customer que o gerou.
 *
 * A resposta da criação já é a cobrança do Asaas, então o saldo entra aqui mesmo, pelo mesmo
 * {@see ProcessarDepositoAsaas} do webhook (idempotente: o webhook que chega depois não credita de
 * novo). Recusa vem como `400` e não cria cobrança; qualquer falha devolve a linha `rejected` SEM id
 * do Asaas, e o job pausa e avisa. Se a falha foi só de comunicação e a cobrança passou, o webhook a
 * acha pelo `externalReference` e credita.
 */
class CobrarAutoTopUpAsaas
{
    public function __construct(
        private ?AsaasClient $client = null,
        private ?ProcessarDepositoAsaas $deposito = null,
    ) {
        $this->client ??= AsaasClient::recebimento();
        $this->deposito ??= new ProcessarDepositoAsaas;
    }

    public function execute(RecargaAutomatica $recarga): MercadoPagoPayment
    {
        // O cartão da carteira manda; as colunas da própria linha são o espelho (e o legado de antes dela).
        $token = $recarga->cartaoSalvo?->estaAtivo() ? $recarga->cartaoSalvo->asaas_card_token : $recarga->asaas_card_token;
        $customer = $recarga->cartaoSalvo?->estaAtivo() ? $recarga->cartaoSalvo->asaas_customer_id : $recarga->asaas_customer_id;
        if (! $token || ! $customer) {
            throw new RuntimeException('Recarga por saldo sem cartão registrado no Asaas.');
        }

        $valor = round((float) $recarga->valor, 2);

        $payment = MercadoPagoPayment::create([
            'user_id' => $recarga->user_id,
            'gateway' => MercadoPagoPayment::GATEWAY_ASAAS,
            'tipo' => AplicarRecargaAsaas::TIPO_COBRANCA,
            'pacote' => $recarga->pacote,
            'status' => MercadoPagoPayment::STATUS_PENDING,
            'valor' => $valor,
            'creditos' => round((float) $recarga->creditos, 2),
            'idempotency_key' => (string) Str::uuid(),
        ]);

        try {
            $cobranca = $this->client->criarCobranca([
                'customer' => $customer,
                'billingType' => 'CREDIT_CARD',
                'value' => $valor,
                'dueDate' => Carbon::now('America/Sao_Paulo')->toDateString(),
                'description' => 'OficialData: recarga automática de '.Dinheiro::brl($valor),
                'externalReference' => PrefixoReferencia::com('deposito:'.$payment->id),
                'creditCardToken' => $token,
            ]);
        } catch (Throwable $e) {
            $motivo = $e instanceof RequestException
                ? (string) ($e->response->json('errors.0.description') ?: 'cobrança recusada')
                : 'falha de comunicação com o Asaas';
            if (! $e instanceof RequestException || $e->response->serverError()) {
                report($e);
            }
            $payment->update(['status' => MercadoPagoPayment::STATUS_REJECTED, 'status_detail' => mb_substr($motivo, 0, 255)]);
            $recarga->cartaoSalvo?->update(['ultimo_erro' => mb_substr($motivo, 0, 250), 'ultimo_erro_em' => now()]);

            return $payment->refresh();
        }

        if ((string) ($cobranca['id'] ?? '') === '') {
            $payment->update(['status' => MercadoPagoPayment::STATUS_REJECTED, 'status_detail' => 'cobrança não criada']);

            return $payment->refresh();
        }

        $payment->update(['mp_payment_id' => (string) $cobranca['id']]);

        try {
            $this->deposito->execute($cobranca);
        } catch (Throwable $e) {
            // A cobrança existe e o webhook vai aplicá-la; aqui só se perde o "na hora".
            Log::warning('Recarga Asaas: cobrança criada, aplicação adiada para o webhook', ['payment_id' => $payment->id, 'erro' => $e->getMessage()]);
        }

        return $payment->refresh();
    }
}
