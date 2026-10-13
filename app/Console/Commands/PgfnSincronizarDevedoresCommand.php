<?php

namespace App\Console\Commands;

use App\Services\Pgfn\OrigemDadosAbertosPgfn;
use App\Services\Pgfn\SincronizacaoDevedoresPgfn;
use Illuminate\Console\Command;

/**
 * Carga trimestral da dívida ativa da União (dados abertos da PGFN) no banco `rfb`.
 *
 * Agendado TODO MÊS porque a PGFN não tem data fixa (a posição 06/2026 saiu em 23/07): quando o
 * trimestre mais novo já está publicado, o comando só avisa e sai com sucesso.
 *
 * Volume medido em 2026-09-25 (posição 06/2026): 1,44 GB de zips, 45,5 mi de inscrições no não
 * previdenciário. Spec: docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md §8.
 */
class PgfnSincronizarDevedoresCommand extends Command
{
    protected $signature = 'pgfn:devedores-sync
        {--trimestre= : pasta da origem, ex. 2026_trimestre_02 (padrão: a mais nova publicada)}
        {--sistema=* : só estes sistemas (SIDA, PREV, FGTS) — para smoke; carga parcial não gera diff}
        {--forcar : refaz um trimestre já publicado}';

    protected $description = 'Baixa e publica a dívida ativa da União (dados abertos trimestrais da PGFN)';

    public function handle(SincronizacaoDevedoresPgfn $sincronizacao, OrigemDadosAbertosPgfn $origem): int
    {
        $sistemas = array_map('strtoupper', (array) $this->option('sistema'));

        try {
            $trimestre = $this->option('trimestre') ?: $origem->ultimoTrimestre();

            if (! $this->option('forcar') && $trimestre !== null && $sincronizacao->publicado() === $trimestre) {
                $this->info("O trimestre {$trimestre} já está publicado — nada a fazer.");

                return self::SUCCESS;
            }

            $r = $sincronizacao->executar(
                trimestre: $trimestre,
                log: fn (string $m) => $this->line('  '.$m),
                forcar: (bool) $this->option('forcar'),
                sistemas: $sistemas === [] ? null : $sistemas,
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info(sprintf(
            '%s publicado: %s linhas (%s descartadas), %s arquivos, %s MB, %ss.',
            $r['trimestre'],
            number_format($r['linhas'], 0, ',', '.'),
            number_format($r['descartadas'], 0, ',', '.'),
            $r['arquivos'],
            number_format($r['bytes'] / 1048576, 0, ',', '.'),
            $r['segundos'],
        ));

        $this->line($r['entradas'] === null
            ? '  Sem diff (primeira carga ou carga parcial).'
            : sprintf('  Movimento: %s inscrições entraram, %s deixaram de constar.',
                number_format($r['entradas'], 0, ',', '.'), number_format((int) $r['saidas'], 0, ',', '.')));

        return self::SUCCESS;
    }
}
