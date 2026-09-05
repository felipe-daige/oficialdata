<?php

namespace App\Console\Commands;

use App\Services\Rfb\SincronizacaoSocios;
use Illuminate\Console\Command;

/**
 * Carga mensal do quadro societário dos Dados Abertos do CNPJ.
 *
 * Roda no dia 15 porque a RFB publica entre os dias 9 e 12 (2026-07 saiu dia 12, 2026-08 saiu dia
 * 9 — datas do próprio WebDAV) e porque errar para mais custa nada: o dado é mensal, meio dia de
 * atraso não muda nada; começar antes da publicação gasta uma carga inteira para reimportar o mês
 * velho.
 *
 * Custos medidos nesta VPS em 2026-08-18, competência 2026-08:
 *   download    686 MB em 6 conexões   ~4 min
 *   COPY        28 M linhas            ~1 min
 *   índice                             ~2 min
 *   diff        dois anti-joins        medido no log da carga
 *
 * Spec: docs/produtos/busca-de-bens/estado-atual.md §11.4
 */
class RfbSincronizarSociosCommand extends Command
{
    protected $signature = 'rfb:socios-sync
        {--competencia= : AAAA-MM (padrão: a última que a RFB publicou)}
        {--shard=* : só estes shards (0..9) — para smoke, não para produção}
        {--forcar : refaz uma competência já publicada}';

    protected $description = 'Baixa e publica o quadro societário da RFB (dados abertos do CNPJ)';

    public function handle(SincronizacaoSocios $sincronizacao): int
    {
        $shards = array_map('intval', (array) $this->option('shard'));

        try {
            $r = $sincronizacao->executar(
                competencia: $this->option('competencia') ?: null,
                log: fn (string $m) => $this->line('  '.$m),
                forcar: (bool) $this->option('forcar'),
                shards: $shards === [] ? null : $shards,
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info(sprintf(
            'Competência %s publicada: %s linhas, %s arquivos, %s MB, %ss.',
            $r['competencia'],
            number_format($r['linhas'], 0, ',', '.'),
            $r['arquivos'],
            number_format($r['bytes'] / 1048576, 0, ',', '.'),
            $r['segundos'],
        ));

        if ($r['entradas'] === null) {
            $this->line('  Primeira carga: sem competência anterior, nenhum evento apurado.');
        } else {
            $this->line(sprintf(
                '  Movimento no mês: %s entradas, %s saídas.',
                number_format($r['entradas'], 0, ',', '.'),
                number_format((int) $r['saidas'], 0, ',', '.'),
            ));
        }

        return self::SUCCESS;
    }
}
