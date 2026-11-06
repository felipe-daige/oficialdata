<?php

namespace App\Console\Commands;

use App\Models\Processo;
use App\Services\Djen\VarreduraNumeroDjen;
use Illuminate\Console\Command;

/**
 * Varre no DJEN, PELO NÚMERO, os processos monitorados — o acompanhamento de quem não tem fonte de
 * acervo nem OAB cadastrada.
 *
 * 🔴 Alvo padrão: processo MONITORADO e ATIVO cuja movimentação não vem de outro caminho. É grátis
 * (DJEN público), então o limite aqui é cadência da origem, não dinheiro: `--pausa` separa as
 * chamadas e `--limite` fecha a janela de execução.
 */
class DjenVarrerNumerosCommand extends Command
{
    protected $signature = 'djen:varrer-numeros
        {--tribunal= : filtra pelo segmento CNJ do tribunal (ex.: 8.08 para o TJES)}
        {--processo= : varre um número CNJ específico, monitorado ou não}
        {--dias= : janela em dias (padrão: desde a última verificação, ou 30 dias)}
        {--limite=200 : teto de processos nesta execução}
        {--pausa=1200 : pausa entre processos, em milissegundos}';

    protected $description = 'Acompanha processos monitorados pelo DJEN, por número (sem OAB, sem login, sem custo)';

    public function handle(VarreduraNumeroDjen $varredura): int
    {
        $dias = $this->option('dias') !== null ? (int) $this->option('dias') : null;
        $processos = $this->alvos();

        if ($processos->isEmpty()) {
            $this->info('Nenhum processo elegível.');

            return self::SUCCESS;
        }

        $novas = 0;
        $indisponiveis = 0;

        foreach ($processos as $processo) {
            $r = $varredura->varrer($processo, $dias);
            $novas += $r['novas'];
            $indisponiveis += $r['indisponivel'] ? 1 : 0;

            $this->line(sprintf('%s %s · %d publicações, %d novas%s',
                $r['indisponivel'] ? '⚠' : '✓', $processo->numero_cnj, $r['itens'], $r['novas'],
                $r['indisponivel'] ? ' (DJEN não respondeu)' : ''));

            usleep(max(0, (int) $this->option('pausa')) * 1000);
        }

        $this->info(sprintf('%d processos · %d movimentações novas · %d sem resposta do DJEN',
            $processos->count(), $novas, $indisponiveis));

        return $indisponiveis > 0 && $novas === 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return \Illuminate\Support\Collection<int, Processo> */
    private function alvos()
    {
        $q = Processo::query()->whereNull('excluido_em');

        if ($numero = preg_replace('/\D/', '', (string) $this->option('processo'))) {
            return $q->where('numero_cnj', $numero)->limit(1)->get();
        }

        $q->where('monitorado', true)->where('ativo', true);

        if ($tribunal = trim((string) $this->option('tribunal'))) {
            $q->where('tribunal', $tribunal);
        }

        // Mais antigo primeiro: quem está há mais tempo sem leitura é quem corre risco de prazo.
        return $q->orderByRaw('ultima_verificacao_em is null desc, ultima_verificacao_em asc')
            ->limit(max(1, (int) $this->option('limite')))->get();
    }
}
