<?php

namespace App\Console\Commands;

use App\Models\Processo;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\VarreduraProcessos;
use Illuminate\Console\Command;

/**
 * Varre os processos monitorados que venceram, cobrando R$ 0,60 por verificação.
 *
 * Roda no scheduler (hora em hora): a varredura é agendada para as 6h de cada dia, então rodar de
 * hora em hora só pega o que venceu, com folga para reprocessar se o worker cair.
 *
 * ⚠️ **Cobrança e varredura são a MESMA lista desde 2026-08-18.** Antes eram dois passes — um
 * cobrava o ciclo mensal de quem tinha `cobrado_ate` vencido (até 500 processos), outro varria quem
 * tinha `proxima_varredura_em` vencida E ciclo pago. Com o preço por varredura, cobrar quem não vai
 * ser consultado nesta rodada é debitar por serviço não prestado: agora cobra-se cada processo
 * imediatamente antes de consultá-lo, e só quem pagou entra na chamada.
 *
 * Spec: docs/produtos/monitoramento-processos/README.md
 */
class VarrerProcessosMonitoradosCommand extends Command
{
    protected $signature = 'monitoramento:varrer-processos
        {--limite=200 : teto de processos por execução}
        {--dry-run : mostra o que faria, sem consultar nem cobrar}';

    protected $description = 'Varre os processos monitorados vencidos, cobrando cada verificação';

    public function handle(
        VarreduraProcessos $varredura,
        CobrancaMonitoramento $cobranca,
    ): int {
        $vencidos = $this->vencidos();

        // A versão anterior debitava antes de chegar ao guard: `--dry-run` simulava a consulta,
        // mas cobrava de verdade.
        if ($this->option('dry-run')) {
            $this->mostrarDryRun($vencidos);

            return self::SUCCESS;
        }

        if ($vencidos->isEmpty()) {
            $this->info('Nenhum processo vencido.');

            return self::SUCCESS;
        }

        $aptos = $this->cobrar($vencidos, $cobranca);

        if ($aptos->isEmpty()) {
            $this->info(sprintf('%d processos vencidos, nenhum apto a consultar.', $vencidos->count()));

            return self::SUCCESS;
        }

        // Marca a origem no ledger de custo (2026-09-14). Sem isto a varredura grava com `origem`
        // nula e some da telemetria por conta — e é justamente ela que o medidor da tela precisa
        // separar do consumo de consulta.
        //
        // ⚠️ `accountId` fica de FORA de propósito: a varredura AGRUPA processos de contas
        // diferentes numa chamada só, então atribuir a chamada a uma conta seria inventar. A
        // franquia de monitoramento não depende disto — ela se conta em `processos`.
        $custo = app(\App\Services\Provedores\RegistroCustoProvedor::class);
        $custo->contexto('monitoramento');

        try {
            $r = $varredura->executar($aptos);
        } finally {
            // O registro é SINGLETON num processo longo: contexto que vaza atribui gasto ao
            // pedido errado, que é pior do que não atribuir.
            $custo->esquecerContexto();
        }

        $this->info(sprintf(
            '%d vencidos → %d cobrados → %d chamadas | %d movimentações novas | %d alertas',
            $vencidos->count(), $aptos->count(), $r['chamadas'], $r['movimentacoes_novas'], $r['notificadas'],
        ));

        // O agrupamento é a alavanca de margem — vale medir em produção, não só em teoria.
        if ($r['chamadas'] > 0) {
            $this->line(sprintf(
                'Economia do agrupamento: %d processos por chamada.',
                (int) round($aptos->count() / $r['chamadas']),
            ));
        }

        return self::SUCCESS;
    }

    /**
     * Cobra a verificação de cada vencido e devolve só quem pagou.
     *
     * A cobrança acontece IMEDIATAMENTE antes da consulta, e não num passe separado: é o que
     * garante que nenhum débito exista sem chamada ao tribunal do outro lado. Quem não pagou —
     * saldo curto, tribunal fora do ar, monitoramento desligado no meio — fica de fora da chamada,
     * e o próprio `cobrarProcesso` já reagendou a próxima tentativa.
     *
     * @param  \Illuminate\Support\Collection<int, Processo>  $vencidos
     * @return \Illuminate\Support\Collection<int, Processo>
     */
    private function cobrar($vencidos, CobrancaMonitoramento $cobranca)
    {
        return $vencidos->filter(function (Processo $processo) use ($cobranca): bool {
            $resultado = $cobranca->cobrarProcesso($processo);

            if ($resultado === CobrancaMonitoramento::SEM_SALDO) {
                $this->warn("Processo {$processo->numero_formatado} pausado — saldo insuficiente.");
            }

            if ($resultado === CobrancaMonitoramento::SEM_COBERTURA) {
                $this->warn("Processo {$processo->numero_formatado} sem cobrança — tribunal indisponível.");
            }

            return $resultado === CobrancaMonitoramento::COBRADO;
        })->values();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Processo> */
    private function vencidos()
    {
        return Processo::query()
            ->where('monitorado', true)
            ->whereNotNull('proxima_varredura_em')
            ->where('proxima_varredura_em', '<=', now())
            // Pausa por COBERTURA e por SALDO são as duas repescáveis: a primeira é reavaliada
            // sem chamar o provider (gate da fonte), a segunda pela própria cobrança, que tenta
            // debitar e re-pausa se ainda faltar. Ambas já vêm com `proxima_varredura_em` em D+1,
            // então repescar aqui é uma tentativa por dia, não um laço.
            //
            // ⚠️ Excluir 'saldo' desta lista prenderia o processo para sempre: até 2026-08-18 quem
            // o repescava era o passe de cobrança mensal, que varria a tabela inteira por
            // `cobrado_ate` e não olhava a pausa. Esse passe não existe mais.
            //
            // O closure não é estilo: `orWhereNull` solto aqui vazaria do grupo e o OR passaria a
            // valer contra a query INTEIRA — processo não monitorado e não vencido entraria na
            // varredura só por não ter motivo de pausa.
            ->where(fn ($q) => $q->whereNull('monitoramento_pausado_motivo')
                ->orWhereIn('monitoramento_pausado_motivo', ['cobertura', 'saldo']))
            ->with(['participante', 'cliente', 'user'])
            ->limit((int) $this->option('limite'))
            ->get();
    }

    /** @param  \Illuminate\Support\Collection<int, Processo>  $vencidos */
    private function mostrarDryRun($vencidos): void
    {
        if ($vencidos->isEmpty()) {
            $this->info('Nenhum processo vencido.');

            return;
        }

        $this->table(
            ['processo', 'tribunal', 'freq', 'venceu em'],
            $vencidos->map(fn (Processo $p) => [
                $p->numero_formatado, $p->tribunal, $p->frequencia_dias.'d',
                $p->proxima_varredura_em?->format('d/m H:i'),
            ])->all(),
        );
    }
}
