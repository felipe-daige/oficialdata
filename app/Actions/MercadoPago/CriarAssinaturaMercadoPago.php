<?php

namespace App\Actions\MercadoPago;

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\MercadoPago\MercadoPagoClient;
use RuntimeException;

/**
 * Cria uma assinatura recorrente (preapproval) no Mercado Pago.
 *
 * Regra dura: preço e ciclo vêm do catálogo do backend (subscription_plans),
 * NUNCA do front — o front só envia o card_token coletado pelo Brick.
 */
class CriarAssinaturaMercadoPago
{
    public function __construct(private MercadoPagoClient $client = new MercadoPagoClient) {}

    public function execute(User $user, string $codigoPlano, string $ciclo, string $cardToken): AccountSubscription
    {
        $ciclo = $ciclo === 'anual' ? 'anual' : 'mensal';

        $plan = SubscriptionPlan::where('codigo', $codigoPlano)->where('is_active', true)->first();

        // Só o `free` (Gratuito) não é assinável. O tier de topo (`codigo=enterprise`, exibido
        // como Corporativo) deixou de ser "sob consulta" em 2026-08-17: tem preço de tabela
        // (R$ 3.000/mês) e assina self-service como qualquer outro — o ciclo ANUAL dele cai no
        // teto do MP logo abaixo e vai para o checkout assistido.
        if ($plan === null || in_array($plan->codigo, ['free', SubscriptionPlan::CODIGO_PERSONALIZADO], true)) {
            throw new RuntimeException('Plano não assinável.');
        }

        $planId = $plan->mpPlanId($ciclo);
        $centavos = $plan->precoCentavos($ciclo);

        // Teto do preapproval MP: acima disso a cobrança automática é recusada pelo provedor.
        // Esses casos vão pro checkout assistido (WhatsApp) — nunca self-service por cartão.
        $teto = (int) config('services.mercadopago.preapproval_teto_centavos', 400000);
        if ($centavos > $teto) {
            // A venda não morre aqui: vai para o checkout assistido no WhatsApp, e o link entra na
            // própria mensagem de erro — o front mostra esse texto direto ao usuário.
            throw new RuntimeException(
                'Valor acima do limite de cobrança automática do cartão. '
                .'Fechamos este ciclo pelo WhatsApp: '.config('support.comercial_whatsapp_url')
            );
        }

        if ($planId === null || $centavos <= 0) {
            throw new RuntimeException('Plano sem preapproval_plan sincronizado no Mercado Pago.');
        }

        // Persiste pendente ANTES de chamar o MP (external_reference + idempotência de estado).
        // updateOrCreate por user_id: a tabela tem UNIQUE(user_id) — reusa a linha ao
        // re-assinar depois de um cancelamento (não estoura violação de unique). Não zera
        // o saldo incluso já concedido (guardrail; o rollover cap apara na próxima concessão).
        $anterior = AccountSubscription::where('user_id', $user->id)->first();
        // Trocar só o ciclo mantém o valor legado contratado; outro plano inicia outro contrato.
        $mesmoContrato = $anterior?->subscription_plan_id === $plan->id
            && in_array($anterior?->status, [AccountSubscription::STATUS_ATIVA, AccountSubscription::STATUS_INADIMPLENTE, AccountSubscription::STATUS_PENDENTE], true);
        $saldoMensal = $mesmoContrato ? $anterior->saldoMensalDevido() : (float) $plan->creditos_inclusos;
        $sub = AccountSubscription::updateOrCreate(
            ['user_id' => $user->id],
            [
                'subscription_plan_id' => $plan->id,
                'saldo_mensal_contratado' => $saldoMensal,
                'status' => AccountSubscription::STATUS_PENDENTE,
                'ciclo' => $ciclo,
                'mp_preapproval_id' => null,
            ],
        );

        $resp = $this->client->criarPreapproval([
            'preapproval_plan_id' => $planId,
            'reason' => "OficialData {$plan->nome} ({$ciclo})",
            'payer_email' => $user->email,
            'card_token_id' => $cardToken,
            'auto_recurring' => [
                'frequency' => $ciclo === 'anual' ? 12 : 1,
                'frequency_type' => 'months',
                'transaction_amount' => round($centavos / 100, 2),
                'currency_id' => 'BRL',
            ],
            'back_url' => url('/app/planos'),
            'status' => 'authorized',
            'external_reference' => (string) $sub->id,
        ]);

        $mpId = $resp['id'] ?? null;

        if ($mpId === null) {
            $sub->update(['status' => AccountSubscription::STATUS_CANCELADA]);
            throw new RuntimeException('Mercado Pago não criou a assinatura: '.json_encode($resp));
        }

        $sub->update(['mp_preapproval_id' => (string) $mpId]);

        return $sub->fresh();
    }
}
