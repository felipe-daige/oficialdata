<?php

namespace App\Console\Commands;

use App\Models\VigilanciaParte;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\VigilanciaPartes;
use Illuminate\Console\Command;

/**
 * Varre as vigilâncias de parte vencidas e cobra o ciclo mensal de cada uma.
 *
 * Roda de hora em hora pelo mesmo motivo da varredura de processos: a vigilância de cada parte é
 * agendada para o dia dela, então o tick horário só pega o que venceu e dá margem de recuperação
 * se o worker cair.
 *
 * Spec: docs/verticais/advocacia/feats/vigilancia-da-parte.md
 */
class VarrerVigilanciasParteCommand extends Command
{
    protected $signature = 'monitoramento:varrer-vigilancias
        {--limite=100 : teto de vigilâncias por execução}
        {--dry-run : mostra o que faria, sem consultar nem cobrar}';

    protected $description = 'Varre as vigilâncias de parte vencidas e cobra o ciclo mensal';

    public function handle(VigilanciaPartes $vigilancias, CobrancaMonitoramento $cobranca): int
    {
        // Feature desligada não varre nem cobra — nada de assinatura órfã rodando enquanto o preço
        // não está decidido.
        if (! $vigilancias->habilitada()) {
            $this->info('Vigilância de partes desabilitada (config).');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->mostrarDryRun($this->vencidas(exigirCicloPago: false));

            return self::SUCCESS;
        }

        $this->cobrarCiclos($cobranca);

        $vencidas = $this->vencidas(exigirCicloPago: true);

        if (\Illuminate\Support\Facades\Schema::hasColumn('vigilancias_parte', 'cobranca_por_verificacao')) {
            $porUso = $this->vencidas(exigirCicloPago: false)
                ->filter(fn (VigilanciaParte $v) => $v->cobranca_por_verificacao)
                ->take(max(0, (int) $this->option('limite') - $vencidas->count()))
                ->filter(fn (VigilanciaParte $v) => in_array(
                    $cobranca->cobrarVigilancia($v, reservarVarredura: true),
                    [CobrancaMonitoramento::COBRADO, CobrancaMonitoramento::VIGENTE], true,
                ))->map(fn (VigilanciaParte $v) => $v->fresh(['participante', 'cliente']));
            $vencidas = $vencidas->concat($porUso);
        }

        if ($vencidas->isEmpty()) {
            $this->info('Nenhuma vigilância vencida.');

            return self::SUCCESS;
        }

        $r = $vigilancias->executar($vencidas);

        $this->info(sprintf(
            '%d vigilâncias → %d chamadas | %d processos vistos | %d novos | %d alertas',
            $vencidas->count(), $r['chamadas'], $r['processos'], $r['novos'], $r['alertas'],
        ));

        return self::SUCCESS;
    }

    /** Ciclo mensal por parte vigiada. Mesmo padrão do monitoramento de processo. */
    private function cobrarCiclos(CobrancaMonitoramento $cobranca): void
    {
        $aCobrar = VigilanciaParte::query()
            ->where('status', VigilanciaParte::STATUS_ATIVA)
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('vigilancias_parte', 'cobranca_por_verificacao'),
                fn ($q) => $q->where('cobranca_por_verificacao', false))
            ->where(fn ($q) => $q->whereNull('cobrado_ate')->orWhere('cobrado_ate', '<=', now()))
            ->with(['user', 'participante', 'cliente'])
            ->limit(300)
            ->get();

        foreach ($aCobrar as $vigilancia) {
            $resultado = $cobranca->cobrarVigilancia($vigilancia);

            if ($resultado === CobrancaMonitoramento::SEM_SALDO) {
                $this->warn("Vigilância de {$vigilancia->nomeDaParte()} pausada — saldo insuficiente.");
            }

            if ($resultado === CobrancaMonitoramento::SEM_COBERTURA) {
                $this->warn("Vigilância de {$vigilancia->nomeDaParte()} sem cobrança — tribunal indisponível.");
            }

            if ($resultado === CobrancaMonitoramento::SEM_DOCUMENTO) {
                $this->warn("Vigilância de {$vigilancia->nomeDaParte()} pausada — documento com dígito verificador inválido.");
            }
        }
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, VigilanciaParte> */
    private function vencidas(bool $exigirCicloPago)
    {
        return VigilanciaParte::query()
            ->where('status', VigilanciaParte::STATUS_ATIVA)
            ->whereNotNull('proxima_varredura_em')
            ->where('proxima_varredura_em', '<=', now())
            ->where(fn ($q) => $q->whereNull('pausada_motivo')->orWhere('pausada_motivo', 'cobertura'))
            ->when($exigirCicloPago, function ($q) {
                $q->where('cobrado_ate', '>', now());
                if (\Illuminate\Support\Facades\Schema::hasColumn('vigilancias_parte', 'cobranca_por_verificacao')) {
                    $q->where('cobranca_por_verificacao', false);
                }
            })
            ->with(['participante', 'cliente'])
            ->limit((int) $this->option('limite'))
            ->get();
    }

    /** @param  \Illuminate\Support\Collection<int, VigilanciaParte>  $vencidas */
    private function mostrarDryRun($vencidas): void
    {
        if ($vencidas->isEmpty()) {
            $this->info('Nenhuma vigilância vencida.');

            return;
        }

        $this->table(
            ['parte', 'tribunal', 'grau', 'página', 'venceu em'],
            $vencidas->map(fn (VigilanciaParte $v) => [
                $v->nomeDaParte(), $v->tribunal, $v->grau.'º',
                $v->paginaDaVez(), $v->proxima_varredura_em?->format('d/m H:i'),
            ])->all(),
        );
    }
}
