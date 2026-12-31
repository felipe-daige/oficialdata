<?php

namespace App\Console\Commands;

use App\Jobs\EntregarPesquisaPreviaJob;
use App\Models\ConsultaResultado;
use App\Models\PesquisaPreviaPedido;
use App\Services\Rpa\RpaClient;
use Illuminate\Console\Command;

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

    public function handle(RpaClient $rpa): int
    {
        if (! $rpa->configurado()) {
            $this->error('RPA_TOKEN ausente no .env.');

            return self::FAILURE;
        }

        $pares = $this->emEspera();
        $despachados = 0;

        foreach ($pares as [$pedido, $linha]) {
            // Encerrado sem tocar o portal e já devolvido: nada mais vai chegar, nada a buscar.
            if ($pedido->estado === PesquisaPreviaPedido::FALHA && $this->devolvida($linha)) {
                continue;
            }

            // Card já estornado: o resultado ainda é entregue se chegar, mas sem martelar a origem —
            // uma busca a cada `entrega_pos_devolucao_intervalo_minutos`, não a cada minuto.
            if ($this->devolvida($linha) && $pedido->conferido_em !== null
                && $pedido->conferido_em->gt(now()->subMinutes((int) config('rpa.onr.entrega_pos_devolucao_intervalo_minutos', 30)))) {
                continue;
            }

            // Um job por pedido: um nó lento não segura os outros. Duplicata não nasce — o job é
            // único por pedido (`ShouldBeUnique`).
            EntregarPesquisaPreviaJob::dispatch($pedido->id, $linha->id)->onQueue($pedido->fila());
            $despachados++;
        }

        $this->info("Despachados: {$despachados} · avaliados: ".count($pares));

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
                // Card em acompanhamento com o pedido esperando a vez na fila da conta, ou encerrado
                // sem ir ao portal depois disso (duplicata): a entrega devolve no prazo / na hora.
                PesquisaPreviaPedido::ENFILEIRADO,
                PesquisaPreviaPedido::FALHA,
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
}
