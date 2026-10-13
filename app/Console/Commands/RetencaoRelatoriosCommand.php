<?php

namespace App\Console\Commands;

use App\Models\RelatorioPedido;
use App\Services\Relatorios\RetencaoRelatorio;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class RetencaoRelatoriosCommand extends Command
{
    protected $signature = 'relatorios:retencao {--registrar : Persiste os prazos calculados} {--excluir-vencidos : Exclui somente PDFs consolidados vencidos, preservando originais e registros financeiros}';

    protected $description = 'Simula, registra ou aplica a retenção dos PDFs dos relatórios';

    public function handle(RetencaoRelatorio $retencao): int
    {
        $totais = ['avaliados' => 0, 'sem_prazo' => 0, 'vencidos' => 0, 'com_prazo' => 0, 'excluidos' => 0];
        RelatorioPedido::where('status', RelatorioPedido::STATUS_PRONTO)->whereNotNull('arquivo_path')
            ->eachById(function ($pedido) use ($retencao, &$totais) {
                $dados = $this->option('registrar') || $this->option('excluir-vencidos') ? $retencao->registrar($pedido) : $retencao->avaliar($pedido);
                $totais['avaliados']++;
                if ($dados['expira_em'] === null) {
                    $totais['sem_prazo']++;
                } elseif (CarbonImmutable::parse($dados['expira_em'])->isPast()) {
                    $totais['vencidos']++;
                    if ($this->option('excluir-vencidos') && $retencao->expirar($pedido)) {
                        $totais['excluidos']++;
                    }
                } else {
                    $totais['com_prazo']++;
                }
            });
        $this->line(json_encode($totais, JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
