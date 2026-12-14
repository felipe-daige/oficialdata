<?php

namespace App\Jobs;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\CertidaoOnrPedidoService;
use App\Services\Consultas\Cartorio\EsperaCaixaOnr;
use App\Services\Consultas\Cartorio\MatriculaOnrPedidoService;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Provedores\RegistroCustoProvedor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Retoma um pedido de cartório pago que esperava crédito nosso no ONR ({@see EsperaCaixaOnr}).
 *
 * Crédito ainda curto: a espera segue (próxima tentativa em 15 min). Crédito de volta: o ato sai pelo
 * mesmo `executar()` do pedido na hora, e o protocolo entra na etapa 2 (`ativar`). Recusa sem ato ou
 * prazo vencido: o pedido falha e o valor volta ao cliente pelo estorno do pedido de 2 etapas.
 */
class RetomarPedidoOnrJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public const DEVOLUCAO = 'Não foi possível enviar o pedido ao cartório a tempo. O valor voltou integralmente para o seu saldo.';

    public const RECUSA = 'O pedido não pôde ser enviado ao cartório. O valor voltou integralmente para o seu saldo.';

    public function __construct(public int $pedidoId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('onr-retomar-caixa:'.$this->pedidoId))->dontRelease()->expireAfter(600)];
    }

    public function handle(EsperaCaixaOnr $espera, CaixaOnr $caixa, CertidaoPedidoService $pedidos): void
    {
        $p = CertidaoPedido::find($this->pedidoId);
        if (! $p || $p->estado === CertidaoPedido::FALHOU || ! EsperaCaixaOnr::aguardando($p)) {
            return;
        }
        if (($enviavel = EsperaCaixaOnr::enviavel($p)) !== null) {
            $this->retomarEnviavel($p, $enviavel, $espera, $caixa);

            return;
        }
        $servico = self::servico($p);
        if ($servico === null) {
            return;
        }
        $produto = (string) ($p->correlacao[EsperaCaixaOnr::CHAVE]['produto'] ?? $p->tipo);
        $emolumento = (float) ($p->alvo_contexto['preco']['emolumento'] ?? 0);

        if (now()->gte(EsperaCaixaOnr::venceEm($p))) {
            $espera->encerrar($p, 'vencida');
            $pedidos->devolverSemAto($p, self::DEVOLUCAO);
            $espera->avisarDevolvido($p);

            return;
        }
        // Leitura grátis primeiro: sem crédito, nem preparo nem captcha.
        if ($caixa->motivoSemCaixa($emolumento) !== null) {
            $espera->esperar($p, $produto, $emolumento);

            return;
        }

        $registro = app(RegistroCustoProvedor::class);
        $registro->contexto('consulta', $p->consulta_lote_id);
        try {
            $servico->executar($p);
        } finally {
            $registro->esquecerContexto();
        }
        $p->refresh();

        if (EsperaCaixaOnr::aguardando($p)) {
            return; // o portal recusou por saldo de novo: a mesma espera, com o prazo original
        }
        if ($p->estado === CertidaoPedido::FALHOU) {
            $motivo = (string) $p->erro;
            $pedidos->devolverSemAto($p, self::RECUSA);
            $espera->avisarDevolvido($p, 'o portal recusou na retomada ('.$motivo.')');

            return;
        }
        $protocolo = (string) ($p->correlacao['numero_pedido'] ?? '');
        if ($protocolo !== '') {
            $servico->ativar($p, $p->user_id, $p->consulta_lote_id, $protocolo);
        }
        // Sem protocolo: ato ambíguo, que a reconciliação do próprio serviço confere e ativa.
    }

    /**
     * Produto com envio (certidão por tipo, qualificada, monitor, e-Protocolo): o próprio `enviar()` confere
     * o caixa, faz o ato ou reabre a espera; vencida, devolve sem ato pelo serviço do produto.
     *
     * @param  array{estado: string, fase: string, robo: class-string, pedidos: class-string, valor: string, nome: string}  $e
     */
    private function retomarEnviavel(CertidaoPedido $p, array $e, EsperaCaixaOnr $espera, CaixaOnr $caixa): void
    {
        $valor = (float) data_get($p->alvo_contexto, $e['valor'], 0);
        if (now()->gte(EsperaCaixaOnr::venceEm($p))) {
            $espera->encerrar($p, 'vencida');
            if (app($e['pedidos'])->estornarSemAto($p, 'o crédito do ONR não cobriu a tempo')) {
                $espera->avisarDevolvido($p);
            }

            return;
        }
        if ($caixa->motivoSemCaixa($valor) !== null) {
            $espera->esperar($p, $e['nome'], $valor);

            return;
        }
        app($e['robo'])->enviar($p);
    }

    public static function servico(CertidaoPedido $p): MatriculaOnrPedidoService|CertidaoOnrPedidoService|null
    {
        return match (true) {
            $p->tipo === 'registradores_matricula' && isset($p->correlacao['vm_escopo']) => app(MatriculaOnrPedidoService::class),
            $p->tipo === CertidaoOnrPedidoService::TIPO && isset($p->correlacao['certidao_escopo']) => app(CertidaoOnrPedidoService::class),
            default => null,
        };
    }
}
