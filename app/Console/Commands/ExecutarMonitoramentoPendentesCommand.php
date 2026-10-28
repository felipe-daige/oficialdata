<?php

namespace App\Console\Commands;

use App\Actions\Monitoramento\DispararConsultaMonitoramento;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\SaldoService;
use App\Support\Monitoramento\MonitoramentoNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ExecutarMonitoramentoPendentesCommand extends Command
{
    protected $signature = 'monitoramento:executar-pendentes
        {--modo=frequencia : frequencia (varredura das 04:00) ou vencimento (renovação de certidão, horário comercial)}';

    protected $description = 'Dispara as consultas recorrentes de monitoramento contínuo vencidas e os retries de erro';

    /** @var array<int, int> user_id => nº de assinaturas adiadas pelo freio neste run */
    private array $adiadasPorUsuario = [];

    public function handle(
        DispararConsultaMonitoramento $disparar,
        SaldoService $saldoService,
        MonitoramentoNotifier $notifier,
        EntitlementService $entitlements,
        \App\Actions\Monitoramento\ExecutarRenovacao $renovar,
        \App\Support\Monitoramento\AgendaRenovacao $agenda,
    ): int {
        $this->adiadasPorUsuario = [];

        if ($this->option('modo') === MonitoramentoAssinatura::MODO_VENCIMENTO) {
            // Dia útil e horário comercial, sempre (pedido do Felipe, 2026-10-14). O agendador já
            // só chama de seg a sex 9h–17h; esta checagem é a dos feriados.
            if (! $agenda->expediente()->aberto(now())) {
                $this->info('Fora do expediente: a renovação fica para o próximo horário útil.');

                return self::SUCCESS;
            }

            foreach (MonitoramentoAssinatura::pendentesExecucao(MonitoramentoAssinatura::MODO_VENCIMENTO) as $assinatura) {
                // Uma renovação que estoura não pode derrubar a rodada: as outras certidões venceriam.
                try {
                    $resultado = $renovar->execute($assinatura);
                } catch (\Throwable $e) {
                    report($e);
                    $this->warn("Renovação #{$assinatura->id}: erro — {$e->getMessage()}");

                    continue;
                }
                $this->line("Renovação #{$assinatura->id}: {$resultado}");

                if ($resultado === \App\Actions\Monitoramento\ExecutarRenovacao::ADIADA_FREIO) {
                    $this->adiadasPorUsuario[$assinatura->user_id] = ($this->adiadasPorUsuario[$assinatura->user_id] ?? 0) + 1;
                }
                if ($resultado === \App\Actions\Monitoramento\ExecutarRenovacao::DISPARADA) {
                    $this->alertarConsumoAlto($notifier, $entitlements, $assinatura->user);
                }
            }

            $this->notificarFreio($notifier, $entitlements);

            return self::SUCCESS;
        }

        $this->executarVencidas($disparar, $saldoService, $notifier, $entitlements);
        $this->executarRetries($disparar, $saldoService, $notifier, $entitlements);
        $this->notificarFreio($notifier, $entitlements);

        return self::SUCCESS;
    }

    private function executarVencidas(
        DispararConsultaMonitoramento $disparar,
        SaldoService $saldoService,
        MonitoramentoNotifier $notifier,
        EntitlementService $entitlements,
    ): void {
        foreach (MonitoramentoAssinatura::pendentesExecucao() as $assinatura) {
            $custo = $assinatura->custoCiclo();

            // Freio §6.2 v2: ADIA (skip sem pausar) — a assinatura fica ativa e vencida;
            // cada run reavalia. Ciclo novo (consumo zera) ou cap maior => dispara sozinha.
            if ($entitlements->monitoramentoCapEstourado($assinatura->user, $custo)) {
                $this->adiadasPorUsuario[$assinatura->user_id] = ($this->adiadasPorUsuario[$assinatura->user_id] ?? 0) + 1;
                $this->line("Assinatura #{$assinatura->id} adiada — freio de consumo do ciclo.");

                continue;
            }

            if (! $saldoService->hasEnough($assinatura->user, $custo)) {
                $assinatura->pausar('saldo');
                $notifier->assinaturaPausadaSemSaldo($assinatura);
                $this->warn("Assinatura #{$assinatura->id} pausada — saldo insuficiente.");

                continue;
            }

            $disparar->execute($assinatura);
            $assinatura->agendarProximaExecucao();
            $this->info("Assinatura #{$assinatura->id} disparada.");

            $this->alertarConsumoAlto($notifier, $entitlements, $assinatura->user);
        }
    }

    private function executarRetries(
        DispararConsultaMonitoramento $disparar,
        SaldoService $saldoService,
        MonitoramentoNotifier $notifier,
        EntitlementService $entitlements,
    ): void {
        $elegiveis = MonitoramentoConsulta::query()
            ->where('tipo', 'assinatura')
            ->where('status', 'erro')
            ->where('executado_em', '<=', now()->subDay())
            ->whereIn('id', function ($q) {
                $q->selectRaw('MAX(id)')
                    ->from('monitoramento_consultas')
                    ->where('tipo', 'assinatura')
                    ->whereNotNull('assinatura_id')
                    ->groupBy('assinatura_id');
            })
            ->get();

        foreach ($elegiveis as $consultaErro) {
            $assinatura = $consultaErro->assinatura;

            // Renovação tem rede de segurança própria (próximo dia útil) e conta tentativas pela
            // certidão — ver ExecutarRenovacao. Retentá-la aqui cobraria fora do horário comercial.
            if (! $assinatura || ! $assinatura->isAtiva() || $assinatura->ehRenovacao()) {
                continue;
            }

            if ($consultaErro->retryCount() >= 3) {
                $assinatura->pausar('falhas');
                $notifier->assinaturaPausadaPorFalhas($assinatura);
                $this->warn("Assinatura #{$assinatura->id} pausada — 3 retries falhos.");

                continue;
            }

            $custo = $assinatura->custoCiclo();

            if ($entitlements->monitoramentoCapEstourado($assinatura->user, $custo)) {
                $this->adiadasPorUsuario[$assinatura->user_id] = ($this->adiadasPorUsuario[$assinatura->user_id] ?? 0) + 1;
                $this->line("Retry da assinatura #{$assinatura->id} adiado — freio de consumo do ciclo.");

                continue;
            }

            if (! $saldoService->hasEnough($assinatura->user, $custo)) {
                $assinatura->pausar('saldo');
                $notifier->assinaturaPausadaSemSaldo($assinatura);
                $this->warn("Assinatura #{$assinatura->id} pausada no retry — saldo insuficiente.");

                continue;
            }

            $disparar->execute($assinatura, $consultaErro);
            $this->info("Retry da assinatura #{$assinatura->id} disparado.");

            $this->alertarConsumoAlto($notifier, $entitlements, $assinatura->user);
        }
    }

    /** Aviso 1×/ciclo ao cruzar 80% do cap (só com cap > 0). */
    private function alertarConsumoAlto(
        MonitoramentoNotifier $notifier,
        EntitlementService $entitlements,
        User $user,
    ): void {
        $cap = $entitlements->consumptionCap($user);

        if ($cap <= 0) {
            return;
        }

        $consumo = $entitlements->consumoMonitoramentoNoCiclo($user);

        if ($consumo < $cap * 0.8) {
            return;
        }

        $ciclo = $entitlements->cicloInicioMonitoramento($user);

        if ($this->umaVezPorCiclo("monitor_consumo80:{$user->id}:{$ciclo->timestamp}", $entitlements, $user)) {
            $notifier->consumoProximoDoLimite($user, $consumo, $cap);
        }
    }

    /**
     * Consolida as adiadas do run e avisa cada usuário 1×/ciclo. Cobre os três pontos que adiam
     * (ciclo, retry e renovação): quem adia sem avisar degrada o serviço em silêncio.
     */
    private function notificarFreio(MonitoramentoNotifier $notifier, EntitlementService $entitlements): void
    {
        foreach ($this->adiadasPorUsuario as $userId => $adiadas) {
            $user = User::find($userId);

            if (! $user) {
                continue;
            }

            $ciclo = $entitlements->cicloInicioMonitoramento($user);

            $this->avisarConsumoAntesDeAdiar($notifier, $entitlements, $user, $ciclo);

            if ($this->umaVezPorCiclo("monitor_freio:{$userId}:{$ciclo->timestamp}", $entitlements, $user)) {
                $notifier->freioAtuou($user, $adiadas, $entitlements->fimCicloMonitoramento($user));
            }
        }
    }

    /**
     * Aviso de consumo próximo do limite SEM o piso de 80% de alertarConsumoAlto: um ciclo caro
     * pode ser adiado com o consumo ainda abaixo de 80%, e adiar sem ter avisado é o defeito.
     * Mesma chave 1×/ciclo do aviso de 80% — quem já foi avisado não recebe de novo.
     */
    private function avisarConsumoAntesDeAdiar(
        MonitoramentoNotifier $notifier,
        EntitlementService $entitlements,
        User $user,
        \Carbon\Carbon $ciclo,
    ): void {
        $cap = $entitlements->consumptionCap($user);

        if ($cap <= 0) {
            return;
        }

        if ($this->umaVezPorCiclo("monitor_consumo80:{$user->id}:{$ciclo->timestamp}", $entitlements, $user)) {
            $notifier->consumoProximoDoLimite($user, $entitlements->consumoMonitoramentoNoCiclo($user), $cap);
        }
    }

    /** Cache::add é atômico: true só na primeira vez da chave no ciclo. */
    private function umaVezPorCiclo(string $key, EntitlementService $entitlements, User $user): bool
    {
        $fim = $entitlements->fimCicloMonitoramento($user);

        // Âncora do ciclo pode estar >1 mês estagnada (assinatura sem grant recente):
        // fimCiclo já passou e o diff fica negativo. Cai no período nominal de 1 mês
        // pra manter a cadência 1×/ciclo em vez de reexpirar a cada run diário.
        $ttl = now()->lt($fim)
            ? (int) now()->diffInSeconds($fim, false)
            : 60 * 60 * 24 * 30;

        return Cache::add($key, true, max(60, $ttl));
    }
}
