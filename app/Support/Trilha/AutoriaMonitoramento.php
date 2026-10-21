<?php

namespace App\Support\Trilha;

use App\Models\AccountActivityLog;
use App\Support\AccountContext;
use App\Support\TrilhaConta;
use Illuminate\Database\Eloquent\Model;

/**
 * Quem ativou um monitoramento — para a trilha admin (21/10/2026).
 *
 * A requisição de um membro roda como DONO (`ResolveAccountContext` troca o usuário), então
 * `processos.user_id`, `oabs_monitoradas.user_id` etc. guardam o dono. Quem clicou só existe no
 * `AccountContext`: este registro o guarda no log de atividade da conta, com o alvo, na régua longa
 * (grupo consumo, 730 dias). Mesmo desenho do `consulta_criada` de `ConsultaLote`.
 */
final class AutoriaMonitoramento
{
    /** Janela do histórico (antes da ação explícita): o POST que ativou cai no mesmo segundo ou logo depois. */
    public const JANELA_SEGUNDOS = 5;

    public static function registrar(Model $alvo): void
    {
        if (! app()->bound(AccountContext::class)) {
            return;
        }

        try {
            $contexto = app(AccountContext::class);
            if ((int) $contexto->account()->owner_user_id !== (int) $alvo->getAttribute('user_id')) {
                return;
            }
            AccountActivityLog::create([
                'account_id' => $contexto->account()->id,
                'actor_user_id' => $contexto->actor()->id,
                'acao' => TrilhaConta::MONITORAMENTO_ATIVADO,
                'subject_type' => $alvo::class,
                'subject_id' => $alvo->getKey(),
                'detalhes' => ['titulo' => 'Ativou monitoramento'],
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Registro de autoria nunca impede o monitoramento de ser ativado.
            report($e);
        }
    }

    /**
     * Expressão SQL do ator: a ação explícita do alvo; sem ela, o histórico — um ator só agindo na
     * conta do dono na janela da ativação (o mesmo critério dos pedidos); senão nulo.
     *
     * @param  string  $tipoSql  expressão com o FQCN do model (já entre aspas), ex. "'App\Models\Processo'"
     * @param  string  $alvoSql  expressão do id do alvo
     * @param  string  $donoSql  expressão do user_id do dono
     * @param  string  $quandoSql  expressão do instante da ativação (UTC)
     */
    /**
     * Quem estava agindo na conta no momento de uma chamada a fornecedor sem lote (investigação,
     * mapa, pesquisa): um ator só no log de atividade da conta, de 5 s antes a 60 s depois — a
     * chamada sai DURANTE a requisição e o log é gravado ao fim dela. Dois atores na janela = nulo.
     */
    public static function atorDaChamadaSql(string $contaSql, string $quandoSql): string
    {
        return "(SELECT CASE WHEN count(DISTINCT atv_log.actor_user_id) = 1 THEN min(atv_log.actor_user_id) END
                   FROM account_activity_logs atv_log
                  WHERE {$contaSql} IS NOT NULL AND atv_log.account_id = {$contaSql}
                    AND atv_log.created_at BETWEEN {$quandoSql} - interval '5 seconds' AND {$quandoSql} + interval '60 seconds')";
    }

    /**
     * Nome e e-mail dos atores de uma página de linhas, de uma vez — e se cada um é membro (não o dono).
     *
     * @param  iterable<object>  $linhas  com `ator_id` e o dono em `$campoDono`
     */
    public static function anexarNomes(iterable $linhas, string $campoDono = 'user_id'): void
    {
        $linhas = collect($linhas);
        $ids = $linhas->pluck('ator_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $nomes = $ids->isEmpty() ? collect() : \Illuminate\Support\Facades\DB::table('users')->whereIn('id', $ids)->get(['id', 'name', 'email'])->keyBy('id');
        foreach ($linhas as $l) {
            $ator = $l->ator_id !== null ? $nomes->get((int) $l->ator_id) : null;
            $l->ator_id = $ator?->id;
            $l->ator_nome = $ator?->name;
            $l->ator_email = $ator?->email;
            $l->ator_membro = $ator !== null && (int) $ator->id !== (int) ($l->{$campoDono} ?? 0);
        }
    }

    public static function atorSql(string $tipoSql, string $alvoSql, string $donoSql, string $quandoSql): string
    {
        $acao = TrilhaConta::MONITORAMENTO_ATIVADO;
        $janela = self::JANELA_SEGUNDOS;

        return "coalesce(
            (SELECT atv_log.actor_user_id FROM account_activity_logs atv_log
              WHERE atv_log.acao = '{$acao}' AND atv_log.subject_type = {$tipoSql} AND atv_log.subject_id = {$alvoSql}
              ORDER BY atv_log.created_at DESC LIMIT 1),
            (SELECT CASE WHEN count(DISTINCT atv_log.actor_user_id) = 1 THEN min(atv_log.actor_user_id) END
               FROM account_activity_logs atv_log JOIN accounts conta_ator ON conta_ator.id = atv_log.account_id
              WHERE conta_ator.owner_user_id = {$donoSql} AND atv_log.acao = 'acao_executada'
                AND {$quandoSql} IS NOT NULL
                AND atv_log.created_at BETWEEN {$quandoSql} - interval '{$janela} seconds' AND {$quandoSql} + interval '{$janela} seconds')
        )";
    }
}
