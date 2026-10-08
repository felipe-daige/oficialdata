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

        $pares = $this->emEspera();

        $entregues = 0;
        $devolvidos = 0;

        foreach ($pares as [$pedido, $linha]) {
            $devolvida = $this->devolvida($linha);

            // Card já estornado: o resultado ainda é entregue se chegar, mas sem martelar a origem —
            // uma busca a cada `entrega_pos_devolucao_intervalo_minutos`, não a cada minuto.
            if ($devolvida && $pedido->conferido_em !== null
                && $pedido->conferido_em->gt(now()->subMinutes((int) config('rpa.onr.entrega_pos_devolucao_intervalo_minutos', 30)))) {
                continue;
            }

            // Pago e sem payload: busca o resultado. Leitura grátis — é o passo que faltava.
            if (in_array($pedido->estado, [PesquisaPreviaPedido::CRIADO, PesquisaPreviaPedido::PAGO], true)) {
                $pedido = $servico->buscarResultado($pedido);
            }

            if (in_array($pedido->estado, [PesquisaPreviaPedido::RESPONDIDO, PesquisaPreviaPedido::VAZIO], true)) {
                $this->entregar($pedido, $linha, aposDevolucao: $devolvida);
                $entregues++;

                continue;
            }

            // 🔴 Estorno uma vez só: card já devolvido segue esperando o resultado, nunca devolve de novo.
            if (! $devolvida && $this->venceu($pedido)) {
                $this->devolver($pedido, $linha, $saldo);
                $devolvidos++;
            }
        }

        $this->info("Entregues: {$entregues} · devolvidos: {$devolvidos} · avaliados: ".count($pares));

        return self::SUCCESS;
    }

    /**
     * Os pedidos com card esperando, partindo do CARD.
     *
     * 🔴 Até 2026-10-08 partia de `pesquisa_previa_pedidos` com `limit 25` por id, incluindo todo
     * pedido RESPONDIDO do histórico — que fica RESPONDIDO para sempre depois de entregue. Com mais
     * de 25 no histórico, pedido novo nunca entrava na varredura. Partir do card que espera é o que
     * escala: o conjunto é só o que está em aberto.
     *
     * @return list<array{0: PesquisaPreviaPedido, 1: ConsultaResultado}>
     */
    private function emEspera(): array
    {
        if ($this->option('pedido')) {
            $pedido = PesquisaPreviaPedido::find((int) $this->option('pedido'));
            $linha = $pedido ? $this->linhaEmEspera($pedido) : null;

            return $pedido && $linha ? [[$pedido, $linha]] : [];
        }

        $janela = max(1, (int) config('rpa.onr.entrega_pos_devolucao_dias', 7));

        $linhas = ConsultaResultado::query()
            ->where('created_at', '>=', now()->subDays($janela + 1))
            ->whereRaw("resultado_dados->'pesquisa_previa_bens'->>'pedido_id' IS NOT NULL")
            ->where(fn ($q) => $this->esperando($q, $janela))
            ->orderBy('id')
            ->limit((int) $this->option('limite'))
            ->get();

        $pedidos = PesquisaPreviaPedido::query()
            ->whereKey($linhas->map(fn (ConsultaResultado $l) => (int) $l->resultado_dados['pesquisa_previa_bens']['pedido_id'])->all())
            ->whereIn('estado', [
                PesquisaPreviaPedido::CRIADO,
                PesquisaPreviaPedido::PAGO,
                PesquisaPreviaPedido::RESPONDIDO,
                PesquisaPreviaPedido::VAZIO,
            ])
            ->get()
            ->keyBy('id');

        return $linhas
            ->map(fn (ConsultaResultado $l) => [$pedidos->get((int) $l->resultado_dados['pesquisa_previa_bens']['pedido_id']), $l])
            ->filter(fn (array $par) => $par[0] !== null)
            ->values()
            ->all();
    }

    /** Card em acompanhamento, ou estornado há menos de `$janela` dias (o resultado ainda vale entregar). */
    private function esperando($q, int $janela): void
    {
        $q->whereRaw("resultado_dados->'pesquisa_previa_bens'->>'status_consulta' = 'EM_EMISSAO'")
            ->orWhere(fn ($q) => $q
                ->whereRaw("resultado_dados->'pesquisa_previa_bens'->>'status_consulta' = 'INDISPONIVEL'")
                ->whereRaw("resultado_dados->'pesquisa_previa_bens'->>'devolvido_em' >= ?", [now()->subDays($janela)->toIso8601String()]));
    }

    private function devolvida(ConsultaResultado $linha): bool
    {
        return (($linha->resultado_dados['pesquisa_previa_bens'] ?? [])['devolvido_em'] ?? null) !== null;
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
            ->where(fn ($q) => $this->esperando($q, max(1, (int) config('rpa.onr.entrega_pos_devolucao_dias', 7))))
            ->first();
    }

    /** Resultado em mãos: o bloco de espera vira o bloco de verdade e o cliente é avisado. */
    private function entregar(PesquisaPreviaPedido $pedido, ConsultaResultado $linha, bool $aposDevolucao = false): void
    {
        $fonte = new PesquisaPreviaBensFonte;
        $bloco = $fonte->normalizar((array) ($pedido->resultado ?? []))[$fonte->chave()] ?? [];

        // Rastro do que a espera custou em relógio: o card passa a poder dizer que o resultado veio
        // depois, e não fingir que sempre esteve ali.
        $bloco['entregue_em'] = now()->toIso8601String();
        $bloco['identificadores'] = ['numero_pedido' => $pedido->protocolo];
        if ($aposDevolucao) {
            // Chegou depois do estorno: fica com o cliente sem custo, como a mensagem do estorno prometeu.
            $bloco['entregue_apos_devolucao'] = true;
            $bloco['devolvido_em'] = $linha->resultado_dados['pesquisa_previa_bens']['devolvido_em'] ?? null;
        }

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
        $this->avisarWebhook($linha);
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
            // Marca o estorno: é o que impede devolver duas vezes e mantém o card na varredura, para
            // o resultado ainda ser entregue se chegar (`emEspera`).
            'devolvido_em' => now()->toIso8601String(),
            'valor_devolvido' => $valor,
            // Sem culpar o ONR: no lote 889 ele respondeu, e quem não trouxe o resultado a tempo fomos nós.
            'mensagem' => 'O resultado do pedido '.$pedido->protocolo.' não foi entregue dentro do prazo. '
                .'O valor voltou integralmente para o seu saldo. O pedido segue registrado do nosso '
                .'lado: se a resposta chegar depois, ela aparece aqui sem custo.',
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
        $this->avisarWebhook($linha);
    }

    /** Pedido da API: o integrador fica sabendo pelo webhook, além do e-mail. Best-effort. */
    private function avisarWebhook(ConsultaResultado $linha): void
    {
        app(\App\Services\Api\WebhookApiService::class)->notificarConclusao($linha->lote);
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
