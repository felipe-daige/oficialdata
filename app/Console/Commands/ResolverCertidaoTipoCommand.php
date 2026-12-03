<?php

namespace App\Console\Commands;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido as Q;
use Illuminate\Console\Command;

/**
 * Saída da conferência humana das certidões por tipo, depois de olhar o RI Digital. Decisão explícita:
 * o protocolo que está lá, ou nada foi enviado (o valor volta). Nunca faz pedido.
 */
class ResolverCertidaoTipoCommand extends Command
{
    protected $signature = 'onr:resolver-certidao-tipo {pedido : id do pedido} {--protocolo= : protocolo achado no RI Digital} {--sem-ato : nada foi enviado, devolver o valor}';

    protected $description = 'Certidões por tipo: grava o protocolo achado ou devolve o valor de um pedido em conferência humana';

    public function handle(Q $pedidos): int
    {
        $protocolo = $this->option('protocolo');
        if (($protocolo !== null) === (bool) $this->option('sem-ato')) {
            $this->error('Diga o que foi achado no RI Digital: --protocolo=N ou --sem-ato.');

            return self::FAILURE;
        }
        $p = CertidaoPedido::whereIn('tipo', Q::tipos())->find($this->argument('pedido'));
        try {
            if ($p === null || ! $pedidos->resolverConferencia($p, $protocolo)) {
                $this->error('Pedido inexistente ou fora da conferência humana. Nada mudou.');

                return self::FAILURE;
            }
        } catch (\LogicException $e) {
            $this->error($e->getMessage().' Nada mudou.');

            return self::FAILURE;
        }
        $this->info('Pedido #'.$p->id.': '.Q::rotulo($p->fresh()).'.');

        return self::SUCCESS;
    }
}
