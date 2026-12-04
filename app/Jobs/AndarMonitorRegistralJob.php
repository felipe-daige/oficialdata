<?php

namespace App\Jobs;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\MonitorRegistral;
use App\Services\Consultas\Cartorio\MonitorRegistralRobo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Passos do monitor registral no robô: `cotar` (R$ 0), `enviar` (o ato pago, uma vez por chave), `reconciliar`
 * (só lê a intenção) e `acompanhar` (listagem, R$ 0). `$tries = 1`: o passo pago nunca é repetido pela fila; quem
 * retoma é `onr:conferir-monitores`. Sem `WithoutOverlapping`, pelo mesmo motivo da pesquisa qualificada.
 */
class AndarMonitorRegistralJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 400;

    public function __construct(public int $pedidoId, public string $passo)
    {
        $this->onQueue('rpa');
    }

    public function handle(MonitorRegistralRobo $robo): void
    {
        $p = CertidaoPedido::where('tipo', MonitorRegistral::TIPO)->find($this->pedidoId);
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

    /** Cotação que estourou falha sem cobrar; envio fica para a reconciliação, que decide com prova. */
    public function failed(?\Throwable $e): void
    {
        $p = CertidaoPedido::where('tipo', MonitorRegistral::TIPO)->find($this->pedidoId);
        if ($p !== null && $this->passo === 'cotar') {
            app(MonitorRegistral::class)->falharCotacao($p, 'Não foi possível consultar o cartório agora. Nada foi cobrado; tente de novo.');
        }
    }
}
