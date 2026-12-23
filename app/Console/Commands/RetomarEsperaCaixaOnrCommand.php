<?php

namespace App\Console\Commands;

use App\Jobs\ProcessarPesquisaPreviaRpaJob;
use App\Jobs\RetomarPedidoOnrJob;
use App\Models\CertidaoPedido;
use App\Models\PesquisaPreviaPedido;
use App\Services\Consultas\Cartorio\EsperaCaixaOnr;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Pedidos de cartório pagos esperando crédito nosso no ONR ({@see EsperaCaixaOnr}): retoma os que
 * venceram a vez (a cada 15 min), devolve os que passaram do prazo e lembra o admin. Não paga nada
 * aqui: o ato só sai pelo job, com a autorização gravada pelo serviço do pedido.
 */
class RetomarEsperaCaixaOnrCommand extends Command
{
    protected $signature = 'onr:retomar-espera-caixa';

    protected $description = 'Cartório: retoma, devolve e avisa os pedidos pagos que esperam crédito no ONR';

    public function handle(EsperaCaixaOnr $espera): int
    {
        $espera->pendentes()->load('lote:id,origem,resultado_resumo')->each(function (CertidaoPedido $p) use ($espera) {
            if (RetomarPedidoOnrJob::servico($p) === null && EsperaCaixaOnr::enviavel($p) === null) {
                return;
            }
            $espera->lembrarSePerto($p);
            $proxima = $p->correlacao[EsperaCaixaOnr::CHAVE]['proxima_em'] ?? null;
            $vencida = now()->gte(EsperaCaixaOnr::venceEm($p));
            if ($vencida || $proxima === null || now()->gte(Carbon::parse($proxima))) {
                RetomarPedidoOnrJob::dispatch($p->id)->onQueue($p->filaParceiro());
            }
        });
        // Pesquisas prévias esperando crédito: o job delas se reagenda sozinho, mas é descartado quando
        // esbarra na trava da conta (`dontRelease`). Aqui: lembrete, prazo e redespacho de segurança.
        // Saldo ilegível (sessão do ONR caída) entra aqui para o prazo e o redespacho, sem lembrete de crédito.
        $espera->previasEsperando(comSaldoIlegivel: true)->each(function (PesquisaPreviaPedido $p) use ($espera) {
            if (($p->erro['codigo'] ?? null) === 'SEM_SALDO') {
                $espera->lembrarPreviaSePerto($p);
            }
            if (ProcessarPesquisaPreviaRpaJob::encerrarSeVencida($p)) {
                return;
            }
            if ($p->updated_at === null || $p->updated_at->lte(now()->subMinutes(EsperaCaixaOnr::RETENTAR_MINUTOS + 5))) {
                ProcessarPesquisaPreviaRpaJob::dispatch($p->id)->onQueue($p->fila());
            }
        });
        $espera->lembrarPeriodico();

        return self::SUCCESS;
    }
}
