<?php

namespace App\Console\Commands;

use App\Models\ConsultaResultado;
use App\Models\PesquisaPreviaPedido;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Rpa\ComprovantePesquisaPreviaService;
use App\Services\Rpa\PesquisaPreviaService;
use App\Services\Rpa\RpaClient;
use App\Services\SaldoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * A ENTREGA TARDIA da Pesquisa Prévia — o outro lado da espera de tela.
 *
 * `FonteEsperaCurta` segura o cliente na tela de processamento por até 3 minutos. Quando a origem
 * passa disso, o card vira acompanhamento (`EM_EMISSAO`) e o lote fecha — com o cliente cobrado,
 * porque o emolumento JÁ saiu do nosso saldo no ONR. Alguém precisa terminar o serviço depois. É
 * este comando.
 *
 * 🔴 **Sem ele, o desfecho de "passou de 3 minutos" é o pior possível**: dinheiro cobrado, pedido
 * pago na origem, resultado existindo no portal e nenhuma linha do sistema olhando para ele. O card
 * ficaria "aguardando" para sempre.
 *
 * Três coisas acontecem aqui, nesta ordem:
 *
 * 1. **Buscar** (grátis) o resultado dos pedidos pagos — `buscarResultado` não tinha NENHUM
 *    chamador no código: um pedido que não respondesse dentro do poll do container nunca era lido
 *    de novo, porque `rpa:reconciliar` confere STATUS e não traz o payload.
 * 2. **Entregar**: projetar o resultado no bloco da fonte, dentro da linha de `consulta_resultados`
 *    que ficou em `EM_EMISSAO`, e avisar o cliente.
 * 3. **Devolver**: pedido protocolado que passou do prazo de devolução volta como `INDISPONIVEL` e
 *    o cliente é estornado. O emolumento perdido é NOSSO — é o risco do modelo de intermediação, e
 *    ficar com o dinheiro de quem não recebeu nada não é uma opção.
 *
 * 🔴 Só LÊ na origem. Nunca protocola, nunca paga — repetir qualquer um dos dois é pagar duas vezes.
 */
class RpaPesquisaPreviaEntregarCommand extends Command
{
    protected $signature = 'rpa:pesquisa-previa-entregar
                            {--limite=25 : quantos pedidos processar nesta passada}
                            {--pedido= : processa só este pedido (id)}';

    protected $description = 'Busca, entrega e (se vencer) estorna as Pesquisas Prévias que passaram da espera de tela';

    public function handle(RpaClient $rpa, PesquisaPreviaService $servico, SaldoService $saldo): int
    {
        if (! $rpa->configurado()) {
            $this->error('RPA_TOKEN ausente no .env.');

            return self::FAILURE;
        }

        $pedidos = PesquisaPreviaPedido::query()
            ->when($this->option('pedido'), fn ($q) => $q->whereKey((int) $this->option('pedido')))
            ->when(! $this->option('pedido'), fn ($q) => $q->whereIn('estado', [
                PesquisaPreviaPedido::CRIADO,
                PesquisaPreviaPedido::PAGO,
                PesquisaPreviaPedido::RESPONDIDO,
                PesquisaPreviaPedido::VAZIO,
            ]))
            ->orderBy('id')
            ->limit((int) $this->option('limite'))
            ->get();

        $entregues = 0;
        $devolvidos = 0;

        foreach ($pedidos as $pedido) {
            $linha = $this->linhaEmEspera($pedido);

            if ($linha === null) {
                continue; // nenhum card esperando por este pedido (smoke, teste, pedido avulso)
            }

            // Pago e sem payload: busca o resultado. Leitura grátis — é o passo que faltava.
            if (in_array($pedido->estado, [PesquisaPreviaPedido::CRIADO, PesquisaPreviaPedido::PAGO], true)) {
                $pedido = $servico->buscarResultado($pedido);
            }

            if (in_array($pedido->estado, [PesquisaPreviaPedido::RESPONDIDO, PesquisaPreviaPedido::VAZIO], true)) {
                $this->entregar($pedido, $linha);
                $entregues++;

                continue;
            }

            if ($this->venceu($pedido)) {
                $this->devolver($pedido, $linha, $saldo);
                $devolvidos++;
            }
        }

        $this->info("Entregues: {$entregues} · devolvidos: {$devolvidos} · avaliados: ".$pedidos->count());

        return self::SUCCESS;
    }

    /**
     * A linha de resultado que está esperando ESTE pedido.
     *
     * O casamento é pelo `pedido_id` gravado no bloco `EM_EMISSAO` — não pela referência do pedido,
     * que aponta para o ALVO (participante/cliente) e por isso casaria com todos os lotes já feitos
     * para a mesma pessoa.
     */
    private function linhaEmEspera(PesquisaPreviaPedido $pedido): ?ConsultaResultado
    {
        return ConsultaResultado::query()
            ->whereRaw(
                "resultado_dados->'pesquisa_previa_bens'->>'pedido_id' = ?",
                [(string) $pedido->id],
            )
            ->whereRaw("resultado_dados->'pesquisa_previa_bens'->>'status_consulta' = 'EM_EMISSAO'")
            ->first();
    }

    /** Resultado em mãos: o bloco de espera vira o bloco de verdade e o cliente é avisado. */
    private function entregar(PesquisaPreviaPedido $pedido, ConsultaResultado $linha): void
    {
        $fonte = new PesquisaPreviaBensFonte;
        $bloco = $fonte->normalizar((array) ($pedido->resultado ?? []))[$fonte->chave()] ?? [];

        // Rastro do que a espera custou em relógio: o card passa a poder dizer que o resultado veio
        // depois, e não fingir que sempre esteve ali.
        $bloco['entregue_em'] = now()->toIso8601String();
        $bloco['identificadores'] = ['numero_pedido' => $pedido->protocolo];

        // 🔴 O DOCUMENTO TAMBÉM É DA ENTREGA TARDIA. O caminho síncrono monta o comprovante inline;
        // aqui não montava nada, e quem esperou além da tela recebia o resultado no card sem peça
        // nenhuma — tendo pago o emolumento. Best-effort: falha aqui não desfaz a entrega.
        try {
            $bloco = array_merge($bloco, app(ComprovantePesquisaPreviaService::class)->garantir(
                $bloco,
                (int) $pedido->user_id,
                (int) $linha->consulta_lote_id,
                $linha->cliente_id !== null ? 'cliente' : 'participante',
                (int) ($linha->cliente_id ?? $linha->participante_id),
            ));
        } catch (\Throwable $e) {
            Log::warning('Falha ao montar comprovante da Pesquisa Prévia tardia', [
                'pedido' => $pedido->id, 'erro' => $e->getMessage(),
            ]);
        }

        $this->gravarBloco($linha, $fonte->chave(), $bloco);

        Log::info('Pesquisa Prévia entregue fora da espera de tela', [
            'pedido' => $pedido->id,
            'protocolo' => $pedido->protocolo,
            'resultado' => $linha->id,
            'lote' => $linha->consulta_lote_id,
        ]);

        $this->avisar($pedido, $linha, pronta: true, bloco: $bloco);
    }

    /**
     * Prazo estourado sem resposta: devolve o dinheiro do cliente. O emolumento é nosso prejuízo.
     */
    private function devolver(PesquisaPreviaPedido $pedido, ConsultaResultado $linha, SaldoService $saldo): void
    {
        $fonte = new PesquisaPreviaBensFonte;
        $lote = $linha->lote;
        $valor = $this->valorCobrado($linha, $fonte->chave());

        $this->gravarBloco($linha, $fonte->chave(), [
            'status' => 'Não entregue',
            'status_consulta' => 'INDISPONIVEL',
            'identificadores' => ['numero_pedido' => $pedido->protocolo],
            'pedido_id' => $pedido->id,
            'mensagem' => 'O ONR não devolveu o resultado do pedido '.$pedido->protocolo
                .' dentro do prazo. O valor voltou integralmente para o seu saldo. O pedido segue '
                .'registrado do nosso lado: se a resposta chegar depois, ela aparece aqui.',
        ]);

        if ($valor > 0 && $lote?->user !== null) {
            $saldo->add(
                $lote->user,
                $valor,
                type: 'consulta_refund',
                description: 'Estorno de R$ '.number_format($valor, 2, ',', '.')
                    ." — Pesquisa Prévia sem resposta do ONR no lote #{$lote->id}",
                source: $lote,
            );
        }

        Log::warning('Pesquisa Prévia vencida sem resposta: cliente estornado', [
            'pedido' => $pedido->id,
            'protocolo' => $pedido->protocolo,
            'resultado' => $linha->id,
            'estornado' => $valor,
        ]);

        $this->avisar($pedido, $linha, pronta: false);
    }

    /**
     * Quanto o cliente pagou por ESTA fonte neste lote. Sai do preço congelado no lote avulso; sem
     * ele, estorna-se zero em vez de chutar um valor — chute vira estorno errado nos dois sentidos.
     */
    private function valorCobrado(ConsultaResultado $linha, string $chave): float
    {
        $dados = (array) ($linha->resultado_dados ?? []);

        return round((float) ($dados[$chave]['preco_cobrado'] ?? 0), 2);
    }

    private function gravarBloco(ConsultaResultado $linha, string $chave, array $bloco): void
    {
        $dados = (array) ($linha->resultado_dados ?? []);
        $dados[$chave] = $bloco;
        $linha->resultado_dados = $dados;
        $linha->save();
    }

    /** Protocolado há mais tempo que o prazo de devolução configurado. */
    private function venceu(PesquisaPreviaPedido $pedido): bool
    {
        $prazo = max(1, (int) config('rpa.onr.prazo_devolucao_minutos', 60));
        $desde = $pedido->pago_em ?? $pedido->created_at;

        return $desde !== null && $desde->addMinutes($prazo)->isPast();
    }

    /**
     * Best-effort, como todo aviso da casa: falha aqui nunca derruba a entrega nem o estorno.
     *
     * `$bloco` é o desfecho já normalizado — é o que dá ao e-mail o RESULTADO (quantos imóveis, em
     * quantos cartórios) e o caminho do PDF para anexar. Só escalares/arrays viajam: o payload vai
     * serializado na fila.
     *
     * @param  array<string,mixed>  $bloco
     */
    private function avisar(PesquisaPreviaPedido $pedido, ConsultaResultado $linha, bool $pronta, array $bloco = []): void
    {
        try {
            // Quem pediu, não o dono da conta: num assento os dois são pessoas diferentes.
            \App\Support\Mail\DestinatarioConsulta::doLote($linha->consulta_lote_id, $pedido->user)
                ?->notify(new \App\Notifications\PesquisaPreviaProntaNotification(
                    $pedido->protocolo,
                    $pedido->documento,
                    $pedido->uf,
                    $linha->consulta_lote_id,
                    $pronta,
                    $bloco,
                    $linha->lote?->origem,
                ));
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar Pesquisa Prévia', [
                'pedido' => $pedido->id, 'erro' => $e->getMessage(),
            ]);
        }
    }
}
