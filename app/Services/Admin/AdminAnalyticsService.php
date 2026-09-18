<?php

namespace App\Services\Admin;

use Illuminate\Support\Facades\DB;

/**
 * Métricas agregadas do negócio para o console admin (read-only, escopo global).
 * Tudo derivado das tabelas existentes; ciente de período (?periodo=30|90|365|tudo).
 */
class AdminAnalyticsService
{
    public function __construct(private AuditoriaReceitaService $auditoria = new AuditoriaReceitaService) {}

    /**
     * @param  array{periodo?:string}  $filtros
     */
    public function resumo(array $filtros = []): array
    {
        $periodo = in_array($filtros['periodo'] ?? '', ['30', '90', '365', 'tudo'], true) ? $filtros['periodo'] : '30';
        $desde = $periodo === 'tudo' ? null : now()->subDays((int) $periodo)->toDateTimeString();
        $ativosDesde = now()->subDays(30)->timestamp;

        // 🔴 A regra do MRR mora SÓ no AuditoriaReceitaService: o card e o modal de detalhe leem a
        // mesma estrutura, então não existe como o número grande divergir da lista que o explica.
        // Somar aqui "toda assinatura ativa × preço de tabela" fazia o card contar as contas de
        // operador, a conta de demonstração e a assinatura vencida como receita de cliente.
        $mrr = $this->auditoria->mrr();

        $trialsUsados = DB::table('users')->where('trial_used', true)->count();
        $trialsConvertidos = DB::table('users')->where('trial_used', true)
            ->whereExists(fn ($q) => $q->from('credit_transactions')
                ->whereColumn('credit_transactions.user_id', 'users.id')
                ->where('type', 'purchase')->where('amount', '>', 0))
            ->count();

        return [
            'periodo' => $periodo,
            // O recorte já resolvido, para quem precisa aplicar o MESMO período a um detalhamento
            // (o modal de auditoria da receita aprovada). Sem isso o card e o modal calculariam
            // "desde quando" cada um por sua conta, e divergiriam no dia em que a regra mudasse.
            'desde' => $desde,
            'crescimento' => [
                'total_usuarios' => DB::table('users')->count(),
                'novos' => DB::table('users')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count(),
                'ativos' => DB::table('sessions')->whereNotNull('user_id')->where('last_activity', '>=', $ativosDesde)->distinct()->count('user_id'),
            ],
            'trial' => [
                'total' => $trialsUsados,
                'em_curso' => DB::table('users')->where('trial_used', true)->where('trial_expires_at', '>=', now())->count(),
                'expirados' => DB::table('users')->where('trial_used', true)->where('trial_expires_at', '<', now())->count(),
                'convertidos' => $trialsConvertidos,
                'taxa_conversao' => $trialsUsados > 0 ? round(($trialsConvertidos / $trialsUsados) * 100, 1) : 0.0,
            ],
            'receita' => [
                'aprovada_total' => (float) DB::table('mercado_pago_payments')->where('status', 'approved')->sum('valor'),
                'aprovada_periodo' => (float) DB::table('mercado_pago_payments')->where('status', 'approved')
                    ->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->sum('valor'),
                'assinaturas_ativas' => DB::table('account_subscriptions')->where('status', 'ativa')->count(),
                'mrr' => $mrr['total'],
                'mrr_contagem' => $mrr['contagem'],
                'recargas_ativas' => DB::table('recarga_automaticas')->where('status', 'ativa')->count(),
                'ultima_compra_em' => DB::table('mercado_pago_payments')->where('status', 'approved')->max('created_at'),
            ],
            'creditos' => [
                'vendidos' => (float) DB::table('credit_transactions')->where('type', 'purchase')->where('amount', '>', 0)->sum('amount'),
                'consumidos' => abs((float) DB::table('credit_transactions')->where('amount', '<', 0)->sum('amount')),
                // trial_credits_remaining é subconjunto de credits (grantTrial soma no credits) — não somar
                'saldo_base' => (float) DB::table('users')->sum('credits'),
            ],
            'uso' => [
                'consultas' => DB::table('consulta_lotes')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count(),
                'importacoes' => DB::table('efd_importacoes')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count()
                    + DB::table('xml_importacoes')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count(),
                'clearance' => DB::table('nfe_consultas')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count()
                    + DB::table('cte_consultas')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count(),
                'monitoramentos_ativos' => DB::table('monitoramento_assinaturas')->where('status', 'ativo')->count(),
            ],
        ];
    }
}
