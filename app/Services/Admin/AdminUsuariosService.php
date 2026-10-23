<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lista de usuários e atividade derivada para o console admin (read-only, escopo global).
 */
class AdminUsuariosService
{
    private const ORDENAVEIS = ['created_at', 'ultima_atividade_ts', 'credits', 'qtd_consultas'];

    /**
     * @param  array{q?:string,ordenar?:string}  $filtros
     */
    public function lista(array $filtros, int $perPage = 20, int $page = 1): LengthAwarePaginator
    {
        $ordenar = in_array($filtros['ordenar'] ?? '', self::ORDENAVEIS, true) ? $filtros['ordenar'] : 'created_at';

        $q = DB::table('users')
            // `account_members.user_id` é UNIQUE: os joins abaixo não multiplicam a linha do
            // usuário. Eles existem para o console conseguir dizer DE QUEM é o caixa que o
            // assento gasta — `users.credits` do assento é 0,00 por desenho.
            ->leftJoin('account_members as am', 'am.user_id', '=', 'users.id')
            ->leftJoin('accounts as ac', 'ac.id', '=', 'am.account_id')
            ->leftJoin('users as dono', 'dono.id', '=', 'ac.owner_user_id')
            ->selectRaw(
                'users.*,
             (select count(*) from consulta_lotes cl where cl.user_id = users.id) as qtd_consultas,
             ((select count(*) from efd_importacoes ei where ei.user_id = users.id)
              + (select count(*) from xml_importacoes xi where xi.user_id = users.id)) as qtd_importacoes,
             (select max(last_activity) from sessions se where se.user_id = users.id) as ultima_atividade_ts,
             (select sp.nome from account_subscriptions s join subscription_plans sp on sp.id = s.subscription_plan_id
                where s.user_id = users.id and s.status = \'ativa\' limit 1) as plano_nome,
             (select s.subscription_plan_id from account_subscriptions s where s.user_id = users.id limit 1) as assinatura_plan_id,
             (select s.acordo_personalizado from account_subscriptions s where s.user_id = users.id limit 1) as acordo_personalizado,
             (select s.iniciada_em from account_subscriptions s where s.user_id = users.id limit 1) as assinatura_iniciada_em,
             (select s.status from account_subscriptions s where s.user_id = users.id limit 1) as assinatura_status,
             (select s.ciclo from account_subscriptions s where s.user_id = users.id limit 1) as assinatura_ciclo,
             (select s.creditos_inclusos_saldo from account_subscriptions s where s.user_id = users.id limit 1) as assinatura_bucket,
             -- Quantas fontes SENSÍVEIS a conta deste assento tem liberadas (`App\Support\FonteSensivel`).
             -- Conta, não lista: a lista tem 20 linhas e o operador só precisa saber se está aberto
             -- ou fechado — quais são, a ficha diz. `jsonb_object_keys` numa coluna nula devolve
             -- zero linhas, então conta sem liberação cai em 0 sem precisar de COALESCE por fora.
             (select count(*) from jsonb_object_keys(coalesce(ac.fontes_sensiveis_liberadas, \'{}\'::jsonb))) as sensiveis_liberadas,
             am.papel as conta_papel,
             am.cota_reais as conta_cota_teto,
             ac.owner_user_id as conta_owner_id,
             dono.name as conta_owner_nome,
             dono.sobrenome as conta_owner_sobrenome,
             dono.email as conta_owner_email,
             dono.credits as conta_owner_credits,
             dono.is_admin as conta_owner_is_admin,
             dono.bloqueado_em as conta_owner_bloqueado_em,
             (select coalesce(sum(ct.amount), 0) from credit_transactions ct
                where ct.actor_user_id = users.id
                  and (am.cota_definida_em is null or ct.created_at >= am.cota_definida_em)) as conta_cota_movimento'
            );

        $busca = trim((string) ($filtros['q'] ?? ''));
        if ($busca !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $busca).'%';
            // Prefixo obrigatório: com o join em `users as dono` estas 4 colunas existem duas
            // vezes e o Postgres recusa a referência ambígua.
            $q->where(function ($w) use ($like) {
                $w->where('users.name', 'ilike', $like)
                    ->orWhere('users.sobrenome', 'ilike', $like)
                    ->orWhere('users.email', 'ilike', $like)
                    ->orWhere('users.empresa', 'ilike', $like)
                    ->orWhere('users.cnpj', 'ilike', $like);
            });
        }

        if (in_array($filtros['status'] ?? '', ['ativa', 'bloqueada'], true)) {
            ($filtros['status'] === 'bloqueada') ? $q->whereNotNull('users.bloqueado_em') : $q->whereNull('users.bloqueado_em');
        }
        if (filled($filtros['plano'] ?? null)) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('account_subscriptions as filtro_plano')
                ->whereRaw('filtro_plano.user_id = coalesce(ac.owner_user_id, users.id)')
                ->where('filtro_plano.status', 'ativa')->where('filtro_plano.subscription_plan_id', $filtros['plano']));
        }

        // `created_at` e `credits` são colunas reais (ambíguas após o join); os outros dois são
        // aliases do select, que não aceitam prefixo de tabela.
        $coluna = in_array($ordenar, ['created_at', 'credits'], true) ? "users.{$ordenar}" : $ordenar;

        $q->orderByRaw("{$coluna} desc nulls last");

        $pagina = $q->paginate($perPage, ['*'], 'page', $page);
        $this->aplicarPlanoDaConta($pagina->items());

        return $pagina;
    }

    /**
     * O plano que a linha EXIBE, resolvido pelo `EntitlementService` — nunca por SQL própria.
     *
     * 🔴 As colunas `assinatura_*` do select são do PRÓPRIO usuário porque alimentam o modal de
     * edição, que escreve na assinatura dele. Mas a assinatura mora no DONO da conta: derivar o
     * plano exibido delas dizia **"Gratuito" para todo assento** — 10 advogados de uma conta em
     * acordo de cortesia apareciam como conta grátis no console, e o operador concluiria que a
     * concessão não pegou. Pelo mesmo motivo a coluna crua mostrava "Personalizado" no dono, em
     * vez do nome negociado do acordo.
     *
     * `planFor()` já resolve dono, trial, acordo vigente e rótulo numa única regra; replicá-la em
     * SQL criaria a segunda fonte que a tela existe para conferir. O custo é limitado à PÁGINA
     * (20 linhas), com os donos carregados de uma vez e o plano memoizado por dono.
     *
     * @param  array<int, object>  $linhas
     */
    private function aplicarPlanoDaConta(array $linhas): void
    {
        if ($linhas === []) {
            return;
        }

        $donos = User::with(['accountMembership.account.owner', 'subscription.plan'])
            ->findMany(collect($linhas)->map(fn ($l) => (int) ($l->conta_owner_id ?? $l->id))->unique()->all())
            ->keyBy('id');

        $entitlements = app(\App\Services\Entitlements\EntitlementService::class);
        $memo = [];

        foreach ($linhas as $linha) {
            $donoId = (int) ($linha->conta_owner_id ?? $linha->id);
            $dono = $donos[$donoId] ?? null;

            $memo[$donoId] ??= $dono === null ? null : $this->planoExibido($dono, $entitlements);

            $linha->plano_da_conta = $memo[$donoId]['nome'] ?? null;
            $linha->plano_em_trial = (bool) ($memo[$donoId]['trial'] ?? false);
            $linha->plano_expira_em = $memo[$donoId]['expira_em'] ?? null;
            $linha->plano_expira_rotulo = $memo[$donoId]['expira_rotulo'] ?? null;
            $linha->plano_herdado = $donoId !== (int) $linha->id;
        }
    }

    /**
     * Nome, trial e a data que encerra o que a linha exibe — tudo do DONO.
     *
     * A data acompanha o plano mostrado: trial e acordo personalizado têm data de morte
     * (`expira`); assinatura paga tem ciclo (`renova`). Gratuito não tem data.
     *
     * @return array{nome:string,trial:bool,expira_em:?\Illuminate\Support\Carbon,expira_rotulo:?string}
     */
    private function planoExibido(User $dono, \App\Services\Entitlements\EntitlementService $entitlements): array
    {
        $assinatura = $dono->subscription;
        $acordoVigente = $assinatura?->vigente()
            && $assinatura->plan?->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO;

        // Trial resolve o Corporativo em `planFor`, e o console precisa da diferença:
        // benefício com data de morte não é assinatura contratada.
        $trial = $dono->hasActiveTrial() && ! $acordoVigente;

        [$expiraEm, $rotulo] = match (true) {
            $trial => [$dono->trial_expires_at, 'expira'],
            $acordoVigente => [
                ($fim = $assinatura->acordo_personalizado['termina_em'] ?? null) ? \Illuminate\Support\Carbon::parse($fim) : null,
                'expira',
            ],
            (bool) $assinatura?->vigente() => [$assinatura->renova_em, 'renova'],
            default => [null, null],
        };

        return [
            'nome' => $entitlements->planFor($dono)->nome,
            'trial' => $trial,
            'expira_em' => $expiraEm,
            'expira_rotulo' => $expiraEm ? $rotulo : null,
        ];
    }

    /**
     * @return array{qtd_consultas:int,qtd_importacoes:int,creditos_consumidos:float,total_pago:float}
     */
    public function kpis(int $userId): array
    {
        return [
            'qtd_consultas' => DB::table('consulta_lotes')->where('user_id', $userId)->count(),
            'qtd_importacoes' => DB::table('efd_importacoes')->where('user_id', $userId)->count()
                + DB::table('xml_importacoes')->where('user_id', $userId)->count(),
            'creditos_consumidos' => abs((float) DB::table('credit_transactions')->where('user_id', $userId)->where('amount', '<', 0)->sum('amount')),
            'total_pago' => (float) DB::table('mercado_pago_payments')->where('user_id', $userId)->where('status', 'approved')->sum('valor'),
        ];
    }

    public function assinaturaAtiva(int $userId): ?object
    {
        return DB::table('account_subscriptions as s')
            ->join('subscription_plans as p', 'p.id', '=', 's.subscription_plan_id')
            ->where('s.user_id', $userId)->where('s.status', 'ativa')
            ->selectRaw('s.*, p.nome as plano_nome, p.preco_mensal_centavos, p.preco_anual_centavos')
            ->first();
    }

    public function assinaturaAtual(int $userId): ?object
    {
        return DB::table('account_subscriptions as s')
            ->join('subscription_plans as p', 'p.id', '=', 's.subscription_plan_id')
            ->where('s.user_id', $userId)
            ->selectRaw('s.*, p.nome as plano_nome, p.codigo as plano_codigo, p.preco_mensal_centavos, p.preco_anual_centavos')
            ->first();
    }

    public function ultimaSessao(int $userId): ?object
    {
        return DB::table('sessions')->where('user_id', $userId)->orderByDesc('last_activity')->first();
    }

    /**
     * Agregados do detalhe operacional do usuário.
     *
     * @return array<string, mixed>
     */
    public function detalhe(User $usuario): array
    {
        $userId = (int) $usuario->id;
        $desde30 = now()->subDays(30)->toDateTimeString();

        $consultasPorStatus = $this->contagemPorStatus('consulta_lotes', $userId);
        $importacoesPorStatus = $this->somarContagens(
            $this->contagemPorStatus('efd_importacoes', $userId),
            $this->contagemPorStatus('xml_importacoes', $userId),
        );
        $clearancePorStatus = $this->somarContagens(
            $this->contagemPorStatus('nfe_consultas', $userId),
            $this->contagemPorStatus('cte_consultas', $userId),
        );

        $ultimaCompra = DB::table('mercado_pago_payments')
            ->where('user_id', $userId)
            ->where('status', 'approved')
            ->orderByDesc('created_at')
            ->first();

        $trialExpiraEm = $usuario->trial_expires_at;
        $trialAtivo = $usuario->hasActiveTrial();
        $trialExpirado = $usuario->isTrialExpired();

        return [
            'conta' => [
                'bloqueado' => $usuario->bloqueado_em !== null,
                'admin' => (bool) $usuario->is_admin,
                'lgpd_solicitada' => $usuario->deletion_requested_at !== null,
                'tem_compra_confirmada' => DB::table('credit_transactions')
                    ->where('user_id', $userId)->where('type', 'purchase')->where('amount', '>', 0)->exists(),
                'trial_usado' => (bool) $usuario->trial_used,
                'trial_ativo' => $trialAtivo,
                'trial_expirado' => $trialExpirado,
                'trial_status' => $trialAtivo ? 'Trial ativo' : ($trialExpirado ? 'Trial expirado' : ($usuario->trial_used ? 'Trial usado' : 'Sem trial')),
                'trial_expira_em' => $trialExpiraEm,
                'trial_dias_restantes' => $trialAtivo && $trialExpiraEm ? now()->diffInDays($trialExpiraEm, false) : null,
                'bonus_status' => $this->bonusStatus($usuario),
            ],
            'financeiro' => [
                'total_pago' => (float) DB::table('mercado_pago_payments')
                    ->where('user_id', $userId)->where('status', 'approved')->sum('valor'),
                'compras_aprovadas' => DB::table('mercado_pago_payments')
                    ->where('user_id', $userId)->where('status', 'approved')->count(),
                'ultima_compra_em' => $ultimaCompra?->created_at,
                'ultima_compra_valor' => $ultimaCompra ? (float) $ultimaCompra->valor : null,
                'creditos_consumidos' => abs((float) DB::table('credit_transactions')
                    ->where('user_id', $userId)->where('amount', '<', 0)->sum('amount')),
                'movimentos_recentes' => DB::table('credit_transactions')
                    ->where('user_id', $userId)
                    ->orderByDesc('created_at')
                    ->limit(8)
                    ->get(['type', 'amount', 'balance_after', 'description', 'created_at']),
                'pagamentos_por_status' => $this->contagemPorStatus('mercado_pago_payments', $userId),
            ],
            'uso' => [
                'clientes_total' => DB::table('clientes')->where('user_id', $userId)->count(),
                'clientes_ativos' => DB::table('clientes')->where('user_id', $userId)->where('ativo', true)->count(),
                'participantes_total' => DB::table('participantes')->where('user_id', $userId)->count(),
                'monitoramentos_ativos' => DB::table('monitoramento_assinaturas')->where('user_id', $userId)->where('status', 'ativo')->count(),
                'consultas_30d' => $this->contarDesde('consulta_lotes', $userId, $desde30),
                'importacoes_30d' => $this->contarDesde('efd_importacoes', $userId, $desde30)
                    + $this->contarDesde('xml_importacoes', $userId, $desde30),
                'clearance_30d' => $this->contarDesde('nfe_consultas', $userId, $desde30)
                    + $this->contarDesde('cte_consultas', $userId, $desde30),
                'consultas_por_status' => $consultasPorStatus,
                'importacoes_por_status' => $importacoesPorStatus,
                'clearance_por_status' => $clearancePorStatus,
                'efd_notas' => DB::table('efd_notas')->where('user_id', $userId)->count(),
                'xml_notas' => DB::table('xml_notas')->where('user_id', $userId)->count(),
            ],
        ];
    }

    /**
     * Atividade derivada (timeline) — UNION das fontes, desc por data.
     *
     * @return Collection<int, array{tipo:string,data:?string,titulo:string,detalhe:?string}>
     */
    public function timeline(int $userId, int $limit = 50): Collection
    {
        $lim = max(1, min(200, $limit));
        $sql = "
            SELECT 'consulta' AS tipo, created_at AS data, ('Consulta de '||total_participantes||' CNPJ(s)') AS titulo, status AS detalhe FROM consulta_lotes WHERE user_id = :u
            UNION ALL
            SELECT 'importacao_efd', created_at, ('Importação EFD '||coalesce(tipo_efd,'')), status FROM efd_importacoes WHERE user_id = :u
            UNION ALL
            SELECT 'importacao_xml', created_at, 'Importação XML', status FROM xml_importacoes WHERE user_id = :u
            UNION ALL
            SELECT 'credito', created_at, (type||' '||amount::text), coalesce(description,'') FROM credit_transactions WHERE user_id = :u
            UNION ALL
            SELECT 'pagamento', created_at, ('Pagamento '||status||' R$ '||valor::text), coalesce(tipo,'') FROM mercado_pago_payments WHERE user_id = :u
            UNION ALL
            -- Monitoramento não vira lote (`RegistroExecucaoMonitoramento`). Uma linha por TIPO e DIA
            -- de São Paulo, não por verificação: 38 processos varridos por dia empurrariam o resto
            -- da timeline para fora das 50 linhas em pouco mais de um dia.
            SELECT 'monitoramento', max(created_at),
                (CASE tipo WHEN 'processo' THEN 'Monitoramento de processos' WHEN 'parte' THEN 'Monitoramento de partes' ELSE 'Monitoramento de OAB' END)
                    ||' · '||count(*)||(CASE WHEN count(*) = 1 THEN ' verificação' ELSE ' verificações' END),
                concat_ws(' · ',
                    CASE WHEN count(*) FILTER (WHERE desfecho = 'novidade') > 0
                         THEN count(*) FILTER (WHERE desfecho = 'novidade')||' com novidade' END,
                    CASE WHEN count(*) FILTER (WHERE desfecho IN ('sem_resposta', 'indisponivel', 'nao_executada')) > 0
                         THEN count(*) FILTER (WHERE desfecho IN ('sem_resposta', 'indisponivel', 'nao_executada'))||' sem resposta ou adiada(s)' END,
                    -- Líquido do dia (cobrado − estornado), no formato do resto da ficha.
                    CASE WHEN coalesce(sum(valor_cobrado), 0) - coalesce(sum(valor_estornado), 0) > 0
                         THEN 'R$ '||replace(to_char(coalesce(sum(valor_cobrado), 0) - coalesce(sum(valor_estornado), 0), 'FM999999990.00'), '.', ',')||' cobrados' END)
            FROM monitoramento_execucoes WHERE user_id = :u
            GROUP BY tipo, ((created_at AT TIME ZONE 'UTC') AT TIME ZONE 'America/Sao_Paulo')::date
            ORDER BY data DESC NULLS LAST
            LIMIT {$lim}";

        return collect(DB::select($sql, ['u' => $userId]))->map(fn ($r) => [
            'tipo' => $r->tipo,
            'data' => $r->data,
            'titulo' => $r->titulo,
            'detalhe' => $r->detalhe,
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function contagemPorStatus(string $tabela, int $userId): array
    {
        return DB::table($tabela)
            ->where('user_id', $userId)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->orderBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    private function contarDesde(string $tabela, int $userId, string $desde): int
    {
        return DB::table($tabela)
            ->where('user_id', $userId)
            ->where('created_at', '>=', $desde)
            ->count();
    }

    /**
     * @param  array<string, int>  ...$contagens
     * @return array<string, int>
     */
    private function somarContagens(array ...$contagens): array
    {
        $resultado = [];

        foreach ($contagens as $grupo) {
            foreach ($grupo as $status => $total) {
                $resultado[$status] = ($resultado[$status] ?? 0) + (int) $total;
            }
        }

        ksort($resultado);

        return $resultado;
    }

    /** Status do bônus de qualificação da conta, para a ficha do usuário. */
    private function bonusStatus(User $usuario): string
    {
        $q = app(\App\Services\Comercial\BonusQualificacaoService::class)->daConta($usuario->accountOwner());

        return match ($q?->status) {
            null => 'Sem pedido',
            'respondido' => 'Em análise',
            'reuniao' => 'Reunião',
            'whatsapp' => 'WhatsApp',
            'concluido' => $q->user?->trial_source === 'trial_empresarial_admin' ? 'Trial aprovado' : 'Atendimento concluído',
            default => 'Negado',
        };
    }
}
