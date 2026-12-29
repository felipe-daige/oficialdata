<?php

namespace App\Console\Commands;

use App\Services\ListasPublicas\SincronizacaoListasPublicas;
use Illuminate\Console\Command;

/**
 * Carga das listas públicas no banco `rfb`: OFAC (SDN), ONU (consolidada), ICIJ Offshore Leaks, o
 * cadastro de empregadores do MTE, a PEP da CGU e as sanções da União Europeia e do Reino Unido. Sem
 * argumento, carrega as sete. Arquivo igual ao publicado não recarrega (hash no ledger), então rodar
 * todo dia custa só o download.
 *
 * Spec: docs/plataforma/camada-consultas/listas-publicas.md
 */
class ListasPublicasSincronizarCommand extends Command
{
    protected $signature = 'listas:sync
        {lista?* : ofac, onu, icij, mte_escravo, pep, ue, uk (padrão: as sete)}
        {--forcar : recarrega mesmo com o arquivo igual ao publicado ou, na PEP, com mês mais antigo}';

    protected $description = 'Baixa e publica as listas públicas (OFAC, ONU, ICIJ, lista suja do MTE, PEP, União Europeia e Reino Unido) no banco rfb';

    public function handle(SincronizacaoListasPublicas $sincronizacao): int
    {
        $listas = (array) $this->argument('lista') ?: array_keys(SincronizacaoListasPublicas::IMPORTADORES);
        $falhou = false;

        foreach ($listas as $lista) {
            try {
                $r = $sincronizacao->executar(
                    $lista,
                    fn (string $m) => $this->line('  '.$m),
                    (bool) $this->option('forcar'),
                );
            } catch (\Throwable $e) {
                $this->error("{$lista}: ".$e->getMessage());
                $falhou = true;

                continue;
            }

            if (! empty($r['sem_mudanca'])) {
                $this->info("{$lista}: sem mudança (versão {$r['versao']}).");

                continue;
            }

            $this->info(sprintf('%s: %s linhas, versão %s, %s s.', $lista, number_format($r['linhas'], 0, ',', '.'), $r['versao'], $r['segundos']));
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}
