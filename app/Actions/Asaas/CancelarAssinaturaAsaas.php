<?php

namespace App\Actions\Asaas;

use App\Models\AccountSubscription;
use App\Models\User;
use App\Services\Asaas\AsaasClient;
use RuntimeException;

/**
 * Encerra a assinatura do Asaas: pela tela (remove lá e cancela aqui) ou pelo webhook, quando ela
 * foi removida ou inativada no painel do Asaas. NÃO apaga saldo nem dados — mesmo guardrail do
 * cancelamento no Mercado Pago.
 */
class CancelarAssinaturaAsaas
{
    public function __construct(private ?AsaasClient $client = null)
    {
        $this->client ??= AsaasClient::recebimento();
    }

    public function execute(User $user): AccountSubscription
    {
        $sub = AccountSubscription::where('user_id', $user->id)
            ->whereIn('status', [AccountSubscription::STATUS_ATIVA, AccountSubscription::STATUS_INADIMPLENTE])
            ->whereNotNull('asaas_subscription_id')
            ->first();

        if ($sub === null) {
            throw new RuntimeException('Nenhuma assinatura ativa para cancelar.');
        }

        // Removida lá, o Asaas apaga as cobranças pendentes: nada mais é cobrado. O plano segue até
        // o fim do período já pago.
        $this->client->removerAssinatura($sub->asaas_subscription_id);
        $sub->cancelarNoFimDoPeriodo();

        return $sub->fresh();
    }

    /**
     * Webhook `SUBSCRIPTION_DELETED`/`SUBSCRIPTION_INACTIVATED`: idempotente. O cancelamento pela
     * tela também dispara este evento: com o fim do período agendado, quem encerra é o agendamento.
     */
    public function registrarEncerramento(string $asaasSubscriptionId): ?AccountSubscription
    {
        $sub = AccountSubscription::where('asaas_subscription_id', $asaasSubscriptionId)->first();

        if ($sub !== null && $sub->status !== AccountSubscription::STATUS_CANCELADA && ! $sub->cancelamentoAgendado()) {
            $sub->update(['status' => AccountSubscription::STATUS_CANCELADA]);
        }

        return $sub;
    }
}
