<?php

namespace App\Services\Monitoramento;

use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\VigilanciaParte;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * O livro das execuções do monitoramento de processo, da vigilância de parte e da varredura de OAB
 * (`monitoramento_execucoes`). Spec: docs/produtos/admin/README.md § Trilha de consultas.
 *
 * Existe porque nenhum dos três nasce como `consulta_lotes`: a trilha admin e a ficha do usuário só
 * liam lotes, e uma conta com 38 processos monitorados aparecia com 4 consultas. Fora dele só havia
 * `ultima_verificacao_em` (a ÚLTIMA, sobrescrita) e o ledger de custo, que não guarda conta nem alvo.
 *
 * 🔴 Registrar NUNCA derruba a varredura: a chamada ao tribunal já foi paga e o resultado já foi
 * gravado quando isto roda. Falha vira aviso no log, não exceção.
 */
class RegistroExecucaoMonitoramento
{
    public const TIPO_PROCESSO = 'processo';

    public const TIPO_PARTE = 'parte';

    public const TIPO_OAB = 'oab';

    /** Achou o que o monitoramento existe para achar: movimentação, processo ou intimação nova. */
    public const NOVIDADE = 'novidade';

    /** A origem respondeu e não havia nada novo. */
    public const SEM_NOVIDADE = 'sem_novidade';

    /** O tribunal respondeu que não tem o número. */
    public const NAO_LOCALIZADO = 'nao_localizado';

    /** Nenhuma resposta útil da origem. */
    public const SEM_RESPOSTA = 'sem_resposta';

    /** A fonte do tribunal estava desligada: adiado sem consultar. */
    public const INDISPONIVEL = 'indisponivel';

    /**
     * Não chegou a consultar: vigilância (tribunal fora, documento inválido, cota esgotada) ou
     * verificação pré-paga de processo devolvida sem leitura (`prepagoDevolvido`).
     */
    public const NAO_EXECUTADA = 'nao_executada';

    /** Vigilância que consultou e não trouxe processo — a origem não distingue "nada" de "falhou". */
    public const SEM_PROCESSOS = 'sem_processos';

    public const PARCIAL = 'parcial';

    // Por que a verificação custou o que custou (`cobranca`). R$ 0 não deixa linha no ledger
    // (`SaldoService::debitar`), então sem isto a trilha não distinguiria franquia de falha.

    /** Preço por verificação, debitado. */
    public const COBRANCA_VERIFICACAO = 'verificacao';

    /** Dentro dos processos inclusos no plano: R$ 0. */
    public const COBRANCA_FRANQUIA = 'franquia';

    /** Plano de mensalidade: esta verificação abriu (e pagou) o mês. */
    public const COBRANCA_MENSALIDADE = 'mensalidade';

    /** Mês já pago: R$ 0 até `cobrado_ate`. */
    public const COBRANCA_MENSALIDADE_VIGENTE = 'mensalidade_vigente';

    /** Preço zero (fonte de robô próprio no plano ao custo, por exemplo). */
    public const COBRANCA_SEM_CUSTO = 'sem_custo';

    /** Consulta única de processo, paga no clique. */
    public const COBRANCA_CONSULTA_UNICA = 'consulta_unica';

    /** Cota do plano: vigilância inclusa e OAB. R$ 0. */
    public const COBRANCA_COTA_PLANO = 'cota_plano';

    /** Continuação de uma execução TJSP paginada já paga. R$ 0. */
    public const COBRANCA_CONTINUACAO = 'continuacao';

    /**
     * Quanto a anotação espera a varredura. A consulta única é paga no clique e lida pelo worker; o
     * monitoramento cobra e consulta no mesmo job, com reserva de 15 min. Uma hora cobre a fila.
     */
    private const ANOTACAO_TTL_MINUTOS = 60;

    /**
     * Anota o que a cobrança decidiu, para a próxima execução daquele alvo gravar na linha.
     *
     * Estático porque quem cobra (`CobrancaMonitoramento`, `ConsultaUnicaProcesso`) e quem registra
     * (`VarreduraProcessos`, `VigilanciaPartes`) são objetos diferentes, às vezes em processos
     * diferentes (web cobra, worker consulta). O cache `database` é o que os dois enxergam.
     */
    public static function anotarCobranca(string $tipo, int $alvoId, float $valor, string $base, bool $sobrescrever = true): void
    {
        try {
            $chave = self::chaveCobranca($tipo, $alvoId);
            $anotacao = ['valor' => round($valor, 2), 'base' => $base];
            $ttl = now()->addMinutes(self::ANOTACAO_TTL_MINUTOS);
            // `false` = só se não houver outra à espera: o comando da vigilância cobra o ciclo e,
            // logo depois, a mesma vigilância volta como VIGENTE — o R$ 0 apagaria a mensalidade.
            $sobrescrever ? Cache::put($chave, $anotacao, $ttl) : Cache::add($chave, $anotacao, $ttl);
        } catch (\Throwable $e) {
            Log::warning('monitoramento.execucao.cobranca_nao_anotada', ['tipo' => $tipo, 'alvo' => $alvoId, 'erro' => $e->getMessage()]);
        }
    }

    /** @return array{valor: float, base: string}|null */
    private function cobrancaAnotada(string $tipo, int $alvoId): ?array
    {
        $anotada = Cache::pull(self::chaveCobranca($tipo, $alvoId));

        return is_array($anotada) ? $anotada : null;
    }

    private static function chaveCobranca(string $tipo, int $alvoId): string
    {
        return "monitoramento:cobranca:{$tipo}:{$alvoId}";
    }

    /**
     * Uma linha por processo do grupo varrido. A varredura é por GRUPO (uma chamada cobre até 25
     * processos da mesma parte), mas a pergunta do suporte é sobre UM processo — então o desfecho do
     * grupo se repete em cada um e as movimentações novas são contadas por processo.
     *
     * @param  Collection<int, Processo>  $grupo
     */
    /**
     * @param  array{duracao_ms: int, custo: float}|null  $medicao  tempo e custo da chamada à origem que cobriu
     *                                                              o grupo; `null` quando não houve chamada
     */
    public function processos(Collection $grupo, ?string $fonteChave, string $desfecho, \DateTimeInterface $desde, array $detalhes = [], ?array $medicao = null): void
    {
        $this->seguro(function () use ($grupo, $fonteChave, $desfecho, $desde, $detalhes, $medicao) {
            $novas = $desfecho === self::SEM_NOVIDADE
                ? ProcessoMovimentacao::query()
                    ->whereIn('processo_id', $grupo->pluck('id'))
                    ->where('historica', false)
                    ->where('created_at', '>=', $desde)
                    ->selectRaw('processo_id, count(*) AS n')
                    ->groupBy('processo_id')
                    ->pluck('n', 'processo_id')
                : collect();

            // O estorno sai DENTRO da varredura (`VarreduraProcessos::estornar`), depois de `$desde`.
            $estornos = DB::table('credit_transactions')
                ->where('source_type', Processo::class)
                ->whereIn('source_id', $grupo->pluck('id'))
                ->where('type', 'monitoramento_processo_refund')
                ->where('created_at', '>=', $desde)
                ->selectRaw('source_id, sum(amount) AS v')
                ->groupBy('source_id')
                ->pluck('v', 'source_id');

            $agora = now();
            DB::table('monitoramento_execucoes')->insert($grupo->map(fn (Processo $p) => [
                ...$this->colunasCobranca($this->cobrancaAnotada(self::TIPO_PROCESSO, $p->id), (float) ($estornos[$p->id] ?? 0)),
                // Uma consulta por documento cobre o grupo inteiro: o custo dela se divide entre os
                // processos, para a soma das linhas bater com o ledger. O tempo é o da consulta.
                ...$this->colunasMedicao($medicao, $grupo->count()),
                'user_id' => $p->user_id,
                'tipo' => self::TIPO_PROCESSO,
                'alvo_id' => $p->id,
                'alvo_rotulo' => $p->numero_formatado ?: $p->numero_cnj,
                'fonte_chave' => $fonteChave,
                'desfecho' => (int) ($novas[$p->id] ?? 0) > 0 ? self::NOVIDADE : $desfecho,
                'novidades' => (int) ($novas[$p->id] ?? 0),
                'detalhes' => json_encode($detalhes + [
                    'monitorado' => (bool) $p->monitorado,
                    'processos_no_grupo' => $grupo->count(),
                ] + ($medicao !== null ? ['custo_grupo' => round((float) $medicao['custo'], 4)] : [])),
                'created_at' => $agora,
            ])->values()->all());
        });
    }

    /**
     * Verificação PRÉ-PAGA devolvida sem leitura (lote colado de CNJ, 2026-10-21): o processo foi
     * desligado ou excluído antes da vez, ou o job morreu. Linha própria porque não houve varredura,
     * e é a varredura que grava as outras linhas: sem esta, a trilha mostraria o débito da
     * confirmação no ledger e nenhuma linha do processo — nem a leitura, nem a devolução.
     */
    public function prepagoDevolvido(Processo $processo, float $valor, string $base, string $motivo): void
    {
        $this->seguro(fn () => DB::table('monitoramento_execucoes')->insert([
            ...$this->colunasCobranca(['valor' => $valor, 'base' => $base], $valor),
            ...$this->colunasMedicao(null),
            'user_id' => $processo->user_id,
            'tipo' => self::TIPO_PROCESSO,
            'alvo_id' => $processo->id,
            'alvo_rotulo' => $processo->numero_formatado ?: $processo->numero_cnj,
            'fonte_chave' => $processo->fonte_chave,
            'desfecho' => self::NAO_EXECUTADA,
            'novidades' => 0,
            'detalhes' => json_encode(['prepago' => true, 'motivo' => $motivo, 'monitorado' => (bool) $processo->monitorado]),
            'created_at' => now(),
        ]));
    }

    /** @param  array{chamadas?: int, processos?: int, novos?: int}  $resultado  o retorno de `varrerUma()` */
    public function parte(VigilanciaParte $vigilancia, array $resultado, ?string $fonteChave, ?array $medicao = null): void
    {
        $this->seguro(fn () => DB::table('monitoramento_execucoes')->insert([
            ...$this->colunasCobranca($this->cobrancaAnotada(self::TIPO_PARTE, (int) $vigilancia->id)),
            ...$this->colunasMedicao($medicao),
            'user_id' => $vigilancia->user_id,
            'tipo' => self::TIPO_PARTE,
            'alvo_id' => $vigilancia->id,
            'alvo_rotulo' => $vigilancia->nomeDaParte(),
            'fonte_chave' => $fonteChave,
            'desfecho' => self::desfechoDaParte($resultado),
            'novidades' => (int) ($resultado['novos'] ?? 0),
            'detalhes' => json_encode([
                'tribunal' => $vigilancia->tribunal,
                'grau' => $vigilancia->grau,
                'chamadas' => (int) ($resultado['chamadas'] ?? 0),
                'processos' => (int) ($resultado['processos'] ?? 0),
                ...(isset($resultado['cobertura']) ? ['cobertura' => $resultado['cobertura']] : []),
                ...(isset($resultado['pendentes']) ? ['pendente' => (bool) $resultado['pendentes']] : []),
                // Por que não consultou, quando não consultou: o motivo fica na própria vigilância.
                'motivo' => (int) ($resultado['chamadas'] ?? 0) === 0 ? $vigilancia->fresh()?->pausada_motivo : null,
            ]),
            'created_at' => now(),
        ]));
    }

    public function oab(OabMonitorada $oab, string $desfecho, int $novas, string $inicio, string $fim, ?array $medicao = null): void
    {
        $this->seguro(fn () => DB::table('monitoramento_execucoes')->insert([
            // OAB não tem débito por varredura: a quantidade de OABs é cota do plano.
            ...$this->colunasCobranca(['valor' => 0.0, 'base' => self::COBRANCA_COTA_PLANO]),
            ...$this->colunasMedicao($medicao),
            'user_id' => $oab->user_id,
            'tipo' => self::TIPO_OAB,
            'alvo_id' => $oab->id,
            'alvo_rotulo' => self::rotuloOab($oab),
            'fonte_chave' => 'djen',
            'desfecho' => $desfecho,
            'novidades' => $novas,
            'detalhes' => json_encode(['janela' => [$inicio, $fim]]),
            'created_at' => now(),
        ]));
    }

    public static function rotuloOab(OabMonitorada $oab): string
    {
        return trim("OAB {$oab->numero}{$oab->complemento}/{$oab->uf}".($oab->titular_nome ? " — {$oab->titular_nome}" : ''));
    }

    /**
     * O fim de um monitoramento de OAB ou de parte (`monitoramento_encerramentos`). A OAB removida
     * é apagada e a vigilância cancelada não guarda a hora: sem isto a trilha não sabia quando
     * acabou. Chamar ANTES de apagar — depois não há rótulo nem início para guardar.
     */
    public function encerramento(string $tipo, int $alvoId, int $userId, ?string $rotulo, ?\DateTimeInterface $iniciadoEm): void
    {
        $this->seguro(fn () => DB::table('monitoramento_encerramentos')->insert([
            'user_id' => $userId,
            'tipo' => $tipo,
            'alvo_id' => $alvoId,
            'alvo_rotulo' => $rotulo,
            'iniciado_em' => $iniciadoEm,
            'encerrado_em' => now(),
            // Quem clicou: na conta com membros, não é sempre o dono.
            'encerrado_por' => auth()->id(),
        ]));
    }

    /**
     * Desfecho de uma vigilância a partir do que `varrerUma()` devolve. Público para o teste: o
     * caminho real passa por tribunal e paginação.
     *
     * @param  array{chamadas?: int, processos?: int, novos?: int}  $resultado
     */
    public static function desfechoDaParte(array $resultado): string
    {
        return match (true) {
            (int) ($resultado['sem_resposta'] ?? 0) > 0 => self::SEM_RESPOSTA,
            (int) ($resultado['pendentes'] ?? 0) > 0 => self::PARCIAL,
            (int) ($resultado['chamadas'] ?? 0) === 0 => self::NAO_EXECUTADA,
            (int) ($resultado['novos'] ?? 0) > 0 => self::NOVIDADE,
            (int) ($resultado['processos'] ?? 0) > 0 => self::SEM_NOVIDADE,
            default => self::SEM_PROCESSOS,
        };
    }

    /**
     * @param  array{valor: float, base: string}|null  $anotada
     * @return array{valor_cobrado: ?float, valor_estornado: float, cobranca: ?string}
     */
    private function colunasCobranca(?array $anotada, float $estornado = 0.0): array
    {
        return [
            'valor_cobrado' => $anotada !== null ? (float) $anotada['valor'] : null,
            'valor_estornado' => round($estornado, 2),
            'cobranca' => $anotada['base'] ?? null,
        ];
    }

    /**
     * Tempo e custo medidos da chamada à origem. Sem medição (linha anterior, ou verificação que não
     * chamou a origem), os dois ficam nulos — "não medido", nunca zero.
     *
     * @param  array{duracao_ms: int, custo: float}|null  $medicao
     * @return array{duracao_ms: ?int, custo_provedor: ?float}
     */
    private function colunasMedicao(?array $medicao, int $rateio = 1): array
    {
        return $medicao === null
            ? ['duracao_ms' => null, 'custo_provedor' => null]
            : ['duracao_ms' => max(0, (int) $medicao['duracao_ms']), 'custo_provedor' => round((float) $medicao['custo'] / max(1, $rateio), 4)];
    }

    /** Milissegundos desde um `hrtime(true)` — o relógio monotônico, que não pula com NTP. */
    public static function decorridoMs(int $inicioHr): int
    {
        return intdiv(hrtime(true) - $inicioHr, 1_000_000);
    }

    private function seguro(callable $gravar): void
    {
        try {
            // Transação própria = SAVEPOINT quando já há uma aberta. Sem ela, um insert recusado
            // pelo Postgres aborta a transação de quem chamou, e o resto da varredura falharia
            // com "current transaction is aborted" — o erro que o try/catch deveria conter.
            DB::transaction(fn () => $gravar());
        } catch (\Throwable $e) {
            Log::warning('monitoramento.execucao.nao_registrada', ['erro' => $e->getMessage()]);
        }
    }
}
