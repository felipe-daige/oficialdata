<?php

namespace App\Console\Commands;

use App\Models\RelatorioPedido;
use App\Services\Relatorios\ReconciliacaoRelatorioImovel;
use Illuminate\Console\Command;

class ReconciliarRelatoriosCartorioCommand extends Command
{
    protected $signature = 'relatorios:reconciliar-cartorio';

    protected $description = 'Concilia estornos e documentos tardios de relatórios com evidências locais, sem chamada externa';

    public function handle(ReconciliacaoRelatorioImovel $reconciliacao): int
    {
        $contagem = [];
        RelatorioPedido::where('tipo', 'imovel')->where('status', RelatorioPedido::STATUS_FALHOU)
            ->whereNotNull('composicao->estorno_reconciliacao')
            ->where(fn ($q) => $q->whereNull('composicao->cartorio_reconciliado_em')
                ->orWhere(fn ($w) => $w->whereNotNull('estornado_em')->whereNull('composicao->documento_tardio')))
            ->eachById(function ($pedido) use ($reconciliacao, &$contagem) {
                $estado = $reconciliacao->reconciliar($pedido);
                $contagem[$estado] = ($contagem[$estado] ?? 0) + 1;
            });
        $this->line(json_encode($contagem, JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
