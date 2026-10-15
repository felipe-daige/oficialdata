<?php

namespace App\Support\Pagamentos;

use App\Services\Admin\ComercialParametroService;

/**
 * Qual gateway COBRA assinatura e depósito avulso: o parâmetro comercial `gateway_recebimento`
 * (banco, vira sem deploy) ou `services.asaas.assinatura` (env, legado da fase 1).
 *
 * Só decide a cobrança NOVA. Webhook e estorno seguem o gateway gravado em cada pagamento.
 */
final class GatewayRecebimento
{
    public static function asaas(): bool
    {
        return (bool) config('services.asaas.assinatura')
            || app(ComercialParametroService::class)->valor('gateway_recebimento') === 'asaas';
    }
}
