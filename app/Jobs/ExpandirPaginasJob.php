<?php

namespace App\Jobs;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\ThrottleProvider;
use App\Services\SaldoService;
use App\Support\Documento;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Busca as páginas 2..N de uma fonte paginada e as mescla no resultado ORIGINAL, depois do aceite
 * pago do usuário (`ExpansaoPaginasService`). Spec: docs/plataforma/camada-consultas/paginacao-sob-demanda.md.
 *
 * Roda em BLOCOS e se re-despacha: o worker mata o job em `--timeout=600`, e job que passe do
 * `retry_after` (`DB_QUEUE_RETRY_AFTER=1000` em prod; o default do pacote é 90) é re-executado —
 * o que significaria pagar de novo pelas mesmas páginas. 8 páginas × ~1,5s cabem com folga; fonte
 * lenta tem teto próprio em `advocacia.paginacao.paginas_por_execucao_por_fonte` (TJGO: 5, cada
 * página ~45 s porque abre ficha e magistrado de 15 processos). A idempotência não depende só do tempo:
 * página já presente em `paginas_coletadas` é pulada ANTES da chamada externa, então uma
 * re-execução acidental não gasta dinheiro.
 */
class ExpandirPaginasJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public int $loteId,
        public int $resultadoId,
        public string $chaveFonte,
        /** @var list<int> */
        public array $paginas,
        public int $userId,
        public float $precoPagina,
        /** Páginas que falharam nas execuções anteriores — acumulado para o estorno final. */
        public int $falhas = 0,
    ) {
        // Fila própria, a ÚLTIMA na prioridade dos workers (`rpa,telegram,default,expansao` no
        // docker-compose): compra de páginas é longa e nunca pode atrasar a consulta de outro
        // cliente. Vale também para a fatia re-despachada, que nasce por este construtor.
        $this->onQueue('expansao');
    }

    public function handle(
        FonteRegistry $registry,
        ProviderResolver $providers,
        ThrottleProvider $throttle,
        SaldoService $saldo,
    ): void {
        $lote = ConsultaLote::find($this->loteId);
        $resultado = ConsultaResultado::find($this->resultadoId);
        $fonte = $registry->get($this->chaveFonte);

        if ($lote === null || $resultado === null || ! $fonte instanceof FontePaginada) {
            return;
        }

        // Teto por execução, com exceção POR FONTE: o worker mata por TEMPO (`--timeout=600`), e
        // página de fonte que abre ficha por processo custa minutos, não segundos.
        $porExecucao = max(1, (int) (config('advocacia.paginacao.paginas_por_execucao_por_fonte.'.$this->chaveFonte)
            ?? config('advocacia.paginacao.paginas_por_execucao', 8)));
        $chunk = array_slice($this->paginas, 0, $porExecucao);
        $restantes = array_slice($this->paginas, $porExecucao);

        $alvo = $this->alvoDe($resultado);
        $provider = $providers->resolver($fonte->provider());
        $falhas = $this->falhas;

        // 🔴 Orçamento de TEMPO, além do teto de páginas. O teto sozinho supõe uma duração por
        // página, e a origem decide outra: no pedido #3 (2026-10-07) o portão do e-SAJ segurou
        // ~90 s por página, 8 páginas passaram dos 600 s do worker, o job foi morto, e com
        // `tries = 1` a cadeia morreu na página 2 — o lote expirou e o relatório ficou com 2 de
        // 26 páginas. Estourado o orçamento, o que falta vai para a próxima execução da cadeia.
        $inicio = microtime(true);
        $orcamento = (float) config('advocacia.paginacao.segundos_por_execucao', 360);
        $processadas = 0;

        foreach ($chunk as $i => $pagina) {
            if ($processadas > 0 && (microtime(true) - $inicio) >= $orcamento) {
                $restantes = array_merge(array_slice($chunk, $i), $restantes);
                break;
            }
            $processadas++;

            if ($this->jaColetada($resultado->fresh(), $pagina)) {
                continue;
            }

            try {
                $throttle->aguardar($fonte->provider());
                $resp = $provider->consultar(
                    $fonte->slugPara($alvo),
                    $fonte->params($alvo + ['pagina' => $pagina]),
                );

                $dados = $fonte->normalizar($resp->raw, $resp->status);
                $novo = (array) ($dados[$this->chaveFonte] ?? []);

                // Só conta como entregue o que a origem de fato respondeu. `nao_encontrado` numa
                // página > 1 é resposta legítima (acabou a relação), não falha: não estorna.
                if ($resp->status !== 'sucesso' && $resp->status !== 'nao_encontrado') {
                    $falhas++;

                    continue;
                }

                $this->mesclar($resultado, $fonte, $pagina, $novo);
                $this->gravarNoAcervo($fonte, $resp, $resultado);
            } catch (\Throwable $e) {
                $falhas++;
                Log::warning('ExpandirPaginasJob: falha na página', [
                    'lote' => $this->loteId, 'fonte' => $this->chaveFonte,
                    'pagina' => $pagina, 'erro' => $e->getMessage(),
                ]);
            }
        }

        $this->registrarProgresso($lote, $processadas);

        if ($restantes !== []) {
            self::dispatch(
                loteId: $this->loteId,
                resultadoId: $this->resultadoId,
                chaveFonte: $this->chaveFonte,
                paginas: $restantes,
                userId: $this->userId,
                precoPagina: $this->precoPagina,
                falhas: $falhas,
            )->onQueue($this->queue);

            return;
        }

        $this->fechar($lote, $saldo, $falhas);
    }

    /** Reconstrói o alvo da consulta original a partir do contexto persistido pelo lote. */
    private function alvoDe(ConsultaResultado $resultado): array
    {
        $contexto = (array) (((array) $resultado->resultado_dados)['_alvo_contexto'] ?? []);
        $documento = (string) ($contexto['documento'] ?? '');

        return $contexto + [
            'documento' => $documento,
            'tipo_pessoa' => strlen(Documento::normalizar($documento)) === 11 ? 'PF' : 'PJ',
        ];
    }

    private function jaColetada(?ConsultaResultado $resultado, int $pagina): bool
    {
        $bloco = (array) (((array) ($resultado?->resultado_dados ?? []))[$this->chaveFonte] ?? []);
        $coletadas = array_map('intval', (array) ($bloco['paginas_coletadas'] ?? []));

        return in_array($pagina, $coletadas, true)
            || (int) ($bloco['pagina_atual'] ?? 1) === $pagina;
    }

    /**
     * Mescla os registros da página no bloco original sob lock: blocos concorrentes (ou um retry
     * do worker) não podem sobrescrever a relação um do outro. Coleção, identidade e mensagem são
     * responsabilidade da fonte — processo usa número CNJ; parcela rural usa `codigo_parcela`.
     */
    private function mesclar(ConsultaResultado $resultado, FontePaginada $fonte, int $pagina, array $novo): void
    {
        DB::transaction(function () use ($resultado, $fonte, $pagina, $novo) {
            /** @var ConsultaResultado $linha */
            $linha = ConsultaResultado::whereKey($resultado->getKey())->lockForUpdate()->first();
            $dados = (array) $linha->resultado_dados;
            $bloco = (array) ($dados[$this->chaveFonte] ?? []);

            $dados[$this->chaveFonte] = $fonte->mesclarPagina($bloco, $novo, $pagina);
            $linha->resultado_dados = $dados;
            $linha->save();
        });
    }

    /**
     * A página comprada entra no ACERVO (`processos`), pelo mesmo caminho da consulta original
     * (`ProcessarConsultaJob`) e ligada ao mesmo alvo. 🔴 Sem isto a expansão só engordava o card
     * da consulta: `/app/processos` e a tela da busca leem o acervo, e o que o cliente pagou para
     * ver nunca aparecia lá. Falha aqui nunca derruba a página — ela já foi mesclada e entregue.
     */
    private function gravarNoAcervo(FontePaginada $fonte, \App\Services\Consultas\Dto\RespostaProvider $resp, ConsultaResultado $resultado): void
    {
        if ($resp->status !== 'sucesso' || ! $fonte instanceof \App\Services\Consultas\Contracts\FonteProcessual) {
            return;
        }

        try {
            app(\App\Services\Consultas\Persistencia\PersistenciaProcessos::class)->gravar(
                $fonte,
                $resp->raw,
                $this->userId,
                $resultado->participante_id !== null ? (int) $resultado->participante_id : null,
                $resultado->cliente_id !== null ? (int) $resultado->cliente_id : null,
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function registrarProgresso(ConsultaLote $lote, int $concluidas): void
    {
        $resumo = (array) $lote->resultado_resumo;
        $resumo['paginas_concluidas'] = (int) ($resumo['paginas_concluidas'] ?? 0) + $concluidas;
        $lote->resultado_resumo = $resumo;
        $lote->save();
    }

    /**
     * Fecha o lote e devolve o que não foi entregue. Estorno é POR PÁGINA: o que a origem
     * respondeu continua cobrado; o que falhou volta pro saldo.
     */
    private function fechar(ConsultaLote $lote, SaldoService $saldo, int $falhas): void
    {
        if ($falhas > 0) {
            $valor = round($falhas * $this->precoPagina, 2);
            $user = User::find($this->userId);
            if ($user !== null && $valor > 0) {
                $saldo->add(
                    $user,
                    $valor,
                    type: 'consulta_refund',
                    description: 'Estorno de R$ '.number_format($valor, 2, ',', '.')
                        .", {$falhas} página(s) não entregue(s) na expansão #{$lote->id}",
                    source: $lote,
                );
            }
        }

        $resumo = (array) $lote->resultado_resumo;
        $resumo['paginas_falhas'] = $falhas;
        $lote->resultado_resumo = $resumo;
        $lote->status = 'concluido';
        $lote->processado_em = now();
        $lote->save();
    }
}
