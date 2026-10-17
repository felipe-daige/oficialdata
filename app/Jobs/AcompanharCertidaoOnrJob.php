<?php

namespace App\Jobs;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CertidaoOnrPedidoService;
use App\Services\Consultas\Cartorio\ReconciliacaoCertidaoOnr;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Acompanha o pedido próprio de certidão (F4) só por LEITURA: nunca pede de novo nem espera o cartório
 * no nó. Achou o protocolo na intenção durável da mesma chave → grava e ativa a conferência (F1).
 * Esgotadas as tentativas sem prova, pede reconciliação humana — o ato nunca é repetido.
 */
class AcompanharCertidaoOnrJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public function __construct(public int $pedidoId, public int $tentativa = 0) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('onr-certidao-reconciliar:'.$this->pedidoId))->releaseAfter(30)->expireAfter(200)];
    }

    public function handle(CertidaoOnrPedidoService $service, ReconciliacaoCertidaoOnr $casamento): void
    {
        $p = DB::transaction(function () {
            $pedido = CertidaoPedido::whereKey($this->pedidoId)->lockForUpdate()->first();
            if (! $pedido || ! isset($pedido->correlacao['certidao_escopo'])
                || ($pedido->correlacao['certidao_fase'] ?? '') === 'recusado_sem_ato'
                || ($pedido->correlacao['certidao_reconciliacao_humana'] ?? false)
                || (isset($pedido->correlacao['certidao_reconciliar_em'])
                    && now()->lt($pedido->correlacao['certidao_reconciliar_em']))) {
                return null;
            }
            $pedido->update(['correlacao' => array_replace($pedido->correlacao, [
                'certidao_reconciliar_em' => now()->addMinutes(5)->toIso8601String(),
            ])]);

            return $pedido;
        });
        if ($p === null) {
            return;
        }
        $tentativa = max($this->tentativa, (int) ($p->correlacao['certidao_reconciliacoes'] ?? 0));
        $protocolo = $p->correlacao['numero_pedido'] ?? null;
        if (! $protocolo) {
            $estado = $casamento->estadoConfirmado($p);
            if ($estado !== null) {
                $protocolo = $estado['protocolo'];
                $service->registrarEvidencia($p, $estado);
                $service->confirmar($p, $protocolo, $estado['emolumento_debitado'] ?? null);
                $service->avisar($p->refresh(), 'protocolado', 'recuperado pela intenção durável do mesmo ato');
            }
        }
        if ($protocolo) {
            $p->refresh();
            if (! ($p->correlacao['certidao_custo_registrado'] ?? false)
                || ! ($p->correlacao['certidao_registro_confirmado'] ?? false)) {
                $estado ??= $casamento->estadoConfirmado($p);
                if ($estado !== null) {
                    $service->registrarEvidencia($p, $estado);
                }
                $service->confirmar($p, $protocolo, $estado['emolumento_debitado'] ?? null);
            }
            $service->ativar($p->refresh(), $p->user_id, $p->consulta_lote_id, $protocolo);
            if (($p->refresh()->correlacao['certidao_custo_registrado'] ?? false)
                && ($p->correlacao['certidao_registro_confirmado'] ?? false)) {
                $p->update(['correlacao' => array_replace($p->correlacao, ['certidao_reconciliar_em' => null])]);

                return;
            }
        }
        // Estado pago nunca regride por ausência na listagem ou sessão caída.
        if ($tentativa < 24) {
            $p->refresh();
            $p->update(['correlacao' => array_replace($p->correlacao, [
                'certidao_reconciliacoes' => $tentativa + 1,
                'certidao_reconciliar_em' => now()->addMinutes($tentativa < 5 ? 2 : 30)->toIso8601String(),
            ])]);

            return;
        }
        $p->update(['correlacao' => array_replace($p->correlacao, [
            'certidao_reconciliacao_humana' => true, 'certidao_reconciliar_em' => null,
        ])]);
        Log::error('Certidão ONR exige reconciliação humana; ato nunca repetido', ['pedido_id' => $p->id]);
        $service->avisar($p, 'reconciliacao_humana');
    }
}
