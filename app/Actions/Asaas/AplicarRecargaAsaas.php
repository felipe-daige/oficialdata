<?php

namespace App\Actions\Asaas;

use App\Mail\RecargaAutomaticaPausada;
use App\Models\MercadoPagoPayment;
use App\Models\RecargaAutomatica;
use App\Models\User;
use App\Services\Pagamentos\CarteiraCartoes;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * O lado RECARGA de um depósito do Asaas, aplicado por {@see ProcessarDepositoAsaas} dentro da mesma
 * transação, depois do crédito.
 *
 * - `recarga_ativacao` (a 1ª recarga paga na fatura, {@see AtivarRecargaAsaas}): paga no cartão de
 *   crédito, grava o `creditCardToken` + customer e liga a recarga com a regra do pedido; substitui
 *   qualquer recarga anterior (inclusive a legada do Mercado Pago, só esquecida). Sem token (débito, ou
 *   tokenização não liberada), o saldo entra e a recarga NÃO liga — `payload.recarga_ativada` diz
 *   qual foi, para a tela.
 * - `auto_topup` (cobrança pelo token, {@see CobrarAutoTopUpAsaas}): paga solta a trava; vencida ou
 *   removida pausa e avisa.
 */
class AplicarRecargaAsaas
{
    public const TIPO_ATIVACAO = 'recarga_ativacao';

    public const TIPO_COBRANCA = 'auto_topup';

    public const TIPOS = [self::TIPO_ATIVACAO, self::TIPO_COBRANCA];

    /**
     * @param  array<string, mixed>  $cobranca
     * @return array{pausada?: User}
     */
    public function aplicar(MercadoPagoPayment $payment, array $cobranca, string $status, ?string $statusAnterior, bool $creditouAgora): array
    {
        return match ($payment->tipo) {
            self::TIPO_ATIVACAO => $creditouAgora ? $this->ativar($payment, $cobranca) : [],
            self::TIPO_COBRANCA => $this->cobranca($payment, $status, $statusAnterior, $creditouAgora),
            default => [],
        };
    }

    /** @param  array{pausada?: User}  $acoes */
    public function depoisDoCommit(array $acoes): void
    {
        if (isset($acoes['pausada'])) {
            Mail::to($acoes['pausada']->email)->queue(new RecargaAutomaticaPausada($acoes['pausada'], 'a cobrança no cartão não foi aceita'));
        }
    }

    /** @param  array<string, mixed>  $cobranca */
    private function ativar(MercadoPagoPayment $payment, array $cobranca): array
    {
        $token = (string) data_get($cobranca, 'creditCard.creditCardToken', '');
        $customer = (string) ($cobranca['customer'] ?? '');
        $regra = (array) data_get($payment->payload, 'recarga', []);

        if (($cobranca['billingType'] ?? null) !== 'CREDIT_CARD' || $token === '' || $customer === '' || ! isset($regra['limite'])) {
            $payment->payload = array_merge((array) $payment->payload, ['recarga_ativada' => false]);
            Log::warning('Recarga Asaas: 1ª recarga paga sem token de cartão de crédito; recarga não ligada', [
                'payment_id' => $payment->id, 'billing_type' => $cobranca['billingType'] ?? null,
            ]);

            return [];
        }

        // Trava a linha (se houver) antes de sobrescrever: dois webhooks da mesma fatura não ligam duas vezes.
        RecargaAutomatica::where('user_id', $payment->user_id)->lockForUpdate()->first();

        // O cartão já entrou na carteira (ProcessarDepositoAsaas registra antes de chamar aqui): a recarga
        // aponta para ele e espelha o token, que é o que a cobrança lê.
        $carteira = app(CarteiraCartoes::class);
        $cartao = $carteira->ativo((int) $payment->user_id);
        $espelho = $cartao !== null && $cartao->asaas_card_token === $token ? $carteira->espelho($cartao) : [
            'asaas_customer_id' => $customer,
            'asaas_card_token' => $token,
            'cartao_bandeira' => ($b = (string) data_get($cobranca, 'creditCard.creditCardBrand', '')) !== '' ? ucfirst(strtolower($b)) : null,
            'cartao_final' => ($f = (string) data_get($cobranca, 'creditCard.creditCardNumber', '')) !== '' ? substr($f, -4) : null,
            'cartao_validade' => null,
        ];

        RecargaAutomatica::updateOrCreate(['user_id' => $payment->user_id], $espelho + [
            'gatilho' => RecargaAutomatica::GATILHO_SALDO,
            'gateway' => RecargaAutomatica::GATEWAY_ASAAS,
            'limite_creditos' => (float) $regra['limite'],
            'pacote' => (string) ($regra['pacote'] ?? $payment->pacote),
            'creditos' => (float) ($regra['creditos'] ?? $payment->creditos),
            'valor' => (float) ($regra['valor'] ?? $payment->valor),
            'frequencia_meses' => null,
            'mp_preapproval_id' => null,
            'mp_customer_id' => null,
            'mp_card_id' => null,
            'cobranca_em_andamento' => false,
            'ultima_tentativa_em' => null,
            'status' => RecargaAutomatica::STATUS_ATIVA,
        ]);

        $payment->payload = array_merge((array) $payment->payload, ['recarga_ativada' => true]);

        return [];
    }

    private function cobranca(MercadoPagoPayment $payment, string $status, ?string $statusAnterior, bool $creditouAgora): array
    {
        $recarga = RecargaAutomatica::where('user_id', $payment->user_id)
            ->where('gatilho', RecargaAutomatica::GATILHO_SALDO)
            ->lockForUpdate()
            ->first();

        if ($recarga === null || $recarga->status === RecargaAutomatica::STATUS_CANCELADA) {
            return [];
        }

        if ($status === MercadoPagoPayment::STATUS_APPROVED) {
            $recarga->update(array_filter([
                'status' => RecargaAutomatica::STATUS_ATIVA,
                'cobranca_em_andamento' => false,
                'ultima_cobranca_em' => $creditouAgora ? now() : null,
            ], fn ($v) => $v !== null));

            return [];
        }

        // Cartão não cobra depois de vencer: a vencida (e a removida) é recusa, não espera.
        if (in_array($status, [MercadoPagoPayment::STATUS_OVERDUE, MercadoPagoPayment::STATUS_CANCELLED, MercadoPagoPayment::STATUS_REJECTED], true)) {
            $recarga->update(['status' => RecargaAutomatica::STATUS_INADIMPLENTE, 'cobranca_em_andamento' => false]);

            return $statusAnterior !== $status && $payment->user !== null ? ['pausada' => $payment->user] : [];
        }

        return [];
    }
}
