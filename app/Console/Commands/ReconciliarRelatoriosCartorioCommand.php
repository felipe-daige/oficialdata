<?php

namespace App\Console\Commands;

use App\Models\RelatorioPedido;
use App\Services\Relatorios\ExecutarFiadorLocacao;
use App\Services\Relatorios\ReconciliacaoRelatorioImovel;
use Illuminate\Console\Command;

class ReconciliarRelatoriosCartorioCommand extends Command
{
    protected $signature = 'relatorios:reconciliar-cartorio';

    protected $description = 'Concilia estornos e documentos tardios de relatórios com evidências locais, sem chamada externa';

    public function handle(ReconciliacaoRelatorioImovel $reconciliacao, ExecutarFiadorLocacao $fiador): int
    {
        $contagem = [];
        // R2 e R4 com fiador que falharam com o emolumento em conferência.
        RelatorioPedido::whereIn('tipo', ['imovel', 'inquilino'])->where('status', RelatorioPedido::STATUS_FALHOU)
            ->whereNotNull('composicao->estorno_reconciliacao')
            ->where(fn ($q) => $q->whereNull('composicao->cartorio_reconciliado_em')
                ->orWhere(fn ($w) => $w->whereNotNull('estornado_em')->whereNull('composicao->documento_tardio')))
            ->eachById(function ($pedido) use ($reconciliacao, &$contagem) {
                $estado = $reconciliacao->reconciliar($pedido);
                $contagem[$estado] = ($contagem[$estado] ?? 0) + 1;
            });
        // R4 entregue com a matrícula do fiador em conferência.
        RelatorioPedido::where('tipo', 'inquilino')->where('status', RelatorioPedido::STATUS_PRONTO)
            ->where('composicao->fiador->estado', ExecutarFiadorLocacao::ESTADO_CONFERENCIA)
            ->whereNull('composicao->fiador->reconciliado_em')
            ->eachById(function ($pedido) use ($fiador, &$contagem) {
                $estado = $fiador->reconciliar($pedido);
                $contagem[$estado] = ($contagem[$estado] ?? 0) + 1;
            });
        $this->line(json_encode($contagem, JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
