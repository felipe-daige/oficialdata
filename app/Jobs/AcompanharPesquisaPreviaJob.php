<?php

namespace App\Jobs;

use App\Models\PesquisaPreviaPedido;
use App\Services\Rpa\PesquisaPreviaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Pergunta pelo pedido JÁ PAGO até a origem responder — em chamadas curtas, fora da trava da conta.
 *
 * 🔴 Existe pela vazão (2026-10-08): o robô pagava em segundos e seguia até 3 min DENTRO da trava
 * da conta esperando o ONR — ~20 pedidos/hora, e cada pedido em voo travava todos os outros. Agora o
 * `pagar` volta logo depois do débito (`rpa.onr.pagar_sem_esperar`) e este job faz a espera: cada
 * volta é uma sonda de 1 item (~1–2 s de robô) e, quando a origem responde, o download.
 *
 * A espera de tela (`ProcessarConsultaJob::aguardarEsperaCurta`) lê o PEDIDO no banco, então o
 * cliente recebe o resultado no mesmo tempo de antes. Passada a janela, quem assume é a entrega
 * tardia de sempre (`rpa:pesquisa-previa-entregar`), sobre o card em acompanhamento.
 *
 * Sem trava por conta de propósito: a sonda é leitura grátis, e esperar a vez da conta aqui
 * recriaria exatamente a fila que este job existe para desfazer. O robô serializa a chamada dele, e
 * `buscarResultado` tem trava própria por pedido.
 */
class AcompanharPesquisaPreviaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Leitura grátis, mas sem retry cego: a próxima volta é agendada pelo próprio job. */
    public int $tries = 1;

    public int $timeout = 600;

    /** Escada de intervalos: fina no começo, quando a origem costuma responder (61–186 s medidos). */
    private const INTERVALOS = [5, 5, 8, 8, 10, 10, 15];

    public function __construct(
        public int $pedidoId,
        public int $volta = 1,
    ) {}

    public static function intervaloSegundos(int $volta): int
    {
        return self::INTERVALOS[min(max($volta, 1), count(self::INTERVALOS)) - 1];
    }

    public static function agendar(int $pedidoId, int $volta = 1): void
    {
        self::dispatch($pedidoId, $volta)->onQueue('rpa')->delay(now()->addSeconds(self::intervaloSegundos($volta)));
    }

    public function handle(PesquisaPreviaService $servico): void
    {
        $pedido = PesquisaPreviaPedido::find($this->pedidoId);

        if ($pedido === null || $pedido->estado !== PesquisaPreviaPedido::PAGO || $pedido->pesquisa_slug === null) {
            return; // respondido, vazio, divergente ou apagado: nada a acompanhar
        }

        $janela = (int) config('rpa.onr.acompanhar_janela_segundos', 600);
        if ($pedido->pago_em !== null && $pedido->pago_em->lt(now()->subSeconds($janela))) {
            return; // a entrega tardia assume daqui
        }

        $pedido = $servico->buscarResultado($pedido);

        if ($pedido->estado === PesquisaPreviaPedido::PAGO) {
            self::agendar($pedido->id, $this->volta + 1);
        }
    }
}
