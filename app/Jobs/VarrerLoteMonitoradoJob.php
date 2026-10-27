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

    /**
     * Orçamento do job: passado ele, nenhum grupo NOVO começa — o resto segue num job de
     * continuação. Conta: o worker mata o job em `$timeout` (900 s) e um grupo com o portal travado
     * leva até ~576 s (PJe do TJMG: 3 tentativas × 3 repetições × 60 s, mais as pausas), então
     * 300 + 576 cabe. Medido em 27/10/2026: o lote do PJe do TJMG levou 271 s, com uma leitura de
     * 1,8 s em 162,8 s. Spec: docs/produtos/monitoramento-processos/fila-varredura.md.
     */
    public const ORCAMENTO_SEGUNDOS = 300;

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
        $restantes = [];

        try {
            $lote = $this->lerPorGrupo($varredura, $cobranca, $custo);
            $restantes = $lote['restantes'];

            if ($this->prepago) {
                // Pago e nunca lido porque não vai mais ser monitorado (desligado, arquivado ou
                // excluído antes da vez): devolve o valor guardado. Tribunal sem cobertura conserva o
                // pré-pago.
                foreach ($this->idsComPrepago() as $id) {
                    $this->devolverPrepago($id, 'o monitoramento foi desligado antes da consulta', soDesligados: true);
                }
            }

            Log::info('monitoramento.fila.lote', ['origem' => $this->origem, 'processos' => count($this->processoIds)]
                + ($this->prepago ? ['prepago' => true, 'lidos' => $lote['lidos']] : ['cobrados' => $lote['lidos']])
                + [
                    'adiados' => count($restantes),
                    'chamadas' => $lote['chamadas'],
                    'movimentacoes_novas' => $lote['movimentacoes_novas'],
                    'segundos' => round(microtime(true) - $inicio, 1),
                ]);
        } finally {
            $this->soltarMarcas(exceto: $restantes);
        }
    }

    /**
     * Um grupo de varredura por vez: cobra cada processo logo antes de ler o grupo dele, e só quem
     * volta `COBRADO` entra na chamada. Quem não pagou (saldo, cobertura, desligado no meio) já foi
     * reagendado pela própria cobrança. No lote colado a `cobrarProcesso` consome o pré-pago sem
     * debitar, e ele só sai da linha quando o grupo vai ser lido: a nova tentativa depois de um
     * timeout lê só o que faltou, e quem outro executor já leu volta `AGENDADA` e é pulado.
     *
     * Passado o `ORCAMENTO_SEGUNDOS`, nenhum grupo novo começa. O primeiro roda sempre (o job
     * avança), e o resto segue num job de continuação na ordem do despacho, sem ter sido cobrado nem
     * ter consumido o pré-pago. Antes, a cobrança vinha toda no início: o job morto no meio deixava
     * cobrado quem nunca foi lido.
     *
     * @return array{chamadas: int, movimentacoes_novas: int, lidos: int, restantes: list<int>}
     */
    private function lerPorGrupo(VarreduraProcessos $varredura, CobrancaMonitoramento $cobranca, RegistroCustoProvedor $custo): array
    {
        $prazo = now()->addSeconds(self::ORCAMENTO_SEGUNDOS);
        $ordem = array_flip($this->processoIds);
        $grupos = Processo::query()
            ->whereIn('id', $this->processoIds)
            ->with(['participante', 'cliente', 'user'])
            ->get()
            ->sortBy(fn (Processo $p) => $ordem[$p->id] ?? PHP_INT_MAX)
            ->groupBy(fn (Processo $p) => $p->chaveDeVarredura())
            ->values();
        $lote = ['chamadas' => 0, 'movimentacoes_novas' => 0, 'lidos' => 0, 'restantes' => []];

        foreach ($grupos as $i => $grupo) {
            if ($i > 0 && now()->greaterThanOrEqualTo($prazo)) {
                $lote['restantes'] = $grupos->slice($i)->flatten(1)->map(fn (Processo $p) => $p->id)->values()->all();
                break;
            }

            $aLer = $grupo
                ->filter(fn (Processo $p) => $cobranca->cobrarProcesso($p) === CobrancaMonitoramento::COBRADO)
                ->map(fn (Processo $p) => $p->fresh(['participante', 'cliente', 'user']))
                ->values();

            if ($aLer->isEmpty()) {
                continue;
            }

            $lote['lidos'] += $aLer->count();
            // Origem no ledger de custo. `accountId` fica de fora: a varredura agrupa contas.
            $custo->contexto('monitoramento');

            try {
                $r = $varredura->executar($aLer);
                $lote['chamadas'] += $r['chamadas'] ?? 0;
                $lote['movimentacoes_novas'] += $r['movimentacoes_novas'] ?? 0;
            } finally {
                $custo->esquecerContexto();
            }
        }

        // A marca de despacho dos restantes fica (ver `soltarMarcas`): sem ela o scheduler os
        // despacharia de novo enquanto a continuação espera a vez da origem.
        if ($lote['restantes'] !== []) {
            self::dispatch($this->origem, $lote['restantes'], $this->prepago);
        }

        return $lote;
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

    /** @param  list<int>  $exceto  os que seguem num job de continuação, ainda despachados */
    private function soltarMarcas(array $exceto = []): void
    {
        foreach (array_diff($this->processoIds, $exceto) as $id) {
            Cache::forget(self::MARCA.$id);
        }
    }
}
