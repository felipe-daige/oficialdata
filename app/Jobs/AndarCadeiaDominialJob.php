<?php

namespace App\Jobs;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CadeiaDominialRobo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Passos SEM custo da cadeia dominial: `pedir` (R$ 0) e `carrinho` (lê o orçamento). */
class AndarCadeiaDominialJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 360;

    public function __construct(public int $pedidoId, public string $acao)
    {
        $this->onQueue('rpa');
    }

    public function handle(CadeiaDominialRobo $robo): void
    {
        $p = CertidaoPedido::find($this->pedidoId);
        if ($p === null) {
            return;
        }
        match ($this->acao) {
            'pedir' => $robo->pedir($p),
            'carrinho' => $robo->conferirCarrinho($p),
        };
    }
}
