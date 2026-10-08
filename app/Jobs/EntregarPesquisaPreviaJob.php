<?php

namespace App\Jobs;

use App\Models\ConsultaResultado;
use App\Models\PesquisaPreviaPedido;
use App\Services\Rpa\EntregaPesquisaPrevia;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Entrega tardia de UM pedido da Pesquisa Prévia (ver `EntregaPesquisaPrevia`).
 *
 * Um job por pedido para que um nó lento não segure os outros (2026-10-08: o `rpa-1` congestionado
 * travou por 15 min a entrega de um pedido da PJ no `rpa-onr`). Único por pedido enquanto a busca
 * pode durar: o comando despacha a cada minuto e não pode empilhar duplicatas.
 */
class EntregarPesquisaPreviaJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Leitura grátis, mas a entrega e o estorno mexem em dinheiro: nunca repetir às cegas. */
    public int $tries = 1;

    /** Teto do worker (`queue:work --timeout=600`); `rpa.onr.resultado_timeout` tem de caber aqui. */
    public int $timeout = 600;

    public int $uniqueFor;

    public function __construct(public int $pedidoId, public int $linhaId)
    {
        $this->uniqueFor = (int) config('rpa.onr.resultado_timeout', 540) + 300;
    }

    public function uniqueId(): string
    {
        return (string) $this->pedidoId;
    }

    public function handle(EntregaPesquisaPrevia $entrega): void
    {
        $pedido = PesquisaPreviaPedido::find($this->pedidoId);
        $linha = ConsultaResultado::find($this->linhaId);

        if ($pedido === null || $linha === null) {
            return;
        }

        $entrega->processar($pedido, $linha);
    }
}
