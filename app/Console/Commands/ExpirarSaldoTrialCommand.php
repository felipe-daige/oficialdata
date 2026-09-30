<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Console\Command;

class ExpirarSaldoTrialCommand extends Command
{
    protected $signature = 'trial:expirar-saldo';

    protected $description = 'Expira o saldo promocional remanescente de trials e bônus vencidos';

    public function handle(SaldoService $saldoService)
    {
        $expiredUsers = 0;
        $saldoExpirado = 0.0;

        // `now()` do PHP, nunca do SQL: as colunas são naive em UTC e o banco está em São Paulo.
        $agora = now();

        User::query()
            ->where('trial_credits_remaining', '>', 0)
            ->where(function ($q) use ($agora) {
                $q->where(fn ($t) => $t->where('trial_used', true)->whereNotNull('trial_expires_at')->where('trial_expires_at', '<=', $agora))
                    ->orWhere(fn ($b) => $b->whereNotNull('bonus_expira_em')->where('bonus_expira_em', '<=', $agora));
            })
            ->chunkById(100, function ($users) use ($saldoService, &$expiredUsers, &$saldoExpirado) {
                foreach ($users as $user) {
                    $expired = $saldoService->expireTrialBalance($user);

                    if ($expired > 0) {
                        $expiredUsers++;
                        $saldoExpirado += $expired;
                        $this->info("Usuário {$user->id}: saldo promocional expirado.");
                    }
                }
            });

        $this->newLine();
        $this->info("Usuários com saldo expirado: {$expiredUsers}");
        $this->info('Saldo expirado no total: '.\App\Support\Dinheiro::brl($saldoExpirado));

        return Command::SUCCESS;
    }
}
