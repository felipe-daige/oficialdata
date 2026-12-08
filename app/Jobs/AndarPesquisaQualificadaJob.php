<?php

namespace App\Jobs;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\PesquisaQualificadaRobo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Passos da pesquisa qualificada no robô: `cotar` (R$ 0), `enviar` (o ato pago, uma vez por chave) e
 * `reconciliar` (só lê a intenção durável). `$tries = 1`: o passo pago nunca é repetido pela fila; quem
 * protege contra a reentrega é a passagem de fase sob trava dentro do `PesquisaQualificadaRobo`.
 *
 * 🔴 Sem `WithoutOverlapping`: com uma tentativa só, o job liberado pela trava morre na volta sem rodar, e
 * a reconciliação parava calada (revisão de 01/12/2026). Quem retoma é `onr:conferir-qualificadas`.
 */
class AndarPesquisaQualificadaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** preparar (120) + captcha (90) + pedido (300), abaixo do `--timeout=600` do worker. */
    public int $timeout = 560;

    public function __construct(public int $pedidoId, public string $passo)
    {
        $this->onQueue('rpa');
    }

    public function handle(PesquisaQualificadaRobo $robo): void
    {
        $p = CertidaoPedido::find($this->pedidoId);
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

    /** Antes do envio, nada foi ao ONR e o valor volta; depois, só a reconciliação decide. */
    public function failed(?\Throwable $e): void
    {
        $p = CertidaoPedido::find($this->pedidoId);
        if ($p !== null) {
            app(PesquisaQualificadaRobo::class)->falhou($p, $this->passo, (string) $e?->getMessage());
        }
    }
}
