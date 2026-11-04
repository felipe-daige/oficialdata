<?php

namespace App\Console\Commands;

use App\Services\Rpa\AuditorFrota;
use Illuminate\Console\Command;

/**
 * Confere os seis invariantes do padrão de alocação da frota de RPA
 * (docs/plataforma/rpa/organizacao-da-frota.md §3), e é o "dente 2" daquela análise: o documento
 * existia, a frota divergiu dele em silêncio de qualquer forma.
 *
 * Exit 1 com qualquer FALHA; SEM PROVA não derruba o comando — é informação, não acusação, e a
 * diferença está em {@see AuditorFrota}. `--json` para consumo por máquina.
 *
 * ⚠️ Os invariantes de contêiner e de código dependem do inventário que o HOST grava
 * (`scripts/rpa/rpa-frota-inventario.sh`), porque o `app-1` não tem socket do Docker. Sem ele o
 * comando roda e diz, item por item, o que ficou sem prova.
 */
class RpaAuditarFrotaCommand extends Command
{
    protected $signature = 'rpa:auditar-frota {--json : Devolve o relatório cru} {--sem-prova : Lista também o que não pôde ser provado}';

    protected $description = 'Audita os invariantes da frota de RPA (perfil em volume, um dono por perfil, contêiner no compose, código no repositório)';

    public function handle(AuditorFrota $auditor): int
    {
        $r = $auditor->auditar();

        if ($this->option('json')) {
            $this->line((string) json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return $r['achados'] === [] ? self::SUCCESS : self::FAILURE;
        }

        foreach ($r['achados'] as $a) {
            $this->warn("regra {$a['regra']} · {$a['invariante']} · {$a['alvo']}");
            $this->line('    '.$a['detalhe']);
        }

        if ($this->option('sem-prova')) {
            foreach ($r['sem_prova'] as $a) {
                $this->comment("sem prova · {$a['invariante']} · {$a['alvo']}");
                $this->line('    '.$a['detalhe']);
            }
        }

        $semProva = $r['resumo']['sem_prova'] > 0
            ? " · {$r['resumo']['sem_prova']} invariante(s) sem prova".($this->option('sem-prova') ? '' : ' (`--sem-prova` detalha)')
            : '';

        if ($r['achados'] === []) {
            $this->info('Frota sem violação de invariante'.$semProva.'.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->error("{$r['resumo']['falhas']} violação(ões) de invariante".$semProva.'.');

        return self::FAILURE;
    }
}
