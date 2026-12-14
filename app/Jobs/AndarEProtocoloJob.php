<?php

namespace App\Jobs;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\EProtocolo;
use App\Services\Consultas\Cartorio\EProtocoloRobo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Passos do e-Protocolo no robô: `cotar` (R$ 0), `enviar` (o ato pago, uma vez por chave), `reconciliar` (só lê a
 * intenção) e `acompanhar` (só lê a listagem do ONR depois do protocolo). `$tries = 1`: o passo pago nunca é repetido pela fila; quem retoma é `onr:conferir-eprotocolos`.
 */
class AndarEProtocoloJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** captcha (90) + pedido (380), abaixo do `--timeout=600` do worker. */
    public int $timeout = 560;

    public function __construct(public int $pedidoId, public string $passo)
    {
        $this->onQueue('rpa');
    }

    public function handle(EProtocoloRobo $robo): void
    {
        $p = CertidaoPedido::where('tipo', EProtocolo::TIPO)->find($this->pedidoId);
        if ($p === null) {
            return;
        }
        match ($this->passo) {
            'cotar' => $robo->cotar($p),
            'enviar' => $robo->enviar($p),
            'reconciliar' => $robo->reconciliar($p),
            'acompanhar' => $robo->acompanhar($p),
        };
    }

    public function failed(?\Throwable $e): void
    {
        $p = CertidaoPedido::where('tipo', EProtocolo::TIPO)->find($this->pedidoId);
        if ($p !== null && $this->passo === 'cotar') {
            app(EProtocolo::class)->falharCotacao($p, 'Não foi possível preparar o título no ONR agora. Nada foi cobrado; a equipe foi avisada.');
        }
    }
}
