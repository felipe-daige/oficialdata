<?php

namespace App\Console\Commands;

use App\Models\AccountSubscription;
use Illuminate\Console\Command;

/**
 * Encerra as assinaturas canceladas pelo cliente quando o período pago termina (`cancela_em`).
 * Até lá elas ficam `ativa`, com a cobrança já removida do gateway. Termos de Uso, 2026-10-16.
 */
class EncerrarAssinaturasCanceladas extends Command
{
    protected $signature = 'assinatura:encerrar-canceladas';

    protected $description = 'Encerra as assinaturas canceladas cujo período pago terminou.';

    public function handle(): int
    {
        $total = AccountSubscription::query()
            ->where('status', AccountSubscription::STATUS_ATIVA)
            ->whereNotNull('cancela_em')
            ->where('cancela_em', '<=', now())
            ->update(['status' => AccountSubscription::STATUS_CANCELADA, 'proximo_grant_em' => null]);

        $this->info("Assinaturas encerradas: {$total}");

        return self::SUCCESS;
    }
}
