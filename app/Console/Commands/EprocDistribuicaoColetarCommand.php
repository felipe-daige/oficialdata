<?php

namespace App\Console\Commands;

use App\Services\Consultas\Eproc\ColetorDistribuicaoEproc;
use App\Services\Monitoramento\RadarDistribuicaoService;
use App\Services\Monitoramento\VigilanciaPartes;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Coleta a Lista de Distribuição do eproc do TJSP (índice por nome de parte).
 *
 *   php artisan eproc:distribuicao-coletar                 # ontem: 1º grau (SP e EF) e 2º grau
 *   php artisan eproc:distribuicao-coletar --dia=2026-09-30 --grau=1
 *   php artisan eproc:distribuicao-coletar --dias=7        # retroativo: os últimos 7 dias
 *   php artisan eproc:distribuicao-coletar --hoje          # o dia corrente, ainda aberto
 *
 * Doc: docs/produtos/monitoramento-processos/eproc-distribuicao-tjsp.md
 */
class EprocDistribuicaoColetarCommand extends Command
{
    protected $signature = 'eproc:distribuicao-coletar {--dia= : AAAA-MM-DD (padrão: ontem)} {--dias=1 : quantos dias para trás, terminando no --dia} {--grau=* : 1 e/ou 2 (padrão: ambos; o 1º inclui a base EF)} {--hoje : a lista do dia corrente, ainda aberta (coletas ao longo do dia)}';

    protected $description = 'Coleta a lista de distribuição pública do eproc do TJSP para o índice por nome de parte';

    public function handle(ColetorDistribuicaoEproc $coletor, VigilanciaPartes $vigilancias): int
    {
        if (! (bool) config('consultas.providers.eproc_distribuicao.habilitado', false)) {
            $this->warn('Coleta desligada (EPROC_DISTRIBUICAO_TJSP_HABILITADO).');

            return self::SUCCESS;
        }

        $fim = $this->option('hoje') ? Carbon::today('America/Sao_Paulo') : ($this->option('dia') ? Carbon::parse((string) $this->option('dia'), 'America/Sao_Paulo') : Carbon::yesterday('America/Sao_Paulo'));
        $dias = max(1, (int) $this->option('dias'));
        $graus = array_values(array_intersect(array_map('intval', (array) $this->option('grau')) ?: [1, 2], [1, 2]));
        // A base EF (execução fiscal e Fazenda Pública) tem lista própria no 1º grau desde 2026-10-20.
        $listas = array_values(array_filter([[1, ''], [1, 'EF'], [2, '']], fn (array $l) => in_array($l[0], $graus, true)));
        $falhas = 0;

        for ($i = $dias - 1; $i >= 0; $i--) {
            $dia = $fim->copy()->subDays($i);

            foreach ($listas as [$grau, $base]) {
                // Uma lista que estoura não pode levar junto as outras bases, graus e dias.
                try {
                    $r = $coletor->coletar($dia, $grau, $base);
                } catch (\Throwable $e) {
                    report($e);
                    $r = ['status' => 'falha', 'grau' => $grau, 'base' => $base, 'dia' => $dia->toDateString(),
                        'linhas' => 0, 'partes' => 0, 'total_declarado' => null, 'mensagem' => $e->getMessage()];
                }
                $saiu = (int) ($r['fora_da_lista'] ?? 0);
                $this->line(sprintf('%s · %dº grau%s · %s · %d linhas · %d partes%s', $r['dia'], $grau, $base !== '' ? " ({$base})" : '', $r['status'], $r['linhas'], $r['partes'], ($saiu > 0 ? " · {$saiu} fora da lista" : '').($r['mensagem'] ? ' · '.$r['mensagem'] : '')));

                if ($r['status'] !== 'sucesso') {
                    $falhas++;
                    Log::warning('Coleta da distribuição eproc TJSP falhou', $r);
                }
            }
        }

        // O índice acabou de crescer: as vigilâncias do TJSP leem já, sem esperar a cadência delas.
        $novos = $vigilancias->varrerIndiceDistribuicao();
        $this->line("Vigilâncias do TJSP: {$novos} processo(s) novo(s) pelo nome, em conferência.");

        // Radar de distribuição: tema + região, sem parte. Falha aqui não derruba a coleta.
        try {
            $radar = app(RadarDistribuicaoService::class);
            $this->line('Radares de distribuição: '.$radar->varrer().' processo(s) novo(s).');
            $radar->opcoes(renovar: true);
        } catch (\Throwable $e) {
            report($e);
        }

        return $falhas === 0 ? self::SUCCESS : self::FAILURE;
    }
}
