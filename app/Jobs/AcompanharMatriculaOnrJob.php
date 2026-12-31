<?php

namespace App\Jobs;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\MatriculaOnrPedidoService;
use App\Services\Consultas\Cartorio\ReconciliacaoMatriculaOnr;
use App\Services\Rpa\RpaClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;

/** Reconcilia só por leitura. Não há chamada de pedido/solver nem espera pelo cartório no nó. */
class AcompanharMatriculaOnrJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public function __construct(public int $pedidoId, public int $tentativa = 0) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('onr-vm-reconciliar:'.$this->pedidoId))->releaseAfter(30)->expireAfter(200)];
    }

    public function handle(RpaClient $rpa, MatriculaOnrPedidoService $service, ReconciliacaoMatriculaOnr $casamento): void
    {
        $p = CertidaoPedido::find($this->pedidoId);
        if (! $p || $p->estado === CertidaoPedido::FALHOU || ! isset($p->correlacao['vm_escopo'])) {
            return;
        }
        $protocolo = $p->correlacao['numero_pedido'] ?? null;
        if ($protocolo && ($p->correlacao['vm_custo_registrado'] ?? false)) {
            $service->ativar($p, $p->user_id, $p->consulta_lote_id, $protocolo);

            return;
        }
        $r = $rpa->riVmListagem($protocolo);
        if (in_array($r['estado'] ?? '', ['SUCESSO', 'VAZIO'], true)) {
            if (! $protocolo) {
                $protocolo = $casamento->resultadoNaLista((array) $p->alvo_contexto,
                    (array) ($r['pedidos'] ?? []), $p->solicitado_em)['protocolo'];
            }
            if ($protocolo) {
                $linha = collect($r['pedidos'] ?? [])->firstWhere('numero_pedido', $protocolo);
                $valor = (string) ($linha['valor'] ?? '');
                $emolumento = preg_match('/^(?:R\$\s*)?\d[\d.]*,\d{2}$/D', $valor)
                    ? (float) str_replace(',', '.', str_replace(['R$', ' ', '.'], '', $valor)) : null;
                $service->confirmar($p, $protocolo, $emolumento);
                $service->ativar($p->refresh(), $p->user_id, $p->consulta_lote_id, $protocolo);
                if ($p->refresh()->correlacao['vm_custo_registrado'] ?? false) {
                    return;
                }
            }
        }
        // Estado pago/protocolo nunca regride por ausência ou sessão caída.
        if ($this->tentativa < 24) {
            self::dispatch($p->id, $this->tentativa + 1)->onQueue($p->filaParceiro())->delay(now()->addMinutes($this->tentativa < 5 ? 2 : 30));
        } else {
            Log::error('Matrícula ONR exige reconciliação humana; ato nunca repetido', ['pedido_id' => $p->id, 'protocolo' => $protocolo]);
        }
    }
}
