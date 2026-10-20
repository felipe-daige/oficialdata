<?php

namespace App\Services\Monitoramento;

use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\VigilanciaParte;
use Illuminate\Support\Collection;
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

    /** Vigilância que não chegou a consultar (tribunal fora, documento inválido, cota esgotada). */
    public const NAO_EXECUTADA = 'nao_executada';

    /** Vigilância que consultou e não trouxe processo — a origem não distingue "nada" de "falhou". */
    public const SEM_PROCESSOS = 'sem_processos';

    /**
     * Uma linha por processo do grupo varrido. A varredura é por GRUPO (uma chamada cobre até 25
     * processos da mesma parte), mas a pergunta do suporte é sobre UM processo — então o desfecho do
     * grupo se repete em cada um e as movimentações novas são contadas por processo.
     *
     * @param  Collection<int, Processo>  $grupo
     */
    public function processos(Collection $grupo, ?string $fonteChave, string $desfecho, \DateTimeInterface $desde, array $detalhes = []): void
    {
        $this->seguro(function () use ($grupo, $fonteChave, $desfecho, $desde, $detalhes) {
            $novas = $desfecho === self::SEM_NOVIDADE
                ? ProcessoMovimentacao::query()
                    ->whereIn('processo_id', $grupo->pluck('id'))
                    ->where('historica', false)
                    ->where('created_at', '>=', $desde)
                    ->selectRaw('processo_id, count(*) AS n')
                    ->groupBy('processo_id')
                    ->pluck('n', 'processo_id')
                : collect();

            $agora = now();
            DB::table('monitoramento_execucoes')->insert($grupo->map(fn (Processo $p) => [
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
                ]),
                'created_at' => $agora,
            ])->values()->all());
        });
    }

    /** @param  array{chamadas?: int, processos?: int, novos?: int}  $resultado  o retorno de `varrerUma()` */
    public function parte(VigilanciaParte $vigilancia, array $resultado, ?string $fonteChave): void
    {
        $this->seguro(fn () => DB::table('monitoramento_execucoes')->insert([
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
                // Por que não consultou, quando não consultou: o motivo fica na própria vigilância.
                'motivo' => (int) ($resultado['chamadas'] ?? 0) === 0 ? $vigilancia->fresh()?->pausada_motivo : null,
            ]),
            'created_at' => now(),
        ]));
    }

    public function oab(OabMonitorada $oab, string $desfecho, int $novas, string $inicio, string $fim): void
    {
        $this->seguro(fn () => DB::table('monitoramento_execucoes')->insert([
            'user_id' => $oab->user_id,
            'tipo' => self::TIPO_OAB,
            'alvo_id' => $oab->id,
            'alvo_rotulo' => trim("OAB {$oab->numero}{$oab->complemento}/{$oab->uf}".($oab->titular_nome ? " — {$oab->titular_nome}" : '')),
            'fonte_chave' => 'djen',
            'desfecho' => $desfecho,
            'novidades' => $novas,
            'detalhes' => json_encode(['janela' => [$inicio, $fim]]),
            'created_at' => now(),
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
            (int) ($resultado['chamadas'] ?? 0) === 0 => self::NAO_EXECUTADA,
            (int) ($resultado['novos'] ?? 0) > 0 => self::NOVIDADE,
            (int) ($resultado['processos'] ?? 0) > 0 => self::SEM_NOVIDADE,
            default => self::SEM_PROCESSOS,
        };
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
