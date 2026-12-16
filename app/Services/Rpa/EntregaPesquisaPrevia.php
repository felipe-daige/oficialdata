<?php

namespace App\Services\Rpa;

use App\Models\ConsultaResultado;
use App\Models\FranquiaConsumoRegistro;
use App\Models\PesquisaPreviaPedido;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\FranquiaCota;
use App\Services\SaldoService;
use App\Support\Consultas\EixoFranquia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Entrega tardia de UM pedido da Pesquisa Prévia: busca o resultado, entrega no card que espera ou,
 * vencido o prazo, devolve o dinheiro do cliente.
 *
 * Saiu do `rpa:pesquisa-previa-entregar` em 2026-10-08: lá rodava um pedido por vez, e um nó lento
 * (o `rpa-1` com a fila cheia) segurou a entrega de um pedido da PJ no `rpa-onr` por 15 min. Agora
 * cada pedido é um `EntregarPesquisaPreviaJob`, e o comando só distribui.
 */
class EntregaPesquisaPrevia
{
    public function __construct(
        private PesquisaPreviaService $servico,
        private SaldoService $saldo,
    ) {}

    /** @return 'entregue'|'devolvido'|'aguardando' */
    public function processar(PesquisaPreviaPedido $pedido, ConsultaResultado $linha): string
    {
        $devolvida = (($linha->resultado_dados['pesquisa_previa_bens'] ?? [])['devolvido_em'] ?? null) !== null;

        // Card que virou acompanhamento com o pedido ainda ESPERANDO A VEZ na fila da conta.
        if ($pedido->estado === PesquisaPreviaPedido::ENFILEIRADO) {
            if ($devolvida || ! $this->venceu($pedido)) {
                return 'aguardando';
            }

            // 🔴 Tira da fila ANTES de devolver: senão o job ainda pagaria o emolumento de um pedido
            // já devolvido. Se o job o pegou entre ler e gravar, ele segue pelo caminho normal.
            if (! $this->servico->desistir($pedido)) {
                return 'aguardando';
            }

            $this->devolver($pedido->refresh(), $linha, $this->saldo);

            return 'devolvido';
        }

        // Encerrado sem tocar o portal (duplicata, recusa): nada mais vai chegar. Devolve uma vez,
        // na hora, com o motivo.
        if ($pedido->estado === PesquisaPreviaPedido::FALHA && ! $pedido->tocouOPortal()) {
            if (! $devolvida) {
                $this->devolver($pedido, $linha, $this->saldo);

                return 'devolvido';
            }

            return 'aguardando';
        }

        // Pago e sem payload: busca o resultado. Leitura grátis — é o passo que faltava.
        if (in_array($pedido->estado, [PesquisaPreviaPedido::CRIADO, PesquisaPreviaPedido::PAGO], true)) {
            $pedido = $this->servico->buscarResultado($pedido);
        }

        if (in_array($pedido->estado, [PesquisaPreviaPedido::RESPONDIDO, PesquisaPreviaPedido::VAZIO], true)) {
            $this->entregar($pedido, $linha, aposDevolucao: $devolvida);

            return 'entregue';
        }

        // 🔴 Estorno uma vez só: card já devolvido segue esperando o resultado, nunca devolve de novo.
        if (! $devolvida && $this->venceu($pedido)) {
            $this->devolver($pedido, $linha, $this->saldo);

            return 'devolvido';
        }

        return 'aguardando';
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
        $valor = DB::transaction(function () use ($pedido, $linha, $saldo) {
            $fonte = 'pesquisa_previa_bens';
            $linha = ConsultaResultado::lockForUpdate()->findOrFail($linha->id);
            if (data_get($linha->resultado_dados, $fonte.'.devolvido_em') !== null) {
                return null;
            }

            $lote = $linha->lote;
            $valor = $this->valorCobrado($linha, $fonte);

            $this->gravarBloco($linha, $fonte, [
                'status' => 'Não entregue',
                'status_consulta' => 'INDISPONIVEL',
                'identificadores' => ['numero_pedido' => $pedido->protocolo],
                'pedido_id' => $pedido->id,
                // Marca o estorno: é o que impede devolver duas vezes e mantém o card na varredura, para
                // o resultado ainda ser entregue se chegar (`emEspera`).
                'devolvido_em' => now()->toIso8601String(),
                'valor_devolvido' => $valor,
                // Sem culpar o ONR: no lote 889 ele respondeu, e quem não trouxe o resultado a tempo fomos nós.
                // Sem protocolo, o pedido nunca chegou ao portal: nada virá depois, e o motivo é o dele.
                'mensagem' => $pedido->tocouOPortal()
                    ? 'O resultado do pedido '.$pedido->protocolo.' não foi entregue dentro do prazo. '
                        .'O valor voltou integralmente para o seu saldo. O pedido segue registrado do nosso '
                        .'lado: se a resposta chegar depois, ela aparece aqui sem custo.'
                    : \App\Services\Consultas\Providers\RpaOnrProvider::mensagemFalha(
                        ((array) ($pedido->erro ?? []))['codigo'] ?? null,
                    ),
            ]);

            if ($valor > 0 && $lote?->user !== null) {
                $saldo->add(
                    $lote->user,
                    $valor,
                    type: 'consulta_refund',
                    description: 'Estorno de R$ '.number_format($valor, 2, ',', '.')
                        .($pedido->tocouOPortal() ? ', Pesquisa Prévia sem resposta do ONR' : ', Pesquisa Prévia não feita')
                        ." no lote #{$lote->id}",
                    source: $lote,
                );
            }

            if ($lote !== null) {
                $alvo = $linha->cliente_id ? 'cliente:'.$linha->cliente_id : 'participante:'.$linha->participante_id;
                app(FranquiaCota::class)->estornarFontes(
                    FranquiaConsumoRegistro::query()->where('consulta_lote_id', $lote->id)
                        ->where('alvo_chave', $alvo)->where('eixo', EixoFranquia::LOCALIZACAO),
                    [$fonte],
                );
            }

            return $valor;
        });
        if ($valor === null) {
            return;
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
        // Esperando crédito nosso no ONR: o prazo é o da espera (24 h), não o de uma resposta atrasada.
        if (\App\Services\Consultas\Providers\RpaOnrProvider::esperandoCaixa($pedido)) {
            return \App\Services\Consultas\Cartorio\EsperaCaixaOnr::venceEmPrevia($pedido)->isPast();
        }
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
        // Mesma regra de `AvisoConsultaConcluidaService`: lote que é ETAPA de algo maior (um estado da
        // pesquisa nacional, uma parte do relatório, documento de parceiro) não manda e-mail próprio.
        // Com a fila virando acompanhamento (07/12/2026), uma nacional de 26 estados mandaria um
        // e-mail por estado.
        if (in_array($linha->lote?->origem, [
            \App\Models\ConsultaLote::ORIGEM_PREVIA_NACIONAL,
            \App\Models\ConsultaLote::ORIGEM_RELATORIO,
            \App\Models\ConsultaLote::ORIGEM_PARCEIRO,
        ], true)) {
            return;
        }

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
