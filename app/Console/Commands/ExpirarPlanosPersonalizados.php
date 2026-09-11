<?php

namespace App\Console\Commands;

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use Illuminate\Console\Command;

class ExpirarPlanosPersonalizados extends Command
{
    protected $signature = 'assinatura:expirar-personalizados';

    protected $description = 'Encerra concessões personalizadas cujo prazo terminou.';

    public function handle(): int
    {
        $total = AccountSubscription::query()
            ->where('status', AccountSubscription::STATUS_ATIVA)
            ->whereHas('plan', fn ($q) => $q->where('codigo', SubscriptionPlan::CODIGO_PERSONALIZADO))
            ->whereRaw("(acordo_personalizado->>'termina_em')::timestamptz <= ?", [now()])
            ->update(['status' => AccountSubscription::STATUS_CANCELADA, 'proximo_grant_em' => null]);

        $this->info("Concessões encerradas: {$total}");

        return self::SUCCESS;
    }
}
