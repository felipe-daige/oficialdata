<?php

namespace App\Jobs;

use App\Models\ConsultaResultado;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Rpa\RpaClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Imprime o comprovante OFICIAL da Pesquisa Prévia fora do caminho crítico.
 *
 * 🔴 Por que não fica no `ProcessarConsultaJob`: a impressão custa ~10 s (medido no lote 351) e
 * prende o worker COM O CLIENTE PARADO na tela de processamento. Os números da origem, que são o
 * que o card e o comprovante sintético precisam, já foram lidos inline em ~1 s — então o resultado
 * aparece completo e o PDF da origem chega segundos depois, no mesmo card.
 *
 * 🔴 Não custa dinheiro: o pedido já foi pago e respondido, isto é leitura e impressão de tela.
 * Por isso `tries = 2` é seguro aqui — ao contrário de tudo que protocola, onde retry é bug de
 * dinheiro. A segunda tentativa existe porque a tela do ONR depende de sessão viva e de uma origem
 * que pendura de forma intermitente.
 *
 * 🔴 NUNCA sobrescreve um comprovante que não seja o sintético: se a adoção falhar, o cliente
 * continua com o documento que já tinha. Perder o oficial é ruim; ficar sem nenhum é pior.
 */
class ImprimirComprovantePesquisaPreviaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 180;

    /** Respiro entre tentativas: a pendura do ONR é uma janela, não um sorteio por requisição. */
    public array $backoff = [20];

    /**
     * 🔴 Identifica a linha por (lote, alvo) e NÃO por id: este job é despachado de dentro de
     * `consultarFonte`, que roda ANTES da persistência — o id ainda não existe naquele ponto. A
     * chave de escopo (`cliente_id`/`participante_id`) é a mesma que `PersistenciaCnpj` usa.
     */
    public function __construct(
        public int $loteId,
        public string $alvoTipo,
        public int $alvoId,
        public string $slug,
        public int $userId,
        public string $rotulo,
    ) {}

    public function handle(RpaClient $rpa, ComprovanteArquivador $arquivador): void
    {
        $chaveEscopo = $this->alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id';

        $resultado = ConsultaResultado::where('consulta_lote_id', $this->loteId)
            ->where($chaveEscopo, $this->alvoId)
            ->first();

        if ($resultado === null) {
            // O job pode chegar antes da persistência fechar. `release` devolve à fila em vez de
            // perder o comprovante — e `tries = 2` limita a insistência.
            $this->release(15);

            return;
        }

        $dados = (array) $resultado->resultado_dados;
        $bloco = (array) ($dados['pesquisa_previa_bens'] ?? []);

        // Já tem oficial (reprocessamento, ou outra corrida ganhou a corrida): nada a fazer.
        if ($bloco !== [] && ! ($bloco['comprovante_sintetico'] ?? false) && ! empty($bloco['comprovante_arquivo'])) {
            return;
        }

        // A tela do relatório só abre na sessão da conta que fez o pedido (ver `paraContaOnr`).
        $conta = \App\Models\PesquisaPreviaPedido::where('pesquisa_slug', $this->slug)->value('conta');
        $oficial = $rpa->paraContaOnr($conta)->comprovanteOficial($this->slug);
        $caminho = (string) ($oficial['caminhoLaravel'] ?? '');

        if ($caminho === '') {
            // Desfecho legítimo: busca sem achado não tem relatório na origem. O sintético fica, e
            // ele já carrega os números oficiais — não é degradação, é o único documento possível.
            Log::info('Pesquisa Prévia sem comprovante oficial na origem', [
                'slug' => $this->slug,
                'motivo' => $oficial['motivo'] ?? null,
            ]);

            return;
        }

        $arquivo = $arquivador->arquivarPesquisaPreviaOficial($this->userId, $this->rotulo, $caminho);
        if ($arquivo === null) {
            return;
        }

        // Releitura ANTES de gravar: o job roda depois do `ProcessarConsultaJob` e outras fontes do
        // mesmo lote podem ter escrito no `resultado_dados` nesse intervalo. Gravar a cópia que
        // trouxemos apagaria o trabalho delas.
        $resultado->refresh();
        $dados = (array) $resultado->resultado_dados;

        $anterior = (array) ($dados['pesquisa_previa_bens'] ?? []);
        $dados['pesquisa_previa_bens']['comprovante_arquivo'] = $arquivo['path'];
        $dados['pesquisa_previa_bens']['comprovante_arquivado_em'] = $arquivo['arquivado_em'];
        unset($dados['pesquisa_previa_bens']['comprovante_sintetico']);

        // O sintético que este oficial substitui continua no disco (não se apaga documento de
        // consulta paga). Sem esta linha ele virava arquivo sem origem na central do cliente.
        $dados['pesquisa_previa_bens'] = \App\Services\Consultas\ComprovanteArquivador::preservarComprovanteAnterior(
            $anterior,
            $dados['pesquisa_previa_bens'],
        );

        $resultado->resultado_dados = $dados;
        $resultado->save();

        Log::info('comprovante oficial da Pesquisa Prévia anexado', [
            'resultado_id' => $resultado->id,
            'slug' => $this->slug,
            'path' => $arquivo['path'],
        ]);
    }
}
