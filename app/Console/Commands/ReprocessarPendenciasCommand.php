<?php

namespace App\Console\Commands;

use App\Jobs\ReprocessarPendenciasParceiroJob;
use App\Models\ConsultaPendencia;
use App\Services\Consultas\Saude\PendenciaService;
use App\Services\Consultas\Saude\ReprocessarPendencias;
use Illuminate\Console\Command;

/**
 * Motor de reteste das consultas penduradas (docs/plataforma/camada-consultas/saude-fontes.md).
 *
 * Duas passadas por ciclo:
 *  1. SONDAS — uma única pendência por fonte com breaker aberto. É a única chamada que a origem
 *     morta recebe; se voltar `200`, o breaker fecha e as irmãs saem na passada normal do ciclo
 *     seguinte. Sem isso, 50 pendências numa fonte fora viravam 50 chamadas pagas por ciclo.
 *  2. NORMAIS — pendências de fontes saudáveis, cada uma na própria escada de backoff.
 *
 * O e-mail é AGRUPADO por lote: um kit com 3 fontes penduradas manda 1 e-mail listando as 3.
 */
class ReprocessarPendenciasCommand extends Command
{
    protected $signature = 'consultas:reprocessar-pendencias
                            {--limite=50 : Máximo de pendências normais por ciclo}';

    protected $description = 'Reprocessa consultas penduradas por indisponibilidade da origem';

    public function handle(
        PendenciaService $servico,
        ReprocessarPendencias $reteste,
    ): int {
        // Expiradas primeiro: quem estourou o teto tem de ser estornado mesmo que a fonte siga
        // fora (senão a sonda seguraria o dinheiro do cliente indefinidamente).
        $this->estornarExpiradas($servico);

        $resolvidas = collect();

        $parceiros = [];
        foreach ([true, false] as $sonda) {
            $lista = $sonda ? $servico->sondas() : $servico->paraReprocessar((int) $this->option('limite'));
            foreach ($lista as $pendencia) {
                $fila = $pendencia->tipo === ConsultaPendencia::TIPO_CONSULTA_CNPJ ? $pendencia->lote?->filaParceiro() : null;
                if ($fila !== null) {
                    $parceiros[$fila][$pendencia->referencia_id][$pendencia->id] = $sonda;

                    continue;
                }
                if ($reteste->processar($pendencia, $sonda)) {
                    $resolvidas->push($pendencia);
                }
            }
        }
        foreach ($parceiros as $fila => $lotes) {
            foreach ($lotes as $lote => $pendencias) {
                ReprocessarPendenciasParceiroJob::dispatch($lote, $pendencias)->onQueue($fila);
            }
        }

        $reteste->notificar($resolvidas);
        $this->info("Pendências resolvidas neste ciclo: {$resolvidas->count()}");

        return self::SUCCESS;
    }

    private function estornarExpiradas(PendenciaService $servico): void
    {
        foreach (ConsultaPendencia::expiradas()->get() as $pendencia) {
            $servico->estornar(
                $pendencia,
                'A origem não voltou dentro do prazo, o valor foi devolvido ao seu saldo.',
            );
            $this->warn("Expirada e estornada: #{$pendencia->id} ({$pendencia->fonte})");
        }
    }

    /** @return bool a pendência foi ENTREGUE neste ciclo? */
}
