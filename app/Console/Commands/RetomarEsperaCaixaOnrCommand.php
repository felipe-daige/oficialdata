<?php

namespace App\Console\Commands;

use App\Jobs\RetomarPedidoOnrJob;
use App\Models\CertidaoPedido;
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
        $espera->pendentes()->each(function (CertidaoPedido $p) use ($espera) {
            if (RetomarPedidoOnrJob::servico($p) === null && ! RetomarPedidoOnrJob::ehCertidaoPorTipo($p)) {
                return;
            }
            $espera->lembrarSePerto($p);
            $proxima = $p->correlacao[EsperaCaixaOnr::CHAVE]['proxima_em'] ?? null;
            $vencida = now()->gte(EsperaCaixaOnr::venceEm($p));
            if ($vencida || $proxima === null || now()->gte(Carbon::parse($proxima))) {
                RetomarPedidoOnrJob::dispatch($p->id);
            }
        });
        $espera->lembrarPeriodico();

        return self::SUCCESS;
    }
}
