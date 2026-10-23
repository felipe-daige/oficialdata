<?php

namespace App\Jobs;

use App\Models\Processo;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\ProgressoVarredura;
use App\Services\Monitoramento\RegistroExecucaoMonitoramento;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Services\SaldoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Um lote da varredura de processos monitorados, de UMA origem (fila de 2026-10-01).
 *
 * O `monitoramento:varrer-processos` deixou de varrer dentro do scheduler: ele seleciona os
 * vencidos e despacha um job destes por origem (`provider:tribunal`). Origens diferentes andam em
 * paralelo nos workers; a mesma origem, uma de cada vez (`WithoutOverlapping`) — é a concorrência
 * que degrada portal público (ver `EsajProvider::comPortalExclusivo`).
 *
 * 🔴 A cobrança acontece AQUI, imediatamente antes da consulta, e não no despacho: a reserva de
 * 15 min da `CobrancaMonitoramento` não sobreviveria à espera na fila. O que impede o despacho
 * duplo é a marca `monitoramento:despachado:{id}`, apagada no fim — e no `failed()`, para o
 * processo voltar no tick seguinte.
 *
 * O job `prepago` (lote colado, 2026-10-21) segue o MESMO caminho: a confirmação já debitou e gravou
 * o valor em `processos.prepago_valor`, e a `cobrarProcesso` deste job o consome sem debitar de novo.
 * Como o pré-pago mora no banco e é consumido sob lock, qualquer executor que chegue primeiro (este
 * job, o scheduler, o `VarrerProcessosJob`) lê uma vez só, e um `cache:clear` não cobra duas vezes.
 * O que nunca foi consumido — processo desligado, arquivado ou excluído antes da vez, ou o job morto
 * — volta ao saldo pelo valor GUARDADO (`devolverPrepago`), não por um preço recalculado.
 *
 * ⚠️ Exceção dentro do `executar` de um grupo já `COBRADO` (o pré-pago já foi consumido) segue o
 * caminho normal do produto, sem `catch` próprio: a nova tentativa encontra a reserva de 15 min e
 * pula; vencida a reserva, o scheduler lê e cobra como qualquer verificação. A devolução cobre só
 * quem ainda tem o pré-pago na linha.
 *
 * Spec: docs/produtos/monitoramento-processos/fila-varredura.md
 */
class VarrerLoteMonitoradoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const MARCA = 'monitoramento:despachado:';

    /** Quanto a marca de despacho segura o processo fora da seleção. */
    public const MARCA_TTL_SEGUNDOS = 3 * 3600;

    /** Esperar a vez da origem conta como tentativa; o teto real é `retryUntil()`. */
    public int $tries = 0;

    public int $timeout = 900;

    /**
     * 🔴 Propriedade DECLARADA com default, nunca promovida: job já serializado na fila não traz
     * `prepago`, e propriedade tipada sem valor estoura "must not be accessed before initialization".
     */
    public bool $prepago = false;

    /**
     * Grava na linha do processo o que a confirmação do lote cobrou e ainda não foi lido. Quem
     * consome é a `CobrancaMonitoramento::cobrarProcesso`; quem devolve o que sobrar é este job.
     * Valor guardado (e não relido depois) porque a devolução pode acontecer horas após o débito.
     */
    public static function marcarPrepago(Processo $processo, float $valor, bool $mensalidade): void
    {
        $colunas = ['prepago_valor' => round($valor, 2), 'prepago_mensalidade' => $mensalidade];
        Processo::withoutGlobalScopes()->whereKey($processo->id)->update($colunas);
        $processo->forceFill($colunas)->syncOriginalAttributes(array_keys($colunas));
    }

    /** @param  list<int>  $processoIds */
    public function __construct(public string $origem, public array $processoIds, bool $prepago = false)
    {
        $this->prepago = $prepago;
        $this->onQueue('monitoramento');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('monitoramento:origem:'.$this->origem))
                ->releaseAfter(30)
                ->expireAfter($this->timeout + 60),
        ];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addSeconds(self::MARCA_TTL_SEGUNDOS);
    }

    public function handle(VarreduraProcessos $varredura, CobrancaMonitoramento $cobranca, RegistroCustoProvedor $custo): void
    {
        $inicio = microtime(true);

        if ($this->prepago) {
            $this->handlePrepago($varredura, $cobranca, $custo, $inicio);

            return;
        }

        try {
            $processos = Processo::query()
                ->whereIn('id', $this->processoIds)
                ->with(['participante', 'cliente', 'user'])
                ->get();

            // Cobra cada um antes de consultar; só quem pagou entra na chamada. Quem não pagou
            // (saldo, cobertura, desligado no meio) já foi reagendado pela própria cobrança.
            $aptos = $processos
                ->filter(fn (Processo $p) => $cobranca->cobrarProcesso($p) === CobrancaMonitoramento::COBRADO)
                ->map(fn (Processo $p) => $p->fresh(['participante', 'cliente', 'user']))
                ->values();

            $resultado = ['chamadas' => 0, 'movimentacoes_novas' => 0];

            if ($aptos->isNotEmpty()) {
                // Origem no ledger de custo. `accountId` fica de fora: a varredura agrupa contas.
                $custo->contexto('monitoramento');

                try {
                    $resultado = $varredura->executar($aptos);
                } finally {
                    $custo->esquecerContexto();
                }
            }

            Log::info('monitoramento.fila.lote', [
                'origem' => $this->origem,
                'processos' => count($this->processoIds),
                'cobrados' => $aptos->count(),
                'chamadas' => $resultado['chamadas'],
                'movimentacoes_novas' => $resultado['movimentacoes_novas'],
                'segundos' => round(microtime(true) - $inicio, 1),
            ]);
        } finally {
            $this->soltarMarcas();
        }
    }

    /**
     * Lote colado: a confirmação já debitou e gravou o pré-pago. Um grupo por vez, cada processo
     * pela `cobrarProcesso` (que consome o pré-pago sem debitar), e só quem volta `COBRADO` vai
     * para `executar` — o mesmo filtro do caminho normal. O pré-pago só sai da linha quando o grupo
     * vai ser lido: a nova tentativa depois de um timeout lê só o que faltou, e quem outro executor
     * já leu volta `AGENDADA` e é pulado.
     */
    private function handlePrepago(VarreduraProcessos $varredura, CobrancaMonitoramento $cobranca, RegistroCustoProvedor $custo, float $inicio): void
    {
        try {
            $processos = Processo::query()
                ->whereIn('id', $this->processoIds)
                ->with(['participante', 'cliente', 'user'])
                ->get();

            $resultado = ['chamadas' => 0, 'movimentacoes_novas' => 0];
            $lidos = 0;

            foreach ($processos->groupBy(fn (Processo $p) => $p->chaveDeVarredura()) as $grupo) {
                $aLer = $grupo
                    ->filter(fn (Processo $p) => $cobranca->cobrarProcesso($p) === CobrancaMonitoramento::COBRADO)
                    ->map(fn (Processo $p) => $p->fresh(['participante', 'cliente', 'user']))
                    ->values();

                if ($aLer->isEmpty()) {
                    continue;
                }

                $lidos += $aLer->count();
                $custo->contexto('monitoramento');

                try {
                    $r = $varredura->executar($aLer);
                    $resultado['chamadas'] += $r['chamadas'] ?? 0;
                    $resultado['movimentacoes_novas'] += $r['movimentacoes_novas'] ?? 0;
                } finally {
                    $custo->esquecerContexto();
                }
            }

            // Pago e nunca lido porque não vai mais ser monitorado (desligado, arquivado ou excluído
            // antes da vez): devolve o valor guardado. Tribunal sem cobertura conserva o pré-pago.
            foreach ($this->idsComPrepago() as $id) {
                $this->devolverPrepago($id, 'o monitoramento foi desligado antes da consulta', soDesligados: true);
            }

            Log::info('monitoramento.fila.lote', [
                'origem' => $this->origem,
                'processos' => count($this->processoIds),
                'prepago' => true,
                'lidos' => $lidos,
                'chamadas' => $resultado['chamadas'],
                'movimentacoes_novas' => $resultado['movimentacoes_novas'],
                'segundos' => round(microtime(true) - $inicio, 1),
            ]);
        } finally {
            $this->soltarMarcas();
        }
    }

    public function failed(?\Throwable $e): void
    {
        try {
            if ($this->prepago) {
                $this->devolverNaoLidos();
            }
        } finally {
            $this->soltarMarcas();
        }
    }

    /**
     * Job morto: ninguém mais vai ler estes processos por este pedido, então TODO pré-pago que
     * sobrou volta ao saldo — inclusive o do processo desligado, que nunca mais seria cobrado. O
     * que continuar monitorado volta ao scheduler e é cobrado como qualquer verificação.
     */
    private function devolverNaoLidos(): void
    {
        $devolvidos = [];

        foreach ($this->idsComPrepago() as $id) {
            $processo = $this->devolverPrepago($id, 'a consulta não chegou a rodar', soDesligados: false);

            // Outro executor leu no intervalo (corrida na borda das 3h): devolve, mas não repinta nem reagenda.
            if ($processo !== null && $processo->ultima_verificacao_em === null) {
                $devolvidos[] = $processo;
            }
        }

        if ($devolvidos === []) {
            return;
        }

        $colecao = collect($devolvidos);
        app(ProgressoVarredura::class)->falhar(
            $colecao,
            'A consulta não chegou a rodar. O valor desta verificação voltou ao seu saldo e '
                .'a próxima verificação será feita automaticamente.',
        );
        Processo::withoutGlobalScopes()->whereIn('id', $colecao->pluck('id'))->update(['proxima_varredura_em' => now()]);
    }

    /**
     * Devolve o pré-pago que ainda está na linha, pelo valor GUARDADO (não recalcula preço, não
     * depende de janela de 1h). Relê com lock e zera as colunas na MESMA transação do crédito: chamar
     * duas vezes (`failed()` repetido, fim do job seguido de `failed()`) não devolve duas, e um crédito
     * que falha desfaz o zerar — o pré-pago fica na linha e o próximo executor o consome sem debitar.
     * Mensalidade também reabre o período (`cobrado_ate`), senão o mês devolvido seguiria valendo.
     *
     * @param  bool  $soDesligados  fim do job: só quem não vai mais ser monitorado; `failed()`: todos
     * @return Processo|null o processo devolvido, ou null quando não havia o que devolver
     */
    private function devolverPrepago(int $processoId, string $motivo, bool $soDesligados): ?Processo
    {
        try {
            $devolvido = DB::transaction(function () use ($processoId, $motivo, $soDesligados): ?array {
                $processo = Processo::withoutGlobalScopes()->with('user')->lockForUpdate()->find($processoId);

                if ($processo === null || $processo->prepago_valor === null) {
                    return null;
                }

                if ($soDesligados && $processo->monitorado && $processo->arquivado_em === null) {
                    return null;
                }

                $valor = (float) $processo->prepago_valor;
                $mensalidade = (bool) $processo->prepago_mensalidade;
                $processo->prepago_valor = null;
                $processo->prepago_mensalidade = null;
                if ($mensalidade && $valor > 0) {
                    $processo->cobrado_ate = null;
                }
                $processo->save();

                if ($processo->user !== null && $valor > 0) {
                    $numero = $processo->numero_formatado ?? "#{$processoId}";
                    app(SaldoService::class)->add(
                        $processo->user,
                        $valor,
                        'monitoramento_processo_refund',
                        $mensalidade
                            ? "Estorno do monitoramento de {$numero} — {$motivo}"
                            : "Estorno da verificação de {$numero} — {$motivo}",
                        $processo,
                    );
                }

                return ['processo' => $processo, 'valor' => $valor, 'mensalidade' => $mensalidade];
            });
        } catch (\Throwable $e) {
            Log::warning('Falha ao estornar varredura pré-paga', ['processo_id' => $processoId, 'erro' => $e->getMessage()]);

            return null;
        }

        if ($devolvido === null) {
            return null;
        }

        /** @var Processo $processo */
        $processo = $devolvido['processo'];
        $base = $processo->user !== null
            ? app(CobrancaMonitoramento::class)->baseDaCobranca($processo->user, $processo, $devolvido['valor'], $devolvido['mensalidade'])
            : RegistroExecucaoMonitoramento::COBRANCA_VERIFICACAO;
        app(RegistroExecucaoMonitoramento::class)->prepagoDevolvido($processo, $devolvido['valor'], $base, $motivo);

        return $processo;
    }

    /**
     * Os processos deste job que ainda têm pré-pago na linha. Filtro barato antes do lock por linha
     * de `devolverPrepago`, que é quem decide de verdade (relê sob lock).
     *
     * @return list<int>
     */
    private function idsComPrepago(): array
    {
        return Processo::withoutGlobalScopes()
            ->whereIn('id', $this->processoIds)
            ->whereNotNull('prepago_valor')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function soltarMarcas(): void
    {
        foreach ($this->processoIds as $id) {
            Cache::forget(self::MARCA.$id);
        }
    }
}
