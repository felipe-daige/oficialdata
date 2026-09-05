<?php

namespace App\Jobs;

use App\Services\Consultas\Credito\FilaCreditoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Processa a fila represada de um provedor fora do request do admin.
 *
 * Por que job e não chamada direta do controller: `registradores/matric/pedido` mede **155,3 s por
 * pedido** no painel da InfoSimples. Uma fila de 10 pedidos são ~26 minutos — qualquer request web
 * morre muito antes, e o admin veria erro de timeout enquanto pedidos continuariam sendo
 * protocolados no servidor, cobrando emolumento sem que ninguém visse o resultado.
 *
 * `ShouldBeUnique` por provedor: dois cliques no botão não podem virar duas rodadas concorrentes.
 * A reserva por status já impede o pagamento em dobro, mas duas rodadas ainda desperdiçariam
 * chamadas paga disputando as mesmas linhas.
 */
class ProcessarFilaCreditoJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Uma tentativa: reexecutar sozinho após falha gastaria chamada paga sem instrução humana. */
    public int $tries = 1;

    /** Teto generoso: 50 pedidos × 155 s ainda cabe. */
    public int $timeout = 10800;

    public function __construct(public string $provedor) {}

    public function uniqueId(): string
    {
        return $this->provedor;
    }

    public function handle(FilaCreditoService $fila): void
    {
        $resumo = $fila->processar($this->provedor);

        Log::info('Fila de crédito processada', ['provedor' => $this->provedor] + $resumo);
    }
}
