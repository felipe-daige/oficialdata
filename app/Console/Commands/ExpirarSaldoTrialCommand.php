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

        // Crédito de campanha: balde e relógio próprios, bloco separado do trial.
        $campanhaUsuarios = 0;
        $campanhaExpirada = 0.0;
        // 🔴 Guarda permanente: a coluna chega por delta manual (a migration só vale para banco
        // novo). Ambiente que ainda não o recebeu quebraria aqui com 42703 toda noite.
        $temCampanha = \Illuminate\Support\Facades\Schema::hasColumn('users', 'credito_campanha_restante');
        if ($temCampanha) {
            User::query()
                ->where('credito_campanha_restante', '>', 0)
                ->whereNotNull('credito_campanha_expira_em')
                ->where('credito_campanha_expira_em', '<=', $agora)
                ->chunkById(100, function ($users) use ($saldoService, &$campanhaUsuarios, &$campanhaExpirada) {
                    foreach ($users as $user) {
                        $expirado = $saldoService->expirarCreditoCampanha($user);

                        if ($expirado > 0) {
                            $campanhaUsuarios++;
                            $campanhaExpirada += $expirado;
                            $this->info("Usuário {$user->id}: crédito de campanha expirado.");
                        }
                    }
                });
        }

        $this->newLine();
        $this->info("Usuários com crédito de campanha expirado: {$campanhaUsuarios}");
        $this->info('Crédito de campanha expirado no total: '.\App\Support\Dinheiro::brl($campanhaExpirada));
        $this->newLine();
        $this->info("Usuários com saldo expirado: {$expiredUsers}");
        $this->info('Saldo expirado no total: '.\App\Support\Dinheiro::brl($saldoExpirado));

        return Command::SUCCESS;
    }
}
