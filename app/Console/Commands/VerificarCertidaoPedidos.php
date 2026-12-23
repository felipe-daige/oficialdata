<?php

namespace App\Console\Commands;

use App\Jobs\AcompanharCertidaoOnrJob;
use App\Jobs\VerificarCertidaoPedidoJob;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CertidaoOnrPedidoService;
use Illuminate\Console\Command;

/**
 * Sweep dos pedidos de certidão de 2 etapas cuja verificação venceu (docs/verticais/advocacia/
 * consultas-certidoes.md fase 4). Rede de segurança do follow-up: o VerificarCertidaoPedidoJob
 * contínuo é agendado por delay de 30 s, mas se o worker reiniciar (job atrasado perdido) ou o delay
 * passar, o scheduler garante que o pedido volte a ser conferido.
 */
class VerificarCertidaoPedidos extends Command
{
    protected $signature = 'certidoes:verificar-pedidos';

    protected $description = 'Reagenda a conferência (etapa 2) dos pedidos de certidão pendentes cuja verificação venceu';

    public function handle(): int
    {
        $pedidos = CertidaoPedido::vencidos()->with('lote:id,origem,resultado_resumo')->limit(200)->get();

        foreach ($pedidos as $pedido) {
            VerificarCertidaoPedidoJob::dispatch($pedido->id)->onQueue($pedido->filaParceiro());
        }

        // A intenção sem protocolo ainda não entra em ABERTOS. A agenda persistida recupera
        // jobs perdidos e contabilidade interrompida, sem repetir o ato pago.
        $intencoes = CertidaoPedido::where('tipo', CertidaoOnrPedidoService::TIPO)
            ->whereNotNull('correlacao->certidao_escopo')
            ->whereNotNull('correlacao->certidao_reconciliar_em')
            ->where('correlacao->certidao_reconciliar_em', '<=', now()->toIso8601String())
            ->with('lote:id,origem,resultado_resumo')->limit(200)->get();
        foreach ($intencoes as $intencao) {
            AcompanharCertidaoOnrJob::dispatch($intencao->id)->onQueue($intencao->filaParceiro());
        }

        $this->info("Pedidos de certidão reenfileirados: {$pedidos->count()}");

        return self::SUCCESS;
    }
}
