<?php

namespace App\Jobs;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CertidaoOnrPedidoService;
use App\Services\Consultas\Cartorio\ReconciliacaoCertidaoOnr;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;

/**
 * Acompanha o pedido próprio de certidão (F4) só por LEITURA: nunca pede de novo nem espera o cartório
 * no nó. Achou o protocolo (resposta do ato ou listagem do dia) → grava e ativa a conferência (F1).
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
        $p = CertidaoPedido::find($this->pedidoId);
        if (! $p || ! isset($p->correlacao['certidao_escopo']) || ($p->correlacao['certidao_fase'] ?? '') === 'recusado_sem_ato') {
            return;
        }
        $protocolo = $p->correlacao['numero_pedido'] ?? null;
        if (! $protocolo) {
            $candidatos = $casamento->candidatos($p);
            if (is_array($candidatos) && count($candidatos) === 1) {
                $protocolo = $candidatos[0];
                $service->confirmar($p, $protocolo, null);
                $service->avisar($p->refresh(), 'protocolado', 'achado pela listagem do dia');
            }
        }
        if ($protocolo) {
            $service->ativar($p->refresh(), $p->user_id, $p->consulta_lote_id, $protocolo);

            return;
        }
        // Estado pago nunca regride por ausência na listagem ou sessão caída.
        if ($this->tentativa < 24) {
            self::dispatch($p->id, $this->tentativa + 1)->delay(now()->addMinutes($this->tentativa < 5 ? 2 : 30));

            return;
        }
        Log::error('Certidão ONR exige reconciliação humana; ato nunca repetido', ['pedido_id' => $p->id]);
        $service->avisar($p, 'reconciliacao_humana');
    }
}
